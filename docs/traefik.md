# Serving Prism behind an existing Traefik proxy

Use this overlay when an existing Traefik Docker provider terminates HTTPS. The default [production stack](operations.md) also supports standalone Caddy. Choose one ingress arrangement. Keep the application state, key files and Compose project name consistent across releases.

## Prerequisites

- The shared proxy owns TCP ports 80 and 443, has `http` and `https` entrypoints, uses a `letsencrypt` certificate resolver and can read this project’s Docker labels. Confirm its deployment policy allows these routers.
- The intended host and `www` alias point at that proxy. Verify both certificates. Set `WW_HOST` to the bare hostname.
- Identify the proxy’s **exact container address** on a trusted external Docker network. Keep the network restricted. The proxy must replace untrusted forwarding headers and set the original scheme. The backend accepts its own loopback readiness check and this single proxy address. See [Caddy’s trusted proxy handling](https://caddyserver.com/docs/caddyfile/options#trusted-proxies-strict).
- Use a Compose version supporting `!reset` and `!override`. Validate the full merged configuration before starting. Avoid printing interpolated settings to a terminal transcript.

## Prepare with routing disabled

Create a dedicated directory accessible to the unprivileged edge process through a read-only mount. Its parent remains private.

```sh
umask 077
install -d -m 0700 /srv/ww-private
install -d -m 0755 /srv/ww-private/gate
install -m 0444 /dev/null /srv/ww-private/gate/paused
```

Add the following to the external environment file prepared in the [operating guide](operations.md). Replace the example network and proxy address. The scoped path expression belongs inside single quotes to preserve Traefik rule syntax.

```dotenv
WW_PROXY_NETWORK=private-ingress
WW_PROXY_IP=192.0.2.10
WW_GATE_DIR=/srv/ww-private/gate
WW_ROUTE_ACTIVE=false
WW_ROUTE_SCOPE='PathPrefix(`/`)'
```

With an approved encrypted recovery configuration, use the same three files for every change to this stack.

```sh
release=/srv/ww-private/release.env
stack() {
    docker compose --env-file "$release" -p ww-live \
        -f compose.production.yaml -f compose.recovery.yaml \
        -f compose.traefik.yaml "$@"
}
stack --profile ops --profile recovery config --quiet
for name in postgres sessions backup php edge ssr
do
    stack --profile ops build "$name" || exit 1
done
stack up -d --wait --no-build postgres cache sessions ssr
stack run --rm -T --no-deps migrate </dev/null
stack run --rm -T --no-deps migrate php artisan migrate:status </dev/null
stack up -d --wait --no-build
sh scripts/ops/verify.sh ww-live "$release" </dev/null
```

The `sessions` service builds the image shared with `cache`. Use an unallocated release tag. The service list must show no published host ports. Only the edge joins the shared network. The database, cache, sessions and SSR stay on private networks.

## Verify and switch

1. Confirm the application renders behind Caddy on container loopback. For example, use `stack exec -T edge wget -q -O /dev/null --header='Host: example.org' --header='X-Forwarded-Proto: https' http://127.0.0.1:8081/en/explore` with your host. Confirm that non-read requests return 503 with `Retry-After: 60` while the pause exists. The retired `/api/reports` path and its descendants return 404 for every method.
2. Finish the migration review, encrypted base, WAL, logical backups and independent recovery checks. Disable any webhook that would deploy a competing application on push. Keep the existing staff route blocked throughout any handover.
3. Review conflicting routers. This overlay uses priority 220 and restricts every route by hostname and path. See [Traefik rules and priority](https://doc.traefik.io/traefik/reference/routing-configuration/http/routing/rules-and-priority/). Change `WW_ROUTE_ACTIVE` to `true` in the external file. Revalidate and recreate only the edge with `stack up -d --no-deps --force-recreate --wait --no-build edge`.
4. Allow the provider to refresh its configuration. Verify both domains from outside. Confirm HTTPS, the `www` redirect, the specific new HTML, protected headers, immutable assets, retired listing and write pause. Container health alone does not test the public route.
5. Drain and stop the previous application, disable its restart and finish the frozen source reconciliation. Retain the old database offline. Remove the pause with `unlink /srv/ww-private/gate/paused` only after successful verification. Run the [live smoke test](verification.md#release-smoke-test). A fresh maintenance window uses the same mounted file and takes effect without a restart.

The pause applies to external non-read HTTP requests. It does not stop publishers, background jobs or in-flight requests. Drain those separately for a controlled recovery. Readiness on 8080 is internal. Do not expose ports 8080, 8081, 9000 or 13714 to the host.

## After a proxy replacement

If the shared proxy is recreated, recheck its exact address before reopening traffic. An address mismatch fails closed with 403. Confirm address ownership, replace only `WW_PROXY_IP`, revalidate the stack, recreate the edge and repeat both external host checks. Do not trust an entire shared subnet to work around an address change.

## Optional participation history

Leave `WW_PAST_MILESTONES` empty unless the operator has reviewed a cumulative, platform-wide series of earlier contributions for public use. Supply three to six increasing quarter months and lower bounds, separated by commas. A fictional example is `2025-03=100,2025-06=300,2025-12=700`. Round down to hundreds and omit any smaller increments. No identifying details, salaries, group filters or source connection belong in this setting.

The explorer displays this history separately when a broad selection has no comparison. The value never contributes to a median, a group size or a Wrapped location. Invalid series are ignored. Recreate PHP services to pick up environment changes.
