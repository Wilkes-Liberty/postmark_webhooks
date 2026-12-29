---
section: Changed
---
The optional MCP submodule supports MCP Sentinel 2.22 or later and 3.x
(`>=2.22.0, <4.0.0`), and CI tests both. The tools now
require Sentinel's exfiltration-guard service, so a missing guard stops the
tool instead of skipping the profile's response-size cap.
