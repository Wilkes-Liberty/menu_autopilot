---
section: Changed
---
The node-form alter no longer orders itself before menu_ui. After-build already sees the finished form, including menu_ui's widget, so submit matching does not depend on alter order. Behavior is unchanged.
