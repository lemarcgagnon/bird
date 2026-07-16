# Nichoir launch readiness plan

- Status: **public paid launch blocked**
- Audit baseline: **2026-07-15**
- Audit-estimated readiness at plan creation: **about 58%**
- Execution status: **L-01, L-02 and L-04 complete; repository controls for L-05 through L-10 implemented; external staging, CI activation, hosting, accessibility and legal evidence remains open; L-03 remains in progress**

## Purpose

This is the execution tracker for taking the active PHP/WASM product from its
current state to a credible public paid launch. It converts the verified audit
findings into ordered work with acceptance criteria. It does not replace the
separate refactoring plan.

The active product is:

- `server-php/`: public site, accounts, credits, Stripe, library and admin;
- `app/`: browser orchestration, Three.js viewer and billing interactions;
- `wasm/`: Rust geometry, model UI and local export generation;
- `scripts/build-cpanel-artifact.sh`: Namecheap/cPanel release packaging.

Legacy prototypes under `server/` and root static HTML files are not part of
this launch plan.

## Launch decision

The product is close enough for internal testing, but it must not accept public
payments yet. Three release blockers were reproduced during the audit:

1. The unauthenticated STL preview route can return the complete original paid
   library file.
2. The cPanel artifact omits or misroutes landing and preview assets, producing
   a visibly broken homepage and library preview.
3. Public price and download-cost copy does not consistently match the backend
   product catalog and Stripe configuration.

L-01 and L-02 are now complete. L-03 and the remaining P0 gates still block
public payments.

Security hardening, production-service testing, legal copy and automated
workflow coverage are also required before broad public availability.

## Non-negotiable product boundaries

- PHP remains authoritative for accounts, credits, prices, entitlements and
  download authorization.
- The browser may generate WASM exports locally, but it must not decide whether
  a user is entitled to a paid product.
- A public preview must never expose the original paid library payload.
- Production remains MySQL-only and must fail closed when configuration is
  incomplete.
- Stripe webhook verification and idempotency must remain intact.
- SQLite remains for isolated development and automated tests only.
- The Namecheap artifact must not contain secrets, development databases,
  installer code, docs or source-only tooling.
- Launch work must not become an opportunistic rewrite of the large PHP, JS or
  Rust files. Structural work stays in `docs/refactoring-plan.md` unless a small
  extraction is required to make a launch fix safe and testable.

## Launch stages

| Stage | Entry condition | Intended audience |
|---|---|---|
| Internal alpha | L-01 and L-02 complete | Owner and trusted testers |
| Private beta | All P0 items complete in a production-like staging environment | Invited test users; Stripe test mode |
| Limited paid beta | P0 complete, P1 automated gates running, legal content approved | Small monitored customer group |
| Public paid launch | Every mandatory gate in this document passes | General public |

Time ranges are planning estimates for one experienced developer working
primarily on launch readiness. External legal review, Stripe approval, DNS,
email reputation and hosting support can extend them.

| Milestone | Current estimate |
|---|---:|
| Internal alpha | 2-4 focused development days |
| Limited paid beta | 2-3 weeks |
| Public paid launch | 3-5 weeks |
| Broader mobile polish | 4-6 weeks |

## Remaining seven-task execution program

The seven non-Stripe workstreams are executed in dependency order. Repository
work can make each control repeatable, but it cannot manufacture external
evidence such as a delivered SMTP message, a hosting restore, a monitoring
alert or qualified legal approval. Those gates stay open until their evidence
is attached to this plan.

| Wave | Task | Repository deliverable | Completion evidence | External gate |
|---|---|---|---|---|
| A | L-04 authentication | Throttling, bounded sessions, verified identity changes and session revocation | Isolated auth/admin regression | None |
| A | L-07 automated gates | One deterministic test command plus release CI covering PHP, JS, Rust, HTTP and artifact checks | Local full-suite pass and CI workflow syntax review | MySQL runner must pass in CI/staging |
| B | L-10 security/abuse | Endpoint limits, production cookie/header policy, resource ceilings and retention cleanup | Focused security regression and packaged-header smoke | HSTS must also be confirmed at the HTTPS host |
| B | L-09 accessibility/mobile | Semantic tabs/toggles/dialogs, usable targets and narrow-screen behavior | Desktop and 320-390 px browser checks plus keyboard assertions | Manual screen-reader/zoom review by release owner |
| C | L-08 release operations | Versioned migrations, backup/restore and deployment/rollback/incident procedures | Disposable restore drill and release-check script | Real hosting restore and alert delivery |
| C | L-05 production-like flow | Fail-closed staging verifier and evidence worksheet for account/email/export/library flows | Local configuration checks and completed staging record | Real MySQL, SMTP and hosting credentials |
| D | L-06 legal/privacy | FR/EN policy surfaces, consent/deletion flow and an explicit business-input checklist | Content/link/browser checks | Business facts, product decisions and qualified legal approval |

