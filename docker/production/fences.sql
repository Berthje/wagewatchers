-- Export a single database snapshot of the deletion ledger and current identifiers.
-- No compensation values, key material, ticket content or contact details are exported.
COPY (
    SELECT 'manifest', last_id, NULL::uuid, (SELECT max(migration) FROM migrations), now()
    FROM publication_state WHERE id = 1
    UNION ALL SELECT 'erase', series_id, observation_id, NULL, erased_at FROM deletion_ledger
    UNION ALL SELECT 'period', series_id, id, current_revision_id::text, NULL FROM observations
    UNION ALL SELECT 'key', series_id, NULL, locator, NULL FROM recovery_keys WHERE revoked_at IS NULL
    UNION ALL SELECT 'ticket', id, NULL,
        status || encode(sha256(convert_to(coalesce(reply_ciphertext, ''), 'UTF8')), 'hex'), NULL
        FROM feedback_tickets
    UNION ALL SELECT 'contact', ticket_id, NULL, NULL, expires_at FROM feedback_contacts
) TO STDOUT WITH (FORMAT CSV);
