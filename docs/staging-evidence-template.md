# Production-like staging evidence — TEMPLATE

Complete this on the real HTTPS staging origin using production runtime rules,
MySQL and the intended SMTP provider. Do not put passwords, session cookies,
activation codes or customer data in this record.

- Origin and UTC test window:
- Artifact/release identifier:
- `scripts/verify-staging.sh` output attached:
- Health reports `production`, `mysql`, current schema release:
- New FR account registered:
- Activation email received; provider/message identifier recorded:
- Activation code accepted; reuse rejected:
- EN account/profile flow checked:
- Email change held pending until new-address verification:
- Password change revoked the other session:
- One free/local export rendered:
- One authenticated quote/authorize/consume flow completed without Stripe:
- Public library exposes thumbnail only:
- Authorized library download debited exactly the configured credits:
- Reusing an authorization failed:
- Admin login throttling and idle expiry observed:
- HSTS/CSP/Secure-cookie evidence attached:
- Error logs reviewed with no secret or raw personal-data leakage:
- Tester and go/no-go decision:

Open external evidence after repository work: real SMTP delivery, hosting TLS,
real MySQL behavior under staging credentials, and monitoring alert delivery.
