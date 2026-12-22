---
section: Fixed
---
The MCP tools apply the policy profile's response-size cap again on MCP Sentinel 2.22.0 to 2.31.x. Since the last release they read a tool-base property that only exists from 2.32.0, so on older 2.x releases only the module's 128 KiB ceiling applied. They now fall back to Sentinel's own guard service, and refuse a result if no guard is available.