Execution rules:

- A workstream is not marked complete until its acceptance boxes and evidence
  agree; adding a script or document alone is not completion.
- All automated databases are disposable and must refuse production-looking
  paths. SQLite remains local-only; production and production-like staging are
  MySQL-only.
- Payment-provider monetary configuration and refund/cancellation product
  decisions remain under L-03 and are not silently invented by this program.
- Existing authorization, credit, webhook-idempotency and artifact boundaries
  are regression contracts throughout all seven tasks.

## P0 — must complete before accepting money

### L-01 — Close the paid STL preview bypass

Priority: **critical**

Status: **complete — 2026-07-15**

Primary surface: `server-php/public/index.php`,
`server-php/public/library-preview.js`, `server-php/src/library.php`

Required outcome:

- Public visitors can see a safe preview without receiving the original STL.
- `/api/library/stl-original-preview` is admin-only or requires a valid paid
  entitlement/download authorization.
- The public viewer uses a generated image or deliberately derived preview
  representation. It must not silently fall back to the original file.
- The authorized `/api/library/download` route remains the only public path to
  the paid original.

Acceptance criteria:

- [x] An unauthenticated request for the original returns `403`.
- [x] A logged-in account without admin access cannot fetch original or sampled
      STL geometry.
- [x] Public client code contains no original, mirrored-original or sampled STL
      preview request; public previews use `/api/library/thumbnail`.
- [x] A successful authorize/download consumes exactly the quoted credits.
- [x] Reusing the same authorization cannot consume or download twice.
- [x] The admin original and sampled preview routes remain available to an
      authenticated admin session.
- [x] `scripts/test-library-preview-security.sh` proves the complete boundary
      against a disposable SQLite database.

Completion evidence:

```bash
scripts/test-library-preview-security.sh
```

The regression passed public and account denial, admin preview access, PNG-only
public preview, a three-credit original download and consumed-token rejection.

### L-02 — Repair and verify the production artifact

Priority: **critical**

Status: **complete — 2026-07-15**

Primary surface: `scripts/build-cpanel-artifact.sh`,
`deployment/namecheap/`, `server-php/public/index.php`,
`server-php/src/layout.php`

Required outcome:

- The artifact contains or correctly routes every asset used by public pages.
- Source and packaged deployments resolve assets through the same documented
  contract.
- Artifact validation includes runtime HTTP checks, not only a file allowlist.

Minimum asset checks:

- `/landing-home.css`
- `/library-preview.js`
- `/assets/three.module.min.js`
- `/assets/bird-chirp.mp3`
- `/site.css`
- `/app/`
- `/wasm/pkg/wasm.js`
- `/wasm/pkg/wasm_bg.wasm`

Acceptance criteria:

- [x] The artifact builder succeeds for a normal temporary output path.
- [x] Every asset above returns `200` with the expected content type.
- [x] `/`, `/pricing`, `/library`, `/account` and the WASM app render from the
      generated artifact with every expected asset route available and the
      WASM viewer initialized.
- [x] Desktop and 320 px mobile screenshots show no missing layout or viewer
      assets.
- [x] The artifact scan still rejects secrets, databases, docs, installer code
      and development files.
- [x] A repeatable artifact smoke command is documented and used before deploy.

Completion evidence:

```bash
scripts/test-cpanel-artifact-http.sh
```

The smoke verifies source asset routes, byte-identical packaged assets, all
public page routes, expected MIME types, the generated artifact allowlist, and
Chromium initialization of both the homepage and WASM viewer. Desktop and 320
px homepage screenshots were reviewed from the generated artifact.

### L-03 — Establish one commercial source of truth

Priority: **critical**

Status: **in progress — subscription/top-up credit contract implemented 2026-07-15**

Primary surface: `server-php/src/credits.php`, `server-php/src/stripe.php`,
`server-php/src/public_pages.php`, `server-php/src/i18n.php`, admin settings

