# Integration verification

## Supported CI matrix (issue #3621225)

Verified against upstream lifecycle on 2026-12-21:

- Drupal 10.6.x and 11.3.x reached end of life on 2026-12-11 and are no longer
  claimed.
- Drupal 11.4.x is the oldest supported Drupal 11 minor and the module floor.
- Drupal 11.5.x is the current Drupal 11 minor.
- PHP 8.3 is the module floor. PHP 8.5 is current and is supported by Drupal 11.4
  and 11.5.

Each job installs an isolated Composer fixture, records the resolved PHP, Drupal
core, Drush and optional Mailer Plus versions in the GitHub Actions summary, then
runs Drupal coding standards, the kernel/HTTP suite (including upgrades), optional
reconciliation, Drush discovery and a real `/subdirectory` HTTP fixture on
PostgreSQL 16. Mailer jobs also run native and compatibility transport cancellation.

Supported jobs use Composer's default insecure-package block and `composer audit
--abandoned=report`. Security advisories fail the job; abandoned packages are
printed and do not fail it. Exact resolved versions come from the CI summary
for each run, not from this file.

| Job | Drupal | PHP | Mailer Plus | Audit |
| --- | --- | --- | --- | --- |
| d11.4-php8.3 | 11.4.* | 8.3 | none | yes |
| d11.4-php8.5-mailer-1.6 | 11.4.* | 8.5 | 1.6.2 | yes |
| d11.4-php8.5-mailer-2.0 | 11.4.* | 8.5 | 2.0.2 | yes |
| d11.5-php8.5 | 11.5.* | 8.5 | none | yes |
| d11.5-php8.5-mailer-2.0 | 11.5.* | 8.5 | 2.0.2 | yes |

Mailer Plus 1.6.2 and 2.0.2 both declare Drupal `^10.3 || ^11`. 1.6.2 is the latest
1.6 release; 2.0.2 is the latest 2.x release as of this check. The matrix keeps
both lines on the Drupal 11.4 floor and runs 2.x on current Drupal 11.5. It is not a full Drupal × PHP × mailer Cartesian product.

The advertised range is `^11.4 || ^12`. Drupal 10.6 and 11.3 are past upstream
security support and are no longer claimed. There is no GitHub Drupal 12
job: 12 is still a moving target, and Mailer Plus and MCP Sentinel have not
declared it. The Drupal.org GitLab pipeline exposes next-major as a manual job.

## Fixture contents

Synthetic bounce, complaint and subscription fixtures follow Postmark's official
examples; their provenance is recorded beside the JSON files. Assertions cover
authentication denial, retry identity, private-field exclusion and transport
cancellation. Upgrade tests cover retained legacy evidence and restartable schema
or privacy updates. Reconciliation tests use a fake HTTP transport, not a live API.
No provider credentials or real mail are used.

## Operator-form checks

Live browser checks used a disposable site at a 375 × 812 viewport with the Stark
theme. Settings, policy preview, inspector, recovery confirmation, export and
history-erasure confirmation all fit without horizontal scrolling. Checks verified
accessible labels, recipient-to-mail-path focus order, keyboard submission,
evidence expansion, confirmation navigation/cancellation and repeated submissions.
The tests found and fixed oversized default input widths and private injected
properties lost during Drupal form-cache serialization. HTTP regressions preserve
the repeated-submit and CSRF contracts.

Claro coverage for labels, associated instructions, field-level errors, status
regions, CSRF and confirmation Cancel/destructive controls is in
[accessibility-verification.md](accessibility-verification.md). That document
also records remaining live screen-reader and zoom limits. PostgreSQL 16 remains the default matrix. MySQL 8.4, MariaDB
10.11 and SQLite run on Drupal 11.4/PHP 8.3 and Drupal 11.5/PHP 8.5; see
[database-verification.md](database-verification.md). The Drupal.org archive
is verified separately; see
[published-package-verification.md](published-package-verification.md). Live
Postmark webhook acceptance for that archive (sandbox server, provider verify,
Delivery/Bounce/SubscriptionChange, SpamComplaint via the verify test tool,
Basic Auth rotation and 401 recovery, GET-only reconciliation) is recorded in
the same file. Direct
Symfony transports and custom processors that mutate recipients after the
adapter callback remain outside the documented adapter boundary.
