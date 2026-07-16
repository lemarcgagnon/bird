# Release operations

This runbook is the operator contract for a cPanel release. A release is not
complete until its record is copied from `docs/release-record-template.md` and
filled with real evidence. Stripe activation is a separate gate.

## Before deployment

1. Run `scripts/release-check.sh /tmp/nichoir-release-YYYYMMDD` from a clean
   release checkout. Keep `RELEASE-SHA256SUMS` with the release record.
2. Confirm the production config remains outside `public_html`, debug and
   unsigned webhooks are disabled, MySQL is selected, and SMTP credentials are
   installed.
3. Run `scripts/backup-production.sh` with the six required `NICHOIR_*`
   variables. Copy the returned checksummed directory to a second storage
   location before changing files or schema.
4. Record the current deployed artifact identifier and preserve it for
   rollback. Never use the mutable source tree as the rollback package.

## Deployment order

1. Upload the new `nichoir_private` runtime and `public_html` assets to a new
   versioned directory when the host permits it. Keep the old version intact.
2. Install the real private `config/production.php`; the artifact contains only
   an example.
3. Before routing traffic, run:

   ```bash
   php /home/USERNAME/nichoir_private/server-php/bin/migrate.php
   ```

   The command must return `ok=true` and the release marker. Production HTTP
   requests only verify this marker and return 503/500 if it is absent; they do
   not run DDL.
4. Switch the public wrapper/files, then run
   `scripts/verify-staging.sh https://the-real-origin.example` from outside the
   host. Complete the account/email/export/library worksheet as well.
5. Observe error logs, response latency and support traffic during the limited
   rollout. Attach the monitoring alert test to the release record.

## Rollback

For a code-only fault, restore the prior immutable `public_html` and
`nichoir_private` versions together, then rerun health and public-route checks.
Do not mix PHP from one release with migrations/runtime modules from another.

For a schema/data fault, stop traffic first. Restore into an empty database and
empty library directory with `scripts/restore-production.sh
--confirm-empty-target`, verify it separately, and only then change production
configuration to the restored targets. The restore command refuses non-empty
targets and validates archive hashes. Never overwrite a live database as a
rollback shortcut.

## Scheduled maintenance

- Run `server-php/bin/run-retention-cleanup.php` daily from cPanel cron and
  alert if it returns non-zero. It verifies the schema marker before deleting
  anything.
- Run a database plus private-library backup at least daily; retain encrypted
  copies off-host according to the approved privacy/financial policy.
- Perform a restore drill at least quarterly and before public paid launch.
  `scripts/test-backup-restore-mysql.sh` is the disposable engineering drill;
  the hosting drill must be recorded separately.
- Database application logs have code-enforced retention. Configure host/PHP
  error-log rotation separately; `deployment/namecheap/logrotate.nichoir.example`
  is a reference for hosts that expose logrotate.

## Monitoring and incidents

Monitor `/api/health` from outside the hosting provider every five minutes.
Require HTTP 200, `ok=true`, `env=production`, `db_driver=mysql`, and the
expected schema release. Also monitor the homepage and alert on certificate
expiry. The alert destination must be tested, not merely configured.

For an incident: stop new paid acquisition if entitlements, downloads or data
integrity are uncertain; preserve logs and the last release/backup identifiers;
identify the first affected time; rollback code or restore data using the
procedures above; verify account, export and library authorization; notify
customers according to the approved legal policy; and write a short timeline
with corrective actions. Never replay an unsigned webhook or edit credit
balances directly without an audit entry.