Recorded product decisions:

- `credits` is an independent one-time top-up available with or without an
  active subscription.
- `atelier` and `pro` are subscriptions. Each grants its current
  admin-configured credit quantity after every unique paid Stripe invoice,
  including the initial paid invoice.
- Subscription Checkout itself does not grant credits. Failed invoices do not
  grant credits, and overlapping `invoice.paid` /
  `invoice.payment_succeeded` events for one invoice cannot grant twice.
- Changing a plan quantity affects the next paid invoice. Existing balances
  and historical ledger movements are not rewritten.

Product decisions still required:

- Approve cancellation, refund/reversal and unused-credit language. Current
  code leaves already granted credits on the account and has no automatic
  refund clawback.
- Decide whether fabrication plans are included in another purchase or remain
  separately billable.
- Approve the cost of every `product_code` in both languages.
- Make the public monetary amount and billing interval derive from verified
  Stripe Price data instead of static translation strings.

Required outcome:

- Backend product/Stripe configuration owns all price and credit quantities.
- Public pages render commercial values from that authority instead of static
  translation strings.
- Every paid action shows its cost before authorization.
- Repeat entitlements clearly say that the re-download is free.

Acceptance criteria:

- [ ] Pricing cards match the configured Stripe price and billing interval.
- [x] No page claims all premium downloads cost a fixed amount when catalog
      costs differ.
- [x] “Top-up” and “subscription” are used consistently on pricing and account
      billing surfaces in FR and EN.
- [x] FR and EN copy describe the same top-up and per-paid-invoice grant model.
- [x] Checkout metadata, webhook credit grants and displayed credit quantities
      match the admin offer catalog.
- [x] A catalog test fails when visible credit quantities and backend configuration
      diverge.

Current evidence:

```bash
scripts/test-stripe-plan-credits.sh
```

The regression proves one-time top-up behavior, paid-invoice subscription
grants, duplicate-event idempotency, failed-invoice behavior, plan resolution,
admin quantity changes, admin controls and pricing-page quantities. L-03 stays
open because Stripe monetary amounts/intervals, refunds and the remaining
product-cost decisions are not yet approved.

### L-04 — Harden account and admin authentication

Priority: **high**

Status: **complete — 2026-07-15**

Primary surface: `server-php/src/admin_actions.php`,
`server-php/src/admin_core.php`, `server-php/src/auth.php`, account routes in
`server-php/public/index.php`

Required outcome:

- Admin login is throttled by conservative IP/account-independent controls and
  produces useful security logs without recording secrets.
- Admin sessions enforce idle and absolute expiry and rotate on authentication.
- Email changes require verification of the new address before it becomes the
  account identity.
- Password changes require appropriate re-authentication and revoke other
  account sessions.
- The legacy bearer-token fallback is removed or assigned a documented removal
  deadline and explicit compatibility test.

Acceptance criteria:

- [x] Repeated failed admin login attempts are delayed or blocked.
- [x] A valid login still works after the rate-limit window.
- [x] Idle and absolute admin session expiry are tested.
- [x] Changing email does not silently preserve verified status.
- [x] Password change invalidates other active account sessions.
- [x] Admin path secrecy is not treated as the primary security control.

Completion evidence:

```bash
scripts/test-auth-security.sh
```

The regression proves cookie-only account authentication, account idle expiry,
current-password reauthentication, revocation of other sessions, pending email
verification, admin throttling, authentication-time session rotation and admin
idle/absolute expiry.

### L-05 — Prove the production-like application flow (excluding Stripe)

Priority: **critical**

Status: **repository verifier complete — real MySQL/SMTP staging evidence pending**

Primary surface: Namecheap-compatible staging, MySQL and SMTP

Per the owner’s instruction, payment-provider execution is outside this
seven-task program. Stripe prices, signed webhook, refund and cancellation
evidence remain under L-03 and the final paid-launch gate.

Run this sequence against a production-like staging deployment:

1. Register a new account.
2. Receive and use the activation email.
3. Log in through the secure cookie session.
4. Grant controlled staging credits through the audited admin path.
5. Confirm the expected ledger entry and credit balance.
6. Quote, authorize and consume a WASM export.
7. Authorize and download a library STL.
8. Verify one-shot authorization and free re-download behavior where applicable.
9. Review logs for correlation and sensitive-data handling.

Acceptance criteria:

