---
section: Fixed
---
The settings form uses `managedMenus()` for its checkboxes. A missing `managed_menus` key still shows `main` (the install default) instead of empty boxes that would write `[]` on save. An explicit empty list still means no menus.
