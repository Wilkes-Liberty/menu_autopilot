---
section: Fixed
---
The MCP tools keep applying the policy profile's response-size cap on MCP Sentinel 2.22.0 to 2.31.x. A cleanup after 1.5.6 read a tool-base property that only exists from 2.32.0, so on older 2.x releases only the module's 128 KiB ceiling applied. No release shipped that change. The tools now fall back to Sentinel's own guard service, and refuse a result if no guard is available.
