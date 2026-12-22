---
section: Fixed
---
The Postmark Webhooks health findings are back on the status report. They
lived in a procedural `hook_requirements()` marked
`#[LegacyRequirementsHook]`, which Drupal 11.3 and later never call. They now
come from a `hook_runtime_requirements()` implementation, and the Drupal 10
severity fallback is gone.
