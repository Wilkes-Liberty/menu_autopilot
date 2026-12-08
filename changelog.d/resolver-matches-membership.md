---
section: Changed
---
Source membership lives on `NavSourceResolver::matches()`. The sync manager asks whether a node belongs; it no longer copies the type, term, bundle, and manual rules. Unpublished nodes still match. Limit still applies only to `resolve()`.
