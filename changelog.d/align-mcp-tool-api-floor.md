---
section: Changed
---
The optional MCP submodule requires Tool API 1.0.0-rc1 or later. The tools already use `ListInputDefinition` because rc1 dropped `InputDefinition` `$multiple`. A site still on 1.0.0-beta8 cannot load them.
