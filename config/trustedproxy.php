<?php

/*
|--------------------------------------------------------------------------
| Trusted proxies (Repair Phase 0 — DEP-14)
|--------------------------------------------------------------------------
|
| Laravel's TrustProxies middleware (always on in Laravel 12) falls back to
| `config('trustedproxy.proxies')` when no proxies are set in code.
|
| Default: NONE. X-Forwarded-* headers are ignored unless the hosting
| environment explicitly lists the reverse proxy / load balancer / CDN that
| terminates TLS in front of the app. Trusting arbitrary proxies would let
| any client spoof its IP (rate limits, audit IPs) and scheme/host.
|
| TRUSTED_PROXIES: comma-separated IPs or CIDR ranges of the proxies, e.g.
| "10.0.0.10,172.16.0.0/12". Leave empty when PHP receives requests
| directly from Apache with TLS terminated by the same Apache (no proxy).
| "*" trusts only the immediate caller — use it only when the app is
| reachable exclusively through that proxy.
|
*/

return [

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
