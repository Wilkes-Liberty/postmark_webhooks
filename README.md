# Postmark Webhooks

Receives Postmark bounce, spam, and delivery webhooks and suppresses outbound
Drupal mail to addresses that bounced or complained. This module does not send
mail. Pair it with [Postmark](https://www.drupal.org/project/postmark) or another
mail backend that uses Drupal's mail manager.

Requires PHP 8.3 or later and Drupal 11.4 or later, including Drupal 12. The module appears in the
**Chronicle** package group on the Extend page.

Installation, alpha1 and alpha2 upgrades, interruption recovery and
restore-based rollback are in
[docs/installation-upgrade.md](docs/installation-upgrade.md).

## Installation and configuration

```sh
composer require drupal/postmark_webhooks:^1.4
drush en postmark_webhooks
```

Set a long random secret in `settings.php`, preferably from an environment
variable supplied by your hosting platform:

```php
$settings['postmark_webhooks.webhook_secret'] = getenv('POSTMARK_WEBHOOK_SECRET') ?: '';
```

The secret is never stored in exported configuration or displayed in the admin
form. An empty, missing or non-string active secret makes the endpoint return
**503** and record nothing. Missing or incorrect credentials return **401**.

To rotate without interrupting requests in flight, deploy the new active secret
and retain the old one temporarily in settings:

```php
$settings['postmark_webhooks.previous_webhook_secret'] = [
  'secret' => getenv('POSTMARK_WEBHOOK_PREVIOUS_SECRET') ?: '',
  'expires' => 1790000000, // Replace with an explicit Unix expiry timestamp.
];
```

Choose the shortest practical overlap, update the Postmark dashboard credential,
then remove the previous setting. The previous secret is accepted only while the
current time is strictly before the integer expiry. At expiry it returns 401.
Malformed previous settings are ignored; a valid active secret continues working.
A previous credential never substitutes for a missing or malformed active one.
Neither credential is read from Drupal configuration or included in diagnostics.
`WebhookCredentials::rotationStatus()` reports only absent, invalid, active or
expired; it does not reveal values. Expiry is fixed, never extended by requests.
Malformed `source_profiles` maps are reported on `source_profiles.malformed`,
not as `previous_secret_status`.

Sites that receive webhooks from more than one Postmark server can bind each
credential to server and stream pairs. Put named profiles in settings.php, not
configuration:

```php
$settings['postmark_webhooks.source_profiles'] = [
  'marketing' => [
    'secret' => getenv('POSTMARK_WEBHOOK_SECRET_MARKETING') ?: '',
    'sources' => [
      ['server_id' => '23', 'message_stream' => 'outbound'],
    ],
  ],
];
```

During rotation, add a non-empty `previous.secret` and an explicit Unix
`expires` timestamp. Omit `previous` otherwise. An empty previous secret is
ignored; a malformed non-empty previous fails closed with 503.

Authenticate the profile credential first, then accept only that profile's
sources. A payload for another profile's server is 403 and is not stored.
`revoked => TRUE` rejects that profile immediately while keeping its bindings
reserved. Duplicate secrets or duplicate server/stream bindings fail closed
with 503. A source-less body is 403. While any profile is usable, the shared
`webhook_secret` and `previous_webhook_secret` are not accepted. To migrate,
copy the current secret into a named profile with the current allowlist as
its sources, then remove the shared keys. After every profile is revoked, the
shared current and previous secrets are the fallback. Profile ids appear in
diagnostics; secrets do not.

In your Postmark server's message stream, configure bounce, spam complaint and
delivery webhooks with this URL shape, replacing the example host and password:

```text
https://postmark:URL_ENCODED_SECRET@example.com/api/webhooks/postmark
```

Postmark sends these credentials as HTTP Basic Auth. The password must match
the settings value; `postmark` is the conventional username. Use HTTPS, preserve
the `Authorization` header through your proxy, and keep credentials out of
logs. Copy the webhook URL from the admin form and add credentials in Postmark.
The URL is generated through
Drupal routing and includes the installation base path and trusted proxy context.
The displayed URL contains no credentials.

Restrict access at your firewall or reverse proxy to the current
[Postmark webhook IP addresses](https://postmarkapp.com/support/article/800-ips-for-firewalls#webhooks).
IP allowlisting complements authentication; it does not replace the secret.
Postmark does not send `X-Postmark-Signature` or support payload HMAC signing.
See [Postmark's webhook security documentation](https://postmarkapp.com/developer/webhooks/webhooks-overview).

Configure suppression and retention at
`/admin/config/services/postmark-webhook`. The required permission is
`administer postmark webhook settings`.

## Upgrading from 1.1.0

Back up the database, `composer require drupal/postmark_webhooks:^1.4`, then
run `drush updatedb -y` and `drush cache:rebuild`. Update 10008 rewrites stored
integration outbox errors into a fixed-format summary. There is no schema
change. Enable `postmark_webhooks_mcp` only if you use Tool API and MCP
Sentinel.

## Upgrading from 1.0.1

Back up the database, `composer require drupal/postmark_webhooks:^1.4`, then
run `drush updatedb -y` and `drush cache:rebuild`. Update 10008 rewrites stored
integration outbox errors into a fixed-format summary. Enable
`drupal/audit_chain` separately if you want the optional operator-audit
dual-write.

## Upgrading from 1.0.0

Back up the database, `composer require drupal/postmark_webhooks:^1.4`, then
run `drush updatedb -y` and `drush cache:rebuild`. Drupal 11 sites that
failed update 10007 on 1.0.0 can complete that update on 1.0.1 or later.

## Upgrading from 1.0.0-alpha2

Back up the database, `composer require drupal/postmark_webhooks:^1.4`, then
run `drush updatedb -y` and `drush cache:rebuild`. Alpha2 sites run updates
10007 and 10008. Optional features stay off until configured.

## Upgrading from 1.0.0-alpha1

Back up the database and `settings.php`, update the package, then run
`drush updatedb -y` and `drush cache:rebuild`. Updates 10002, 10006 and
10008 process 250 rows per batch and resume if interrupted. There is no supported downgrade:
roll back by restoring the pre-upgrade dump with the previous package files.

The upgrade preserves retained event rows and backfills durable suppression
before scrubbing legacy provider descriptions and payloads. History already
discarded by alpha1 cannot be reconstructed locally. Deleting event history,
then or later, does not restore consent. Full steps, verification and rollback
are in [docs/installation-upgrade.md](docs/installation-upgrade.md).

## Suppression rules

Suppression is enabled by default and runs through `hook_mail_alter()`.

| Event or bounce type | Behavior |
| --- | --- |
| Bounce: HardBounce, BadEmailAddress, ManuallyDeactivated, Unsubscribe | Suppress permanently using durable evidence |
| SpamComplaint, SpamNotification | Suppress without a time window by default; optionally limit with `complaint_suppression_days` |
| Bounce: Transient, SoftBounce, DnsError, MailboxFull, MessageTooLarge | Suppress for `bounce_suppression_days`, default 30; 0 disables soft-bounce suppression |
| Delivery, Open, Click, Subscribe, unknown events | Log only; do not clear previous suppression |

`complaint_suppression_days: 0` means permanent suppression. Cron retention
applies only to event history. Each batch deletes at most 250 expired rows,
oldest first. Cron runs one batch by default (`event_retention_batches`). A
site that outpaces that can raise the batch count or set a wall-time budget
(`event_retention_time_budget_seconds`). Interrupted cleanup resumes on the
next invocation without a separate cursor. Overlapping cron and CLI drains
share a lock; the loser skips. Durable suppression, release markers and
operator audits are not deleted. `drush postmark-webhooks:retention-drain`
runs the same bounded drain on demand. Health reports whether expired history
exceeds the warning threshold and the oldest expired receipt time, using
indexed one-row probes rather than a full count. Throughput assumptions for
the 250-row batch are in [docs/retention-benchmark.md](docs/retention-benchmark.md). Minimal per-recipient, source and reason evidence
lives in `postmark_suppression` and survives event deletion. The latest occurrence
for each reason is retained, so an old event cannot reset a temporary window.
Changing window settings re-evaluates this evidence; disabling suppression does
not delete it. Delivery and other log-only events never clear a block.

Recipient matching is case-insensitive, including historical mixed-case rows.
Incoming recipients are normalized to lowercase. Every To, Cc and Bcc recipient
is checked, including arrays of header values and quoted display names containing
commas. One suppressed recipient blocks the whole message; allowed recipients are
not silently removed. Malformed lists and unsupported group syntax block the
message without logging the raw address list. Prior cancellation by another
module is preserved. An allowed message keeps its original headers.
A suppressed message has its
`send` flag set to false; watchdog messages redact the mailbox as `*@domain`.

```sh
drush postmark-webhooks:status user@example.com
# Alias: pm-wh:status
```

## Event storage and retries

The `postmark_events` table stores receipt time, provider occurrence time, event
type, MessageID, normalized recipient, bounce type, source labels and a
versioned identity key. New intake stores an empty description and a NULL
payload: provider free text and raw webhook JSON are not retained. Update 10006
clears those legacy columns in restartable batches. Treat remaining recipient
and source fields as personal data and restrict database access and backups.

Retries with the same event identity return **200** without inserting another
row, including concurrent retries. See the identity contract below.
Malformed JSON, non-object payloads, missing event type or recipient, conflicting
recipient fields, invalid identifier types and oversized extracted strings return
**400** without storing a row. Body reads are limited to 1 MiB; larger bodies
return **413**. Incoming description and name strings are limited to 512 Unicode
characters during validation and are then discarded. Bounce events also require
a nonempty `Type` without surrounding whitespace.
This is the classification used for suppression; rejecting incomplete bounces
before persistence leaves their provider identity available for a corrected retry.
Unknown, well-formed bounce types remain log-only for forward compatibility.
Other record types do not require a bounce type. Unknown metadata is ignored.
Authentication is checked before parsing.
Previously accepted incomplete bounces are not repaired automatically: their
retained identity still counts as a retry, and their missing classification
cannot be reconstructed from local history.

Configuration imports enforce the same numeric limits as the settings form:
soft-bounce windows 0–365 days, complaint windows and retention 0–3650 days.

## Recipient privacy and retained evidence

The Reports menu has separate export and history-erasure forms. Grant
`export postmark recipient data` and `erase postmark recipient history` only to
operators authorized for those actions; neither permission grants the other.
Exports stream normalized event history and minimal current suppression as a JSON
attachment, in database pages of 250 rows. The export request is audited. Its
event boundary excludes later intake; current suppression can change while an
export is streamed. Protect downloaded files as recipient data.

History erasure requires confirmation and processes at most 250 rows per batch.
Each completed deletion batch commits with its audit record. An interrupted
operation can be reviewed and retried. Events received after the confirmation
snapshot remain for a later review.

Erasure deletes event history. It does not restore consent and does not
reactivate delivery. It deliberately retains the normalized mailbox, source,
reason, evidence digest and occurrence/time basis in `postmark_suppression`
that are needed to prevent unwanted mail. Operator audit records are also
retained: action, target, HMAC subject, uid and time, with no raw mailbox or
free-text notes. Those references are pseudonymous, not anonymous, and survive
event-history cleanup. When
[audit_chain](https://www.drupal.org/project/audit_chain) is installed, the
same operator actions are also appended to channel `postmark_webhooks`
(hashed subject, uid and optional target only). A chain write failure is
logged and does not undo the local row. Webhook intake is not written to the
chain. `composer suggest` lists the optional package.

Operators must account separately for backups, provider records, exports and
site-specific retention policy; this control does not claim irreversible erasure
of external copies.

New intake stores no provider description or raw body. Update 10006 removes those
legacy fields in restartable batches without changing normalized history or
suppression state. The export excludes those fields even before that update runs.

## Event identity and retries

New events use a unique SHA-256 identity key. Identity includes the record type,
normalized recipient, and supplied server and message stream. A provider `ID`
identifies the event when present. Otherwise the fallback uses `MessageID`, bounce
`Type`, and the applicable provider timestamp (`BouncedAt`, `DeliveredAt`,
`ReceivedAt`, or `ChangedAt`). Distinct kinds, recipients, sources, provider IDs,
and fallback timestamps remain separate. A retry with the same identity receives
HTTP 200 without adding an event. Unrelated database failures remain failures so
the provider can retry. No raw webhook payload is retained.

If the provider supplies neither an event ID nor a timestamp, otherwise identical
fallback fields cannot distinguish a new event from a retry. Source fields in
this key distinguish records; they are not authenticated source-policy controls.
Retry deduplication lasts while the event row is retained.

Alpha1 upgrades preserve all legacy rows, including duplicates, with a NULL
identity key because alpha1 did not retain the identifiers needed to reconstruct
reliable identities. A replay of a legacy event can therefore add one new keyed
row. Events previously discarded by message-only deduplication cannot be recovered
from the local database.

## Suppression service and occurrence time

The 1.x compatibility contract for `decide()`, decision JSON, Drush output and
configuration is in [docs/public-api.md](docs/public-api.md). Inject
`postmark_webhooks.suppression_policy` (or the interface alias
`Drupal\postmark_webhooks\Suppression\SuppressionPolicyInterface`) and call
`decide($recipient)` before transport. The immutable result exposes `suppressed`,
`reason`, `expires`, `evidence`, `occurred`, and `timeBasis`; it is JSON serializable
and contains no recipient or secret. NULL expiry on a suppressed result means
permanent. Disabled mode returns an unsuppressed `disabled` result. Presentation
belongs to the caller. Core mail and the legacy helper use this same policy.

```php
$decision = $policy->decide('recipient@example.com');
if ($decision->suppressed) {
  // Stop before passing the message to a mail transport.
}
```

Occurrence and receipt times are stored separately. Bounce and complaint events
use `BouncedAt`, delivery uses `DeliveredAt`, and subscription changes use
`ChangedAt`. Other events can supply `ReceivedAt`. Missing timestamps use receipt
time; migrated alpha rows use legacy receipt time. RFC 3339 timestamps with up to
nine fractional digits are accepted. Invalid dates and timestamps more than five
minutes ahead are rejected; smaller future skew is clamped to the same receipt time stored in `created`
and explicitly reported with the `clamped` time basis.
Older events cannot replace newer state. Equal times use the identity digest as
a deterministic tie breaker. Policy results identify the time basis used.

Durable-state migration processes retained history in batches of 250 and
normalizes legacy recipients. It cannot reconstruct events already discarded or
purged by alpha1. Event insertion and suppression updates commit together. Source
fields support the explicit policy mappings described below; the default remains
site-wide.

## Source policies

The default is site-wide suppression, including legacy and unknown sources.
To scope a known stream, import an explicit mapping in
`postmark_webhooks.settings`:

```yaml
source_policies:
  - server_id: '23'
    message_stream: broadcast
    scope: source
```

`scope: global` explicitly retains site-wide behavior. Unmapped sources remain
global. Invalid or duplicate mappings are rejected on import; invalid active
mappings block mail when suppression is enabled. Existing installations without
this key retain the default behavior and need no data migration.

Trusted sending code can pass `new SourceContext('23', 'outbound')` as the second
argument to `SuppressionPolicyInterface::decide()`. For Drupal core mail, put that
object in `$params['postmark_webhooks_source']`. The context must match the actual
transport's server and stream; do not derive it from user-submitted headers or
recipient data. Without context, all source evidence applies conservatively.
Transactional and broadcast streams only diverge when explicitly mapped and the
caller supplies a reliable context. A malformed context blocks the whole message.

Source labels in a payload do not authenticate the source. To restrict this
endpoint's active and previous credentials to known sources, configure settings:

```php
$settings['postmark_webhooks.allowed_sources'] = [
  ['server_id' => '23', 'message_stream' => 'broadcast'],
];
```

With an allowlist, missing or unlisted source pairs return 403 without storage.
An empty list permits none; a malformed list returns 503. Omitting the setting
preserves the existing shared-endpoint behavior. Credential validation still
happens first. Keep this allowlist in trusted deployment settings, not webhook
metadata. Named `source_profiles` bind independent credentials to server and
stream pairs; the shared `allowed_sources` list applies to the shared secret.

## Subscription changes and recovery

Enable the Subscription Change webhook in Postmark when using these transitions.
The provider contract is documented at
https://postmarkapp.com/developer/webhooks/subscription-change-webhook.
The receiver requires a source, ChangedAt, supported Origin, boolean
SuppressSending, and a supported reason for suppressions. A null MessageID is
accepted for these events. Reactivations have no suppression reason. Invalid or
ambiguous transitions return 400 before claiming retry identity.

HardBounce adds durable hard-bounce evidence. SpamComplaint adds complaint
evidence under the configured complaint window. ManualSuppression adds permanent
consent protection, including recipient opt-out and administrator suppression.
Because the payload does not identify the reason being removed, reactivation
only releases older HardBounce/BadEmailAddress evidence from the same known
server and stream. It never clears complaint, unsubscribe or manual suppression.
Equal occurrence seconds conservatively retain the block; a release must be
strictly newer. A later hard bounce blocks again. Source mappings still determine
where the remaining evidence applies.

The minimal release marker survives history retention so a delayed older event
cannot undo recovery. Release markers never clear legacy evidence whose source
is unknown. Retained event history stores only the transition boolean, reason and
origin in addition to existing extracted fields, never raw JSON. Subscription
identity version 2 includes transition state so equal-time changes remain distinct.
Other event identities are unchanged.

Existing SubscriptionChange rows gain nullable transition fields during upgrade;
prior versions discarded the details needed to reconstruct their state. They
remain history-only. A valid replay uses the corrected identity contract;
reconciliation is required for unavailable provider history.

## Suppression inspector and recovery

The Reports menu includes an exact-address suppression inspector. Grant
`view postmark suppression` to trusted operators who need the effective decision,
expiry, and up to 50 durable records and 50 recent events. The view omits raw
payloads, descriptions and provider message identifiers. Addresses are submitted
in a form, not placed in lookup URLs.

Grant `recover postmark hard bounces` separately to operators allowed to confirm
that a mailbox problem is repaired. Recovery releases only HardBounce and
BadEmailAddress evidence for a known recipient/server/stream pair. Other sources,
complaints, manual suppressions and unsubscribe records remain protected. Unknown
sources, changed evidence and already released records are refused. No provider
setting is changed and no mail is sent.

The release and audit record commit together. The audit records actor, time,
action, target evidence key and a keyed recipient reference; it stores no raw
mailbox or free-text notes. These references are pseudonymous, not anonymous.
Audit records are retained independently of event-history cleanup.

## Message delivery timeline

The Reports menu also includes a MessageID timeline at
`/admin/reports/postmark-timeline`. The same `view postmark suppression`
permission is required. Submit an exact MessageID in the form, optionally
narrowed by event type, source and UTC date range. Identifiers are not placed
in lookup URLs or logs. Results are paginated in groups of 25, ordered by
provider occurrence then receipt time, and keep message identity distinct from
event identity.

The view uses retained local events only. It is not a complete provider
archive. Empty results may mean the identifier is wrong, history was purged, or
the message predates installation. Delivery rows are provider evidence, not
proof of inbox placement, and do not override suppression. Raw payloads and
legacy descriptions are omitted.

Operator forms and reports are verified in Claro for labels, associated
instructions, field-level errors, status regions and confirmation Cancel
controls. Live screen-reader certification remains outstanding; see
[docs/accessibility-verification.md](docs/accessibility-verification.md).

## Policy preview and diagnostics

The settings page links to a read-only policy preview. Select the real mail path
and optionally provide a trusted sending server/stream pair. It reports whether
this module would block the message, the policy reason and expiry. It sends no
mail and changes no consent or suppression evidence. Disabled suppression never
appears as an enforced block; an unsupported mail path is identified explicitly.
An allowed result does not guarantee provider acceptance or delivery.

Drush 13 discovers the commands automatically. Use `--format=json` for structured
output, for example:

```sh
drush postmark-webhooks:status recipient@example.com --format=json
drush postmark-webhooks:status recipient@example.com --mail-path=mailer_plus --server-id=123 --message-stream=outbound --format=json
drush postmark-webhooks:diagnostics --format=json
```

Diagnostics expose credential readiness, known adapter coverage, and aggregate
accepted, duplicate and authenticated-rejection counts with last-seen timestamps.
Configurable health checks, status-report output and optional hook-based alerts
are in [docs/health.md](docs/health.md). `drush postmark-webhooks:health`
prints the machine-readable report. This module does not send those alerts as
mail. Opt-in post-commit integration events are in
[docs/integration-events.md](docs/integration-events.md).
`drush postmark-webhooks:outbox` lists inspectable delivery rows without
recipients. A failed row's `last_error` is a fixed-format summary (exception
class, HTTP status, reason code) and never the subscriber's exception message. `drush postmark-webhooks:outbox-dispatch` delivers one bounded
page, the same tick cron uses. Quiet sites stay unknown unless you set an expected activity window.
The counters begin at installation of update 10004; they do not reconstruct past
traffic. Successful event storage and its accepted counter commit together.
Counters survive history retention and contain no mailbox, message or secret
labels. Rejection counters are best-effort during database outages, so malformed
requests still receive their deterministic client error. Rejections cover
authenticated payload/source errors, not authentication failures, upstream proxy
errors or database outages; use infrastructure logs for those. The settings page
and preview require the existing administration permission.

## Optional Mailer Plus adapter

The receiver does not require a sender dependency. When using `drupal/symfony_mailer`
(Mailer Plus), install that package separately and enable `postmark_webhooks_mailer`.
The adapter uses the supported initialization/post-render callback API shared by
Mailer Plus 1.6 and 2.x. It checks the To/Cc/Bcc addresses that become the final
transport envelope, including headers added while rendering, and cancels the whole
message when any recipient is suppressed. Allowed messages keep their headers.
Disabled suppression remains disabled in this path too.

A native caller can set the trusted `postmark_webhooks_source` email parameter to
a `SourceContext`; missing context conservatively applies all source evidence.
Do not use untrusted message headers to assert a source. The final callback runs
after normal mail processors. Custom code that changes recipients after this
callback must enforce the shared policy itself.

The compatibility path may also invoke the core hook. An earlier cancellation
prevents further sending; the adapter emits no duplicate suppression log. Allowed
messages are checked again after rendering because processors can add recipients.
Within that final check, duplicate To/Cc/Bcc addresses are evaluated once.

CI tests Mailer Plus 1.6.2 and 2.0.2 on Drupal 11.4, Mailer Plus 2.0.2
on Drupal 11.5, and the core receiver without either optional dependency on each
supported branch. Integration tests use
real native and compatibility processing with a capture-only transport. They
assert blocked messages never execute transport and allowed headers are retained.
The optional test runner permits only the exact known upstream deprecation
messages listed in `modules/postmark_webhooks_mailer/tests/upstream-deprecations.json`.
New messages and functional failures fail the run; upstream notices remain visible
on PHPUnit 11. This does not disable deprecation checking for the receiver suite.

## Optional read-only provider reconciliation

Enable `postmark_webhooks_reconcile` only if operators need to recover missed
suppression evidence. The core receiver does not require an API token. Configure
server tokens outside exported configuration, for example in settings.php:

```php
$settings['postmark_webhooks.reconciliation_tokens'] = [
  '123' => getenv('POSTMARK_SERVER_TOKEN'),
];
```

The reader uses only Postmark's documented `GET /server` and suppression-dump
endpoints. It verifies the token's server ID, honors the intake source allowlist,
requires TLS validation and disables redirects. It never creates, deletes or
reactivates anything at Postmark. Only current provider suppression evidence is
imported locally; this is not a replay of historical delivery events.

Postmark documents inclusive date filters but no offset pagination for the dump.
Preview one date at a time, inspect the aggregate evidence differences, then apply
the returned review identifier:

```sh
drush postmark-webhooks:reconcile-preview 123 outbound 2026-09-01
drush postmark-webhooks:reconcile-apply REVIEW_ID
drush postmark-webhooks:reconcile-status REVIEW_ID
```

Each apply call processes at most 250 local records. Repeat it until status is
`complete`. The checkpoint and suppression updates commit together; interrupted
pages can be retried. Every apply fetches the provider dump again and requires its
canonical digest to match the reviewed data. Changed data requires a fresh
preview. Preview stores only source/date/digest/progress metadata, not recipient
dumps or tokens, and makes no suppression changes. Reviews expire after 24 hours;
cron removes expired metadata in batches of 250. CLI access is privileged host
access and should be limited to authorized operators.

Scheduled drift previews are opt-in and documented in
[docs/reconciliation.md](docs/reconciliation.md). They compare provider dumps
with local evidence on a configurable cadence, store count-only reports, and
never apply imports or change provider lists. Enable them on the settings form
or in `postmark_webhooks_reconcile.settings` after listing sources and keeping
tokens in `settings.php`:

```sh
drush postmark-webhooks:reconcile-scan --format=json
drush postmark-webhooks:reconcile-drift --format=json
```

Responses are bounded to 4 MiB and 10000 records per date. An oversized day is
refused without partial import; it requires a separately reviewed migration
approach. Rate-limit and provider errors preserve the checkpoint and omit remote
body content. Imported records use the same ordered state service as live intake,
so stale hard bounces cannot override newer releases and absent provider rows do
not clear local consent, complaint or suppression evidence.

API references: [suppression dump](https://postmarkapp.com/developer/api/suppressions-api)
and [server identity](https://postmarkapp.com/developer/api/server-api).

## Optional MCP tools

`postmark_webhooks_mcp` exposes read-only
[Tool API](https://www.drupal.org/project/tool) plugins so an operator or a
governed agent can ask about this module over MCP. It depends on Tool API and
[MCP Sentinel](https://www.drupal.org/project/mcp_sentinel) 2.22 or later,
including 3.x, and requires Drupal 11.4 or later; it does not declare Drupal 12 because Tool API is
`^10.5 || ^11`. The base module does not depend on either.

| Tool | Returns |
| --- | --- |
| `postmark_webhooks_health` | The health report: secret and rotation state, intake silence, retention backlog, source checks |
| `postmark_webhooks_diagnostics` | Whether suppression is enabled, mail-path coverage, source profile status, intake totals |
| `postmark_webhooks_delivery_preview` | For one address and mail path: whether this module would block the message, and the reason code |
| `postmark_webhooks_message_timeline` | Retained events for one exact MessageID, 25 per page |
| `postmark_webhooks_outbox_status` | Recent integration outbox rows, with an error flag in place of the error text |
| `postmark_webhooks_drift_reports` | Recent drift reports. Hidden unless `postmark_webhooks_reconcile` is installed |

Every tool is read-only and bounded.

- Grant `use postmark webhooks mcp tools` to the role your MCP credential
  uses. It is a restricted permission. The timeline tool also requires
  `view postmark suppression`.
- MCP Sentinel's gates apply first: permission, source readiness, scope, IP
  policy and rate limit. A tool is listed only for an account that can run it.
- MCP Sentinel 3 also refuses a call without a verified caller. The access token
  must name an issuer, subject, client and tenant.
- No tool returns a mailbox or a secret. The delivery preview takes an address
  as input, never returns it, and writes an operator audit row
  (`mcp_delivery_preview`) under the same keyed hash the other operator actions
  use. The timeline replaces each recipient with a label such as `recipient_1`
  that means something only inside that response.
- A refusal from this module is one fixed message. Tool API and MCP Sentinel
  have their own messages for invalid input, denied access and rate limits.
  None of them relays an input value, and exception text is not logged.
- Results are capped at 128 KiB, or at the profile's response-size cap when
  that is lower.
- To publish the tools over MCP, enable them in the MCP tool bridge
  configuration of your site. Installing this submodule does not publish
  anything by itself.

Not available as tools, by design: hard-bounce recovery, recipient export and
erasure, reconciliation apply, outbox dispatch and replay, retention drain, and
anything that touches webhook credentials. Those stay human-confirmed.

## Known limitations

- Native Mailer Plus sending requires the optional `postmark_webhooks_mailer`
  adapter described above. Direct Symfony transports outside Drupal Mailer Plus
  remain outside this integration; callers must use the shared policy themselves.
- This is an event receiver, not an inbound email parser or mail sender. The
  optional reconciliation module imports reviewed suppression evidence; it does
  not automatically synchronize or alter a provider suppression list.
- History erasure and event retention do not restore consent or delete durable
  suppression. Deleting history is not a reactivation.
- Named `source_profiles` are optional. The shared secret and `allowed_sources`
  remain the default.

## Development

Use GitHub pull requests in `Wilkes-Liberty/postmark_webhooks` for development,
CI, review, and merges. Mirror merged commits and authorized release tags
additively to Drupalcode. Drupal.org remains the canonical issue tracker; keep
issue numbers in branches, commits, and PR titles. Drupalcode issue forks can
provide public patch references, but are not a separate merge workflow.

From a Drupal checkout with this module installed and development dependencies:

```sh
vendor/bin/phpcs --standard=Drupal,DrupalPractice --extensions=php,module,install web/modules/contrib/postmark_webhooks
SIMPLETEST_BASE_URL=http://127.0.0.1:8888 SIMPLETEST_DB=pgsql://user:password@localhost/database vendor/bin/phpunit -c web/core web/modules/contrib/postmark_webhooks/tests
```

For HTTP tests, start a disposable site server from the Drupal web root with
`PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8888 -t . .ht.router.php`. CI runs
this server and the full suite on Drupal 11.4 and 11.5 with PostgreSQL 16.
MySQL 8.4, MariaDB 10.11 and SQLite run the same suite on Drupal 11.4/PHP 8.3
and Drupal 11.5/PHP 8.5.
See [docs/integration-verification.md](docs/integration-verification.md),
[docs/accessibility-verification.md](docs/accessibility-verification.md),
[docs/database-verification.md](docs/database-verification.md),
[docs/published-package-verification.md](docs/published-package-verification.md),
[docs/installation-upgrade.md](docs/installation-upgrade.md),
[docs/public-api.md](docs/public-api.md),
[docs/health.md](docs/health.md),
[docs/reconciliation.md](docs/reconciliation.md) and
[docs/integration-events.md](docs/integration-events.md).

HTTP coverage includes settings permissions, secret exclusion, Basic Auth and
retry handling through the real route. Routing-context tests cover root,
subdirectory and trusted proxy URL generation. A separate installed-site HTTP
fixture verifies actual subdirectory Basic Auth, idempotent intake, authenticated
settings and prefixed preview links. Drush commands are discovered on an installed
site, and the optional mailer/reconciliation integrations have their own CI steps.
Kernel coverage includes authentication, missing secret, malformed JSON,
event identity, concurrent retries, legacy upgrades, unrelated database failures,
NULL payload, retention and case-insensitive suppression.

## Support and license

Report issues in the [Drupal.org issue queue](https://www.drupal.org/project/issues/postmark_webhooks).
Source: [git.drupalcode.org](https://git.drupalcode.org/project/postmark_webhooks).

Maintainer: [Jeremy Michael Cerda](https://www.drupal.org/u/jmcerda). Sponsor: [Wilkes & Liberty, LLC](https://wilkesliberty.com).
Licensed under GPL-2.0-or-later; see [LICENSE.txt](LICENSE.txt).
