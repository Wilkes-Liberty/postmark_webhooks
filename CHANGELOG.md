# Changelog

## [Unreleased]

## [1.4.2] - 2026-12-29

### Changed
- Removed duplicate checks from GitHub Actions. Drupal.org runs the shared Drupal checks.
- The optional MCP submodule supports MCP Sentinel 2.22 or later and 3.x
  (`>=2.22.0, <4.0.0`), and CI tests both. The tools now
  require Sentinel's exfiltration-guard service, so a missing guard stops the
  tool instead of skipping the profile's response-size cap.

### Fixed
- Test response privacy with Guzzle 8 and check operator forms with the current administration theme.
- Install and upgrade commands use `^1.4`, and the upgrade steps include update 10008. The Drupal 12 note for the MCP submodule names Tool API as the only blocker (#3650047).
- CI installs `drupal/core` in place of `drupal/core-recommended`, which pins
  `masterminds/html5` to a version Composer blocks over security advisories.
  Advisory blocking stays on. The module is unchanged.

## [1.4.1] - 2026-12-22

### Changed
- Release packages no longer include CI configuration or `CONTRIBUTING.md`.
  Tests still ship so the published package can be verified as installed.

### Fixed
- The Postmark Webhooks health findings are back on the status report. They
  lived in a procedural `hook_requirements()` marked
  `#[LegacyRequirementsHook]`, which Drupal 11.3 and later never call. They now
  come from a `hook_runtime_requirements()` implementation, and the Drupal 10
  severity fallback is gone.

## [1.4.0] - 2026-12-22

### Changed
- Requires Drupal 11.4 or later. Drupal 10.6 and 11.3 reached end of life upstream on 2026-12-11; earlier releases of this module remain available for sites still on them. Database transactions now commit explicitly with `commitOrRelease()`, so Drupal 11.5 no longer reports a deprecation on each write.

## [1.3.1] - 2026-11-06

### Tests
- `CoreVersionRequirementTest` reads the module `composer.json` from the drupal.org project mount, where the 1.3.0 pipeline read the expanded project file and got a null constraint. The `postmark_webhooks_mcp` kernel tests skip when Tool API and MCP Sentinel are not installed, as on drupal.org CI; the GitHub workflow installs both and still runs them.

## [1.3.0] - 2026-10-29

### Changed
- #3628211: Declare Drupal 12 compatibility (`^10.6 || ^11.3 || ^12`) on the
  base module and the reconciliation submodule. The advertised 10.3 floor is
  raised to the same 10.6 and 11.3 floors as field_guard, file_gate and
  menu_autopilot because Drupal 12 removes the `REQUIREMENT_*` constants
  (replaced in 11.2 by `RequirementSeverity`). Status-report severities use
  the enum from 11.2 and the constants on 10.6. The optional
  `postmark_webhooks_mcp` and `postmark_webhooks_mailer` submodules stay on
  `^10.6 || ^11.3` because Tool API and Mailer Plus have not declared Drupal
  12.
  https://www.drupal.org/project/postmark_webhooks/issues/3628211
- Use independent changelog fragments for pull requests and the shared validator for lossless release preparation.

## [1.2.1] - 2026-10-01

- Documentation-only changes skip the full CI matrix. A change to the
  workflow file still runs the full matrix.

## [1.2.0] - 2026-09-19

- #3624451: Stop storing subscriber exception text in the integration outbox.
  `last_error` kept the message after replacing only text shaped like
  `name@host`, so a URL, a query-string token, a header value or a URL-encoded
  mailbox stayed in the table and in `drush postmark-webhooks:outbox` output.
  It now holds a fixed-format summary: the exception class, an HTTP status
  when the exception exposes one, and a reason code. The exception message is
  never read. The delivery-failure log line carries the same summary. Update
  10008 rewrites existing values in 250-row batches, and the Drush command
  applies the same rewrite on read until the update has run. Run
  `drush updatedb`. `last_error` is less detailed than before; log the cause in
  your subscriber if you need it.
  https://www.drupal.org/project/postmark_webhooks/issues/3624451
- #3624443: Add the optional `postmark_webhooks_mcp` submodule. It exposes six
  read-only Tool API plugins governed by MCP Sentinel: health, diagnostics,
  delivery preview, message timeline, outbox status and drift reports. No tool
  returns a mailbox or a secret. The base module's dependencies and Drupal
  floor are unchanged; the submodule requires Drupal 10.6 or 11.3 and later.

### Upgrading from 1.1.0

Back up the database, `composer require drupal/postmark_webhooks:^1.2`, then
run `drush updatedb -y` and `drush cache:rebuild`. Update 10008 rewrites stored
outbox errors into the fixed-format summary. There is no schema change, and the
public suppression contract is unchanged. Enable `postmark_webhooks_mcp` only
if you use Tool API and MCP Sentinel.

## [1.1.0] - 2026-09-07

- #3621495: Dual-write operator audits to audit_chain when it is installed.
  Fail open. Keep the local table. Never send a mailbox.

### Upgrading from 1.0.1

Back up the database, `composer require drupal/postmark_webhooks:^1.0`, then
`drush cache:rebuild`. There is no new update hook. Enable
`drupal/audit_chain` separately if you want the optional dual-write. The
public suppression contract is unchanged.

### Upgrading from 1.0.0

Follow the 1.0.1 notes for update 10007, then this release. Drupal 11 sites
that failed that update on 1.0.0 can complete it on 1.0.1 or later.

## [1.0.1] - 2026-09-07

- #3621301: Create the integration outbox and drift-report tables from hook_schema() during updates. Drupal 11 removed drupal_get_module_schema(), which caused updatedb to fail.

### Upgrading from 1.0.0

Back up the database, `composer require drupal/postmark_webhooks:^1.0`, then
`drush updatedb -y` and `drush cache:rebuild`. Drupal 11 sites that failed
update 10007 on 1.0.0 can complete that update on 1.0.1. The public
suppression contract is unchanged.

## [1.0.0] - 2026-09-07

- #3621236: Verify operator forms in Claro: associated instructions, named result regions, field-level filter errors, destructive confirmation controls and Cancel on erasure. Live screen-reader certification remains outstanding.
- #3621235: Add configurable multi-batch retention draining with a lock, optional wall-time budget, CLI drain command and oldest-expired backlog visibility. The 250-row batch size is unchanged. Durable suppression and operator audits are not deleted.
- #3621234: Add a permission-controlled MessageID timeline for retained delivery, bounce and complaint events. Lookup stays in the form, not URLs. Delivery is provider evidence and does not override suppression. The view does not claim to be a complete provider archive.
- #3621231: Add optional named source profiles in settings.php that bind independently rotated webhook credentials to server and stream pairs. Authenticate the credential first, then reject cross-profile payloads before storage. The shared secret remains the default; it is ignored while any profile is usable.
- #3621232: Add an opt-in transactional outbox for typed integration events after accepted webhooks and suppression changes. Delivery is at-least-once after commit; subscriber failure does not undo suppression. Duplicate webhooks and rolled-back transactions create no extra notifications.
- #3621233: Add opt-in scheduled read-only reconciliation previews and suppression drift reports. Cron scans completed UTC dates with per-source locks and resumable cursors, never applies imports, and does not infer consent from provider absence.
- #3621230: Add configurable webhook health evaluation, status-report and Drush output, and optional hook-based alerts that do not send mail. Quiet sites stay unknown unless an activity window is configured.
- #3621229: Document the 1.x public suppression contract, mark implementation classes internal, and add an external-consumer example with contract tests. Core mail and the Mailer Plus adapter keep using that interface.
- #3621228: Lead README and project-page copy with installation, correct event-storage and privacy claims, and consolidate the alpha1 upgrade runbook.
- #3621227: Verify the Drupal.org 1.0.0-alpha2 archive through Composer, including an alpha1-to-alpha2 file replacement. Record live sandbox Postmark webhook acceptance (provider verify, Delivery/Bounce/SubscriptionChange, SpamComplaint via the verify test tool, Basic Auth rotation and 401 recovery, GET-only reconciliation).
- #3621226: Verify installation, upgrades, concurrent intake, unique keys, privacy, retention and indexed lookups on MySQL 8.4, MariaDB 10.11 and SQLite in addition to PostgreSQL 16.
- #3621225: Run kernel, HTTP, upgrade, reconciliation and Drush checks on Drupal 10.6, 11.3 and 11.4 with PHP 8.3 and a current compatible PHP version. Keep Mailer Plus 1.6.2 and 2.0.2 on the supported matrix, isolate the advertised Drupal 10.3 floor from Composer audit blocking, and record resolved package versions in CI.

### Upgrading from alpha2

Back up the database, `composer require drupal/postmark_webhooks:^1.0`, then
`drush updatedb -y` and `drush cache:rebuild`. Alpha2 sites run update 10007,
which creates an empty integration outbox table. Sites that enabled
`postmark_webhooks_reconcile` also run that submodule's 10001 for drift-report
storage. Optional health, source profiles, integration events, scheduled
reconciliation, MessageID timeline and retention-drain features stay off until
configured. The public suppression contract is unchanged.

### Upgrading from alpha1

Alpha1 sites still run every module update through 10007. Follow the alpha2
upgrade notes for 10001–10006, then 10007. There is no supported downgrade;
restore the pre-upgrade dump with the previous package files.

This is the first stable release. PostgreSQL 16 is the default CI database.
MySQL 8.4, MariaDB 10.11 and SQLite are also verified. The advertised Composer
command is `composer require drupal/postmark_webhooks:^1.0`.

## [1.0.0-alpha2] - 2026-09-06

- #3621137: Verify real subdirectory HTTP deployment and complete responsive operator-form integration coverage.
- #3621136: Add optional read-only provider reconciliation with reviewed digests and atomic local import checkpoints.
- #3621135: Add audited recipient export and bounded history erasure while retaining suppression, and remove stored provider free text.
- #3621130: Add a protected recipient inspector and CSRF-confirmed, audited source-specific hard-bounce recovery.
- #3621131: Add read-only policy previews, structured Drush diagnostics and privacy-safe atomic intake counters.
- #3621128: Add an optional Mailer Plus adapter that checks final recipients before native and compatibility transport.
- #3621129: Apply ordered subscription suppression and source-specific hard-bounce recovery without clearing consent protections.
- #3621132: Add explicit source-scoped policy and settings-bound intake source restrictions while preserving the site-wide default.
- #3621134: Bound each retention cleanup to 250 rows without changing durable suppression.
- #3621133: Accept a settings-only previous webhook secret until a fixed expiry; reject malformed active credentials safely.
- #3621125: Generate endpoint URLs through routing and verify HTTP authentication and settings access.
- #3621123: Check every To/Cc/Bcc recipient before core mail transport and reject malformed lists safely.
- #3621121: Preserve minimal suppression evidence independently of event retention, including alpha upgrades.
- #3621124: Use validated provider occurrence times and preserve newer evidence on delayed events.
- #3621126: Expose one injectable, typed suppression policy for integrations and diagnostics.
- #3621122: Validate webhook object shape, fields, body size and imported settings. Reject missing, empty or padded Bounce types before claiming event identity so corrected retries can establish suppression.
- #3621119: Preserve distinct webhook events and recipients with a versioned event identity.
- #3621120: Enforce retry deduplication atomically, preserving legacy rows during upgrade and propagating unrelated database failures.

### Upgrading from alpha1

Back up the database, update the package and run `drush updatedb -y` followed by
`drush cache:rebuild`. Updates preserve retained event rows and backfill minimal
suppression evidence before scrubbing legacy provider descriptions and payloads.
History already discarded by alpha1 cannot be reconstructed locally. Hard-bounce
and complaint suppression now survives history retention. Review suppression
policy before resuming mail; recovered provider state is an optional, reviewed
operation. The Mailer Plus and reconciliation submodules remain opt-in.

This is an alpha release. PostgreSQL 16 is the verified database target; the
integration matrix covers Drupal 10.3/PHP 8.3 and Drupal 11/PHP 8.4.

## [1.0.0-alpha1] - 2026-09-05

- Initial standalone Postmark Webhooks release in the Chronicle package group.
- Receive bounce, spam and delivery events using HTTP Basic Auth and HTTPS.
- Keep the webhook secret in settings.php; return 503 when unconfigured.
- Suppress Drupal mail using configurable bounce and complaint windows, with
  case-insensitive recipient matching and redacted watchdog messages.
- Acknowledge repeated MessageIDs without another insert; omit raw payloads.
- Purge event history through cron with configurable retention.
- Provide settings UI, Drush status command and kernel regression tests.
- Document retention, deduplication and native Symfony Mailer limitations.
