-- Runs inside the same transaction as the restore. No partial database may go live.
CREATE INDEX ON fences (kind, entity, item);
ANALYZE fences;
DO $$
BEGIN
    IF current_database() <> 'ww_restore'
       OR (SELECT count(*) FROM fences WHERE kind = 'manifest') <> 1
       OR NOT EXISTS (
           SELECT 1 FROM publication_state s, fences f
           WHERE s.id = 1 AND f.kind = 'manifest'
             AND s.last_id IS NOT DISTINCT FROM f.entity
             AND f.marker = (SELECT max(migration) FROM migrations)
             AND f.instant BETWEEN now() - interval '24 hours' AND now() + interval '2 minutes'
       )
       OR EXISTS (SELECT 1 FROM jobs)
    THEN
        RAISE EXCEPTION 'Stale or incompatible restore inputs or undrained work';
    END IF;
END $$;

-- Fence the site before applying withdrawals. Retain the disclosure history.
UPDATE publication_state SET active_id = NULL, refresh_cutoff = NULL, epoch = epoch + 1 WHERE id = 1;
DELETE FROM publication_snapshots;
DELETE FROM publication_scores;
-- Individual posts have separate, revocable consent. A withdrawal after
-- this backup must never be undone by replay. Reposting needs fresh review.
DO $$
BEGIN
    IF to_regclass('package_posts') IS NOT NULL THEN
        DELETE FROM package_posts;
        UPDATE package_post_eligibility SET generation = generation + 1;
    END IF;
END $$;
DELETE FROM entry_grants;
DELETE FROM remembered_devices;
DELETE FROM device_pairings;
DELETE FROM private_drafts;
DELETE FROM cache;
DELETE FROM cache_locks;
UPDATE submission_receipts SET scope_digest = NULL, payload_digest = NULL,
    series_id = NULL, observation_id = NULL, acknowledged_at = now();

INSERT INTO deletion_ledger (series_id, observation_id, erased_at)
    SELECT entity, item, instant FROM fences f
    WHERE kind = 'erase' AND NOT EXISTS (
        SELECT 1 FROM deletion_ledger d WHERE d.series_id = f.entity
          AND d.observation_id IS NOT DISTINCT FROM f.item AND d.erased_at = f.instant
    );
DELETE FROM entry_series e USING deletion_ledger d
    WHERE d.series_id = e.id AND d.observation_id IS NULL;
DELETE FROM observations o USING deletion_ledger d
    WHERE d.series_id = o.series_id AND d.observation_id = o.id;
WITH periods AS (
    SELECT id, lead(effective_month) OVER (PARTITION BY series_id ORDER BY effective_month) AS boundary
    FROM observations
)
UPDATE observations o SET ends_before = p.boundary FROM periods p
    WHERE o.id = p.id AND o.ends_before IS DISTINCT FROM p.boundary;

-- Drop expired or withdrawn ticket data. Never make a newer key rotation reversible.
DELETE FROM feedback_tickets t WHERE NOT EXISTS (
    SELECT 1 FROM fences f WHERE f.kind = 'ticket' AND f.entity = t.id
);
DELETE FROM feedback_contacts c WHERE c.expires_at <= now() OR NOT EXISTS (
    SELECT 1 FROM fences f WHERE f.kind = 'contact' AND f.entity = c.ticket_id
);
UPDATE recovery_keys k SET revoked_at = now() WHERE k.revoked_at IS NULL AND NOT EXISTS (
    SELECT 1 FROM fences f WHERE f.kind = 'key' AND f.entity = k.series_id AND f.marker = k.locator
);

-- No earlier correction, missing period, key rotation, new ticket or changed reply may silently win.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM entry_series s WHERE NOT EXISTS (
        SELECT 1 FROM observations o WHERE o.series_id = s.id
    )) OR EXISTS (
        WITH present AS (
            SELECT 'period'::text AS kind, series_id AS entity, id AS item, current_revision_id::text AS marker
            FROM observations
            UNION ALL SELECT 'key', series_id, NULL, locator FROM recovery_keys WHERE revoked_at IS NULL
            UNION ALL SELECT 'ticket', id, NULL,
                status || encode(sha256(convert_to(coalesce(reply_ciphertext, ''), 'UTF8')), 'hex') FROM feedback_tickets
        ), expected AS (
            SELECT kind, entity, item, marker FROM fences WHERE kind IN ('period','key','ticket')
        )
        (SELECT * FROM present EXCEPT ALL SELECT * FROM expected)
        UNION ALL (SELECT * FROM expected EXCEPT ALL SELECT * FROM present)
    ) THEN
        RAISE EXCEPTION 'The source changed beyond withdrawals. Use a newer recovery point.';
    END IF;
END $$;
