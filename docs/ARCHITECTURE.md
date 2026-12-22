# Architecture and LiteSpeed integration boundary

The service separates two concerns:

1. GeoIP decision and challenge/clearance lifecycle (PHP).
2. Enforcement on every request (a trusted request gateway).

The gateway calls `GET /internal/authorize` before serving a request. It must pass the original Host and client address using a trusted transport. A 204 means allow; 401 means send a browser GET to `/challenge`. The internal endpoint must not be exposed publicly.

## Important DirectAdmin + LiteSpeed note

LiteSpeed's built-in CAPTCHA is not used. A ModSecurity redirect based only on country plus the *presence* of a cookie is not secure: a visitor can forge that cookie. ModSecurity does not automatically validate this application's SQLite-backed opaque token. Therefore this repository intentionally does not ship a global ModSecurity rule that would create a bypass or lock out all virtual hosts.

Before production enforcement, choose and test one of these approaches:
- Put a supported reverse-proxy gateway in front of LiteSpeed and configure it to call the authorization endpoint for every request; or
- Implement a LiteSpeed/ModSecurity connector that securely validates the opaque clearance token against this service (not merely cookie presence).

The current PHP endpoint is a working challenge/verification service, not a turnkey all-vhost LiteSpeed interceptor. Validate static assets, POST requests, APIs, webhooks, health checks, ACME paths, and admin login flows in staging before global rollout.

## Request flow

1. Gateway identifies the client IP. Forwarded headers are trusted only when the immediate peer is in configured trusted proxy ranges.
2. GeoIP2 Country lookup checks configured ISO country codes.
3. If country is not protected, allow.
4. If protected, check the random clearance token against SQLite, host-bound and time-limited.
5. If no valid clearance exists, redirect browser navigation to the challenge page.
6. Successful proof issues a Secure, HttpOnly, SameSite=Lax cookie for 24 hours.