- [ ] `/api/health` reports `env=production` and `db_driver=mysql` on staging.
- [ ] No staging or production request can fall back to SQLite.
- [ ] Activation and support emails arrive through the configured SMTP service.
- [ ] Admin credit adjustment creates the expected auditable ledger entry.
- [ ] Export and library authorization consume exactly the configured credits.
- [ ] Logs contain correlation data sufficient to diagnose a failed purchase.
- [ ] No secret, full token, password or payment payload is written to logs.

Repository evidence:

- `scripts/verify-staging.sh` enforces HTTPS, production/MySQL/current-schema
  health, public routes, HSTS and the hardened CSP.
- `docs/staging-evidence-template.md` records the real account, SMTP, export,
  library, session and log checks without storing secrets.

### L-06 — Replace placeholder legal and privacy content

Priority: **critical for paid launch**

Status: **repository controls complete — owner facts and qualified approval pending**

Owner: product owner with qualified legal review

The repository must publish approved content covering at least:

- business identity and contact information;
- privacy, cookies, processors, retention, deletion and user rights;
- product license and permitted use of generated and library files;
- prices, taxes, credit validity and unused-credit policy;
- subscription renewal and cancellation, if subscriptions remain;
- refund policy and digital-delivery limitations;
- account deletion and support process.

Acceptance criteria:

- [ ] Approved FR and EN versions are published and linked at purchase points.
- [x] Checkout consent and policy links are usable by keyboard and on mobile.
- [x] Account deletion has an operational process with auditable confirmation.
- [ ] The published policy matches actual Stripe and application behavior.

Repository evidence:

- FR/EN structured Terms and privacy/legal pages render a visible draft warning
  until all required business fields, policy version and effective date exist.
- Checkout refuses absent consent and unapproved policy configuration, then
  records the accepted policy version when a configured purchase handoff is
  created.
- The password-confirmed deletion request creates one high-priority support
  ticket and audit event; it does not erase accounting history before the
  retention policy is approved.
- `docs/legal-content-inputs.md` owns the remaining business and reviewer inputs.

## P1 — required before a broad beta

### L-07 — Add automated PHP and browser regression coverage

Status: **repository gate complete — first GitHub Actions run pending**

Add deterministic tests around the behavior carrying money or identity:

- account registration, activation, login, logout and session expiry;
- email/password changes and session revocation;
- export quote, authorization, atomic consume and entitlement repeat download;
- library preview isolation, authorization and protected original download;
- Stripe signature, idempotency, credit grant, refund and cancellation behavior;
- admin authentication, throttling, authorization and CSRF;
- artifact route and asset smoke checks;
- desktop/mobile browser flow for account, checkout handoff, library and app.

Acceptance criteria:

- [x] Tests use isolated disposable SQLite databases for local backend behavior.
- [x] A separate MySQL integration suite runs against the production schema.
- [x] Browser tests cover at least Chromium desktop and a 320-390 px viewport.
- [x] CI is configured to run PHP lint, JS syntax, Rust tests, mesh smoke, backend tests, browser
      tests and artifact validation on every proposed release change.
- [x] Tests assert business behavior and are not weakened to match failures.

Evidence: `scripts/test-all.sh`, `.github/workflows/release-gates.yml`, the local
MySQL schema smoke and disposable MySQL backup/restore drill. The workflow must
still be observed passing on GitHub before the gate is considered active.

### L-08 — Establish release operations

Status: **repository runbook and disposable restore complete — hosting proof pending**

- Document database and uploaded-library backup/restore procedures.
- Perform one restore drill before paid launch.
- Configure log rotation, retention and sensitive-field redaction.
- Add external health/uptime monitoring and alerts.
- Document deployment, rollback, Stripe webhook replay and incident steps.
- Move schema work behind an explicit migration/version gate instead of doing
  expensive schema inspection on every request.

Acceptance criteria:

- [ ] A fresh staging deployment and rollback are repeatable from documentation.
- [x] A backup is restored successfully and spot-checked in a disposable MySQL drill.
- [ ] Alerts reach the owner for downtime and repeated payment/webhook errors.
- [x] A release checklist records version, migration, artifact hash and smoke
      results.

Evidence: `docs/release-operations.md`, `docs/release-record-template.md`,
`scripts/release-check.sh`, explicit packaged migration/retention commands, and
`scripts/test-backup-restore-mysql.sh`. A real hosting restore, rollback and
alert-delivery test cannot be substituted with local evidence.

### L-09 — Complete the mobile and accessibility pass

