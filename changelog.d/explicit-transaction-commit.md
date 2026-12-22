---
section: Fixed
---
Database transactions commit explicitly with `commitOrRelease()`. Drupal 11.5 deprecates committing by letting a transaction go out of scope, and that deprecation failed the module's no-warning intake test on 11.5.
