# Security notes

- Use HTTPS only. The cookie is Secure, HttpOnly, SameSite=Lax and host-only.
- Set APP_SECRET to a cryptographically random value of at least 32 bytes; keep it outside the web root and never commit it.
- Challenge tickets expire quickly and are HMAC-SHA256 signed. Challenge IDs are single-use and updated atomically.
- Clearance values are random opaque tokens. Only SHA-256 hashes are stored; each token is bound to the exact normalized hostname and expires after 24 hours.
- Proof of work is a friction mechanism, not a substitute for rate limiting, WAF rules, or bot detection.
- Do not trust X-Forwarded-For unless REMOTE_ADDR is a configured trusted proxy. Restrict the authorization endpoint to the gateway.
- Keep SQLite and MMDB outside the document root; database directory should be writable only by the service account.
- Do not use wildcard/open redirects for return URLs. The initial implementation returns to the host root.
- A country database can be inaccurate or stale. Provide a controlled bypass process for legitimate users and monitor false positives.
- Add request-level rate limiting at the gateway and protect challenge issuance/verification from abuse.
- Do not enable global enforcement until all vhosts and non-browser traffic have been tested.