Status: **repository/browser pass complete — screen-reader and zoom review pending**

Apply the existing HIG audit to public pages, account, admin and the WASM app:

- give tabs correct roles, selected state, keyboard behavior and relationships;
- add `type="button"` and `aria-pressed` where button state is toggled;
- keep primary interactive targets near 44 x 44 CSS pixels;
- raise critical 9-11 px interface text to a legible size;
- reduce the mobile viewer overlay and use a genuine drawer/sheet pattern for
  editor controls;
- trap and restore focus in billing dialogs;
- ensure errors are human-readable and associated with the affected field;
- test zoom, keyboard-only use and a screen reader on money-related flows.

Acceptance criteria:

- [ ] All core flows work without a mouse.
- [x] Focus is visible and predictable in the implemented tab/dialog contracts.
- [x] No essential app control is clipped or obscured at 320 px in Chromium.
- [x] Billing state and cost are announced to assistive technology.
- [x] Account and admin tables have keyboard-focusable horizontal-scroll regions.

Evidence: semantic Rust-rendered tabs/panels/toggles, keyboard arrow navigation,
focus-trapped/restored preview dialogs, 44 px targets, the 48/52 mobile
viewer/editor sheet, `scripts/test-accessibility-mobile.sh`, and packaged
Chromium desktop/320 px DOM and screenshot review. Manual screen-reader,
keyboard-only end-to-end purchase and 200% zoom checks remain owner evidence.

### L-10 — Finish security and abuse controls

Status: **repository controls complete — real HTTPS HSTS check pending**

- Add appropriate rate limits for tickets, activation, exports and webhook
  failure paths without blocking legitimate Stripe retries.
- Extract inline scripts so CSP can remove `unsafe-inline` from `script-src`.
- Configure HSTS at the HTTPS host and verify all cookies are `Secure` in
  production.
- Set explicit upload, triangle, STL, ZIP and request-processing ceilings.
- Define retention/cleanup for account sessions, activation codes,
  authorizations and operational logs.
- Review the vendored Three.js version and document dependency provenance and
  the safe upgrade process.

Acceptance evidence:

- [x] Ticket, activation, export/consume and invalid-webhook paths have bounded limits.
- [x] Script CSP no longer permits `unsafe-inline`; PHP inline scripts use request nonces and the static bootstrap is external.
- [x] Production cookies are Secure/HttpOnly/SameSite and HSTS is configured for HTTPS responses.
- [x] Request, imported STL, triangle, upload, ZIP and generated-output ceilings are enforced.
- [x] A tested cleanup command covers sessions, verification secrets, authorizations, operational logs, notifications and retained Stripe idempotency rows.
- [x] Vendored Three.js provenance, hash, current-version gap and safe upgrade procedure are documented.

Evidence: `scripts/test-security-controls.sh`,
`scripts/test-retention-cleanup.sh`, `scripts/test-auth-security.sh` and
`docs/dependency-provenance.md`. Confirm HSTS and Secure cookies once more at
the real TLS terminator because local forwarded-HTTPS evidence cannot prove the
hosting layer.

## P2 — after the launch gates are stable

These items improve maintenance and scale but should not delay the focused P0
work unless they directly block a safe fix:

- continue the phased decomposition in `docs/refactoring-plan.md`;
- consolidate duplicated STL preview logic;
- split the PHP front controller and oversized admin renderer by ownership;
- split browser orchestration and Rust geometry/UI modules;
- centralize shared translation ownership where practical;
- add performance budgets and production capacity measurements.

## Verification baseline

The 2026-07-15 audit established this local baseline:

- all PHP files linted successfully;
- `node --check app/app.js` passed;
- `node --check server-php/public/library-preview.js` passed;
- `cargo check` passed;
- `cargo test` passed: 27 tests, 0 failures;
- `node scripts/mesh-smoke.mjs` passed all presets;
- credit quote/authorize/consume and entitlement behavior passed against an
  isolated SQLite database;
- production fail-closed behavior passed when MySQL configuration was absent;
- the artifact allowlist build passed, but runtime asset checks exposed L-02;
- desktop/mobile visual checks were completed for the public site and WASM app.

Run the relevant subset after every task and the full set before a release:

```bash
NICHOIR_REQUIRE_BROWSER=1 scripts/test-all.sh
```

The 12-stage command passed on 2026-07-15: PHP/JS syntax, 27 Rust tests,
geometry, commercial-credit, authentication/deletion/consent, protected
library, security headers, retention, schema release, accessibility/mobile and
packaged Chromium gates. The production MySQL schema smoke and checksummed
database/library restore drill also passed against disposable MySQL 8.0.

The artifact build alone is not a deployment test; the canonical gate includes
an HTTP/browser smoke against the packaged directory.

## Public launch gate

Do not mark the product ready because a time estimate has elapsed. A public paid
launch requires evidence that all of the following are true:

- [ ] L-01 through L-06 are complete.
- [ ] The P1 automated regression suite and CI gate are active.
- [ ] The production-like MySQL/Stripe/SMTP workflow passes from registration
      through paid download and refund/cancellation behavior.
- [ ] The generated cPanel artifact passes asset, route, secret and browser
      smokes.
- [ ] Backup restore, rollback, monitoring and incident contacts are proven.
- [ ] Legal/commercial copy has been approved and matches runtime behavior.
- [ ] Keyboard and mobile checks pass for registration, purchase and download.
- [ ] The release owner records a final go/no-go decision and remaining accepted
      risks.

## Progress log

Add one entry per completed launch task. Do not mark a task complete without its
acceptance evidence.

| Date | Task | Change/decision | Verification evidence | Residual risk |
|---|---|---|---|---|
| 2026-07-15 | Audit baseline | Paid launch held; plan created | Checks recorded above | L-01 through L-10 remain open |
| 2026-07-15 | L-01 | Public previews changed to PNG; original and sampled STL geometry made admin-only | `scripts/test-library-preview-security.sh`; PHP/JS syntax checks | L-02 through L-10 remain open |
| 2026-07-15 | L-02 | Added missing public assets and aligned local/artifact routing | `scripts/test-cpanel-artifact-http.sh`; Chromium desktop/mobile review | L-03 through L-10 remain open |
| 2026-07-15 | L-03 partial | Defined independent top-ups plus admin-configured Atelier/Pro credits per paid invoice; added grant idempotency and dynamic quantity copy | `scripts/test-stripe-plan-credits.sh`; preview security and cPanel artifact smokes | Stripe monetary price/interval authority, refund policy and remaining catalog decisions keep L-03 open |
| 2026-07-15 | L-04 | Added bounded admin/account sessions, admin login throttling, verified email changes, password reauthentication/session revocation and removed bearer fallback | `scripts/test-auth-security.sh`; PHP lint | None within the documented authentication contract |
| 2026-07-15 | L-05 repository | Added strict HTTPS production/MySQL/schema/header verifier and a real-evidence worksheet for SMTP, accounts, exports and library downloads | `scripts/verify-staging.sh` syntax/config review; local fail-closed and artifact tests | Real staging MySQL, SMTP, TLS and workflow evidence pending |
| 2026-07-15 | L-06 repository | Replaced one-paragraph placeholders with structured FR/EN Terms/privacy surfaces, versioned purchase consent and a reauthenticated auditable deletion request | `scripts/test-auth-security.sh`; packaged `/terms` and `/legal` content/browser smoke | Business identity, commercial decisions and qualified legal approval pending |
| 2026-07-15 | L-07 repository | Added one 12-stage local gate and GitHub workflows for local contracts, Chromium, production MySQL schema and restore drill | `scripts/test-all.sh`; local isolated MySQL schema/restore tests | First GitHub Actions run must pass |
| 2026-07-15 | L-08 repository | Moved production schema changes behind an explicit release marker, packaged migration/retention CLI, and added backup/restore/release/rollback/incident records | `scripts/test-schema-release.sh`; disposable MySQL backup/restore drill | Real cPanel deployment/rollback/restore and alert delivery pending |
| 2026-07-15 | L-09 repository | Added semantic tabs/toggles/panels, keyboard navigation, dialog focus containment, live statuses, 44 px targets and a 320 px viewer/editor sheet | `scripts/test-accessibility-mobile.sh`; packaged Chromium desktop/320 DOM and screenshot review | Manual screen-reader, keyboard-only purchase and 200% zoom review pending |
| 2026-07-15 | L-10 repository | Added strict nonce CSP/HSTS/cookies, endpoint limits, file/triangle/output ceilings, retention cleanup and vendored dependency provenance | `scripts/test-security-controls.sh`; `scripts/test-retention-cleanup.sh`; auth and artifact gates | Verify HSTS/Secure cookies at the real TLS host |
