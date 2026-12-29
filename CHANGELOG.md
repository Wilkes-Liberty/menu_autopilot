# Changelog

All notable changes to Menu Autopilot are documented here. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres
to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.6.3] - 2026-12-29

### Changed
- Removed duplicate checks from GitHub Actions. Drupal.org runs the shared Drupal checks.
- Node-form after-build matches only `MenuUiHooks::formNodeFormSubmit`. The pre-11.4 procedural submit id is gone with the 11.4 floor. Behavior is unchanged on supported cores.
- The optional MCP submodule supports MCP Sentinel 2.22 or later and 3.x (`>=2.22.0, <4.0.0`), and CI tests both. The tools are unchanged.
- The node-form alter no longer orders itself before menu_ui. After-build already sees the finished form, including menu_ui's widget, so submit matching does not depend on alter order. Behavior is unchanged.

### Fixed
- CI installs `drupal/core` in place of `drupal/core-recommended`, which pins
  `masterminds/html5` to a version Composer blocks over security advisories.
  Advisory blocking stays on. The module is unchanged.
- Declare kernel test process isolation explicitly and make Drush available to static analysis.
- The README install command uses `^1.6`, the current release line (#3650046).

## [1.6.2] - 2026-12-22

### Changed
- Runtime hooks live in `MenuAutopilotHooks` with `#[Hook]`. Form API callbacks use `ClassName:method`. Install, uninstall, and update hooks stay procedural.
- Release packages no longer include the cspell word list. Tests in every
  submodule stay excluded through one recursive rule.

## [1.6.1] - 2026-12-22

### Changed
- Requires PHP 8.3 or later, matching the Drupal 11.4 requirement.

## [1.6.0] - 2026-12-21

### Changed
- The optional MCP submodule requires Tool API 1.0.0-rc1 or later. The tools already use `ListInputDefinition` because rc1 dropped `InputDefinition` `$multiple`. A site still on 1.0.0-beta8 cannot load them.
- Requires Drupal 11.4 or later. Drupal 10.6 and 11.3 reached end of life upstream on 2026-12-11; earlier releases of this module remain available for sites still on them.

### Fixed
- The MCP tools apply the policy profile's response-size cap again on MCP Sentinel 2.22.0 to 2.31.x. Since the last release they read a tool-base property that only exists from 2.32.0, so on older 2.x releases only the module's 128 KiB ceiling applied. They now fall back to Sentinel's own guard service, and refuse a result if no guard is available.

## [1.5.6] - 2026-12-18

### Docs
- Drop leftover reporter peel comments. Sync behavior is unchanged.

### Tests
- The Drupal 11.3 CI leg turns Composer advisory blocking off so 11.3.23, the last release of that minor, can install. Supported minors still block advisories. The MCP Sentinel pin stays ^2.22 on that leg.

## [1.5.5] - 2026-12-17

### Changed
- The normalize-URIs MCP input is a Tool API list definition because Tool API 1.0.0-rc1 dropped InputDefinition `$multiple`. CI comments treat GitLab previous-minor as 11.4 and name rc1 as the Drupal 12 matrix blocker. The 10.6 and 11.3 floors stay claimed.

### Fixed
- The settings form uses `managedMenus()` for its checkboxes. A missing `managed_menus` key still shows `main` (the install default) instead of empty boxes that would write `[]` on save. An explicit empty list still means no menus.

## [1.5.4] - 2026-12-10

### Changed
- Source membership lives on `NavSourceResolver::matches()`. The sync manager asks whether a node belongs; it no longer copies the type, term, bundle, and manual rules. Unpublished nodes still match. Limit still applies only to `resolve()`.

### Docs
- CI comments describe Drupal 12.0.0 as GA. The GitHub matrix names Tool API, not MCP Sentinel, as the Drupal 12 blocker.

## [1.5.3] - 2026-12-07

### Changed
- Child sort keys share one allow-list on `NavStatusReporter`. An unknown site default or parent-link sort is stored and honored as Title (A→Z). The settings screen reads those labels from the reporter instead of constructing the parent-link form.

### Docs
- Composer `support.issues` and the README source section now point at the Drupal.org issue queue for module bugs. Pull requests stay on GitHub.

## [1.5.2] - 2026-11-06

### Changed
- Existing-children policy lives on `NavStatusReporter`. Parent-link option and title helpers live only on `MenuLinkAutopilotForm`. The leftover `.module` wrappers from the 1.5.1 peel are gone. Form API hook, builder, and validate names are unchanged.
- `NavStatusReporter::getData()` reads the `menu_autopilot` map field itself. The leftover `_menu_autopilot_link_data()` wrapper is gone. Empty-field and non-array maps still return `[]`.

### Tests
- `CoreVersionRequirementTest` reads the module `composer.json` from the drupal.org project mount when the checkout is also the Composer project root. The 1.5.0 and 1.5.1 drupal.org pipelines read the expanded project file, which has no `require.drupal/core`, and failed with a null constraint.

## [1.5.1] - 2026-10-29

### Changed
- Form-alter, install-backfill, and operator-copy kernel tests live in
  `MenuAutopilotFormAndInstallTest`. `NavSyncManagerTest` is the sync
  engine again. Behavior is unchanged.
- Kernel tests that share the solution-type / Platform-term fixture
  (`NavSyncManagerTest`, `NavStatusReporterTest`,
  `MenuAutopilotFormAndInstallTest`) use
  `MenuAutopilotKernelFixtureTrait`. Behavior is unchanged.
- Use independent changelog fragments for pull requests and the shared validator for lossless release preparation.
- Parent-link form alter, validate, builders, and option helpers live in `MenuLinkAutopilotForm`. `menu_autopilot.module` keeps the hook and Form API wrappers. Behavior is unchanged.

## [1.5.0] - 2026-10-23

### Changed
- Declared Drupal 12 compatibility (`^10.6 || ^11.3 || ^12`) on the base
  module. The 10.6 and 11.3 floors are unchanged. The optional
  `menu_autopilot_mcp` submodule stays on `^10.6 || ^11.3` because Tool
  API declares `^10.5 || ^11`.
  ([#3617292](https://www.drupal.org/project/menu_autopilot/issues/3617292))
- Link-info MCP reads (`getData()`, `isManaged()`, `getSource()`,
  `isUnavailableTermSource()`) go through `NavStatusReporter` only.
  The reporter inlines `menu_link_content` storage so the always-true
  `instanceof` guards can go. Tool responses and sync behavior are
  unchanged.

## [1.4.11] - 2026-10-19

### Changed
- Read helpers (`managedMenus()`, `getSource()`, `existingChildrenPolicy()`,
  `preservesEditorOrder()`, `disabledManagedChildren()`) live only on
  `NavStatusReporter`. Callers read that service. The sync manager no
  longer wraps them. Sync behavior is unchanged.

## [1.4.10] - 2026-10-15

### Changed
- **1.4.9 changed the NavSyncManager constructor** and moved
  `parentStatus()` to `NavStatusReporter`. Sites that only ran
  `drush updb` after 1.4.9 can TypeError: the container still
  constructs the manager without the reporter. This release also
  drops `@config.factory` from the manager (those reads live on
  the reporter). Run `drush updb`, or rebuild caches, after
  updating the code. An empty post-update
  (`menu_autopilot_post_update_status_reporter`) rebuilds the
  container.

## [1.4.9] - 2026-10-14

### Fixed
- **New child links are created in the node's language.** Setting the
  langcode after `create()` left translation context on the English
  default. Translatability is probed first, and the link is created once
  with that language.

### Changed
- `NavSyncManager::normalizeNodeUris()` reports each rewrite as `from`
  and `to`. Drush still prints `old → new`. Sync behavior is otherwise
  unchanged.

## [1.4.8] - 2026-10-07

### Fixed
- **Automatic child labels now follow each node translation.** When content
  translation is enabled for menu links, sync writes the child title in every
  language the node has, and removes a link translation when the node no
  longer has that language. A link keeps the language it already has. Status
  lists the translated labels and marks one stale until the next sync removes
  it.
  ([#3628728](https://www.drupal.org/project/menu_autopilot/issues/3628728))

## [1.4.7] - 2026-10-03

### Changed
- Drupal.org phpstan (and phpstan previous major) no longer scan the
  optional `menu_autopilot_mcp` tools. Those jobs do not install Tool API
  or MCP Sentinel, and requiring them would break composer (previous
  major) on PHP 8.1. GitHub phpstan still analyzes the tools.

## [1.4.6] - 2026-10-02

### Changed
- Drupal.org GitLab CI: the project cspell dictionary and the previous-major
  PHP pin keep the pipeline green.
- Stale composer-audit and test-count copy is removed from the docs.
  Behavior is unchanged.

## [1.4.5] - 2026-09-30

### Changed
- NavSyncManager shares its source, child-policy, and editor-order helpers
  with the link-info tool. `flushPendingManagedDeletes()` is private.
  Sync behavior is unchanged.

## [1.4.4] - 2026-09-29

### Removed
- Always-green `composer-audit` GitHub Actions workflow (and its Dependabot
  ignore). Auditing stays in Composer locally; the workflow never failed.

## [1.4.3] - 2026-09-28

### Fixed
- **Help page no longer says the Menu Autopilot section is managed-menu-only.**
  The section is offered on any link that is not an automatic child.

## [1.4.2] - 2026-09-24

### Fixed
- **Managed-menus operator copy now matches the sync contract.** The settings
  description no longer says the Menu Autopilot section appears only on
  managed menus. The unmanaged-menu parent-form warning no longer says
  children will not sync: parent save syncs that link; node changes and the
  rebuild command do not, until the menu is managed.

## [1.4.1] - 2026-09-19

### Fixed
- **An empty managed-menus list now means no menus.** Saving `[]` (unchecking
  every menu on the settings form) no longer falls back to `main`. Only a
  missing value uses the install default. Reconcile creates and touches no
  children when the list is empty.

## [1.4.0] - 2026-09-19

### Fixed
- **API clients can no longer write the two internal fields.** `menu_autopilot`
  and `menu_autopilot_dynamic` are marked internal, which keeps them out of
  API responses but does not stop a write. JSON:API and core REST both
  accepted a `PATCH` naming `menu_autopilot` from any account that may update
  the link, stored the map and returned 200 without showing it. A stored map
  could mark a link as an automatic child, or as a dynamic parent whose next
  sync deletes its other children, without the checks the form applies. The
  module now implements `hook_entity_field_access()` and forbids `view` and
  `edit` on both fields for every account. JSON:API and REST answer 403.
  Forbidding `view` also stops a JSON:API collection filter on
  `menu_autopilot_dynamic`, which listed the dynamic parents. The module's
  own writes (the menu link form, the sync, the Drush commands and
  the MCP normalize tool) set the fields in code and are not affected.
  ([#3624463](https://www.drupal.org/project/menu_autopilot/issues/3624463))
- **An automatic child that another module disables during the sync's own
  save is now reported, flagged and enabled later.** `enabled` is the
  published key of `menu_link_content`, so a module that governs publishing
  can force a link to disabled in presave when the acting account may not
  publish. The sync asked for an enabled link, got a disabled one and said
  nothing, and later syncs left it disabled. The sync now reloads the link
  after each of its saves. If the link was meant to be enabled and is not, it
  logs a warning that names the parent, the node and the acting account, and
  records `disabled_by_save` in the link's `menu_autopilot` map. The next sync
  run by an account whose save keeps the link enabled enables it and removes
  the flag. Each account tries once per request. This covers a new child, an
  adopted link, and an enabled child that a rename or re-weight saved
  disabled.
  ([#3624442](https://www.drupal.org/project/menu_autopilot/issues/3624442))
- **A sync never enables a link an editor disabled.** Only links carrying the
  flag are touched. The flag is dropped when an editor saves the link form
  with *Enabled* unchecked, and on the first save after someone else enabled
  the link.

### Added
- **Optional `menu_autopilot_mcp` submodule** with three Tool API plugins
  governed by MCP Sentinel. The module's two base fields are internal, so an
  API client could not tell an automatic child from a curated link before
  editing it. The base module gains no dependency.
  ([#3624448](https://www.drupal.org/project/menu_autopilot/issues/3624448))
  - `menu_autopilot_status` (read): the dynamic parents in the managed menus
    with counts of owned, adoptable, extra and disabled children, and the
    disabled automatic children by title and node id. At most 50 parents and
    25 listed children per parent.
  - `menu_autopilot_link_info` (read): for one menu link UUID, whether it is
    a dynamic parent, an automatic child (and of which node) or neither, and
    what a client edit will do.
  - `menu_autopilot_normalize_uris` (write): runs the existing URI
    normalisation for named managed menus. It reads each change back from
    storage and reports whether it reached the live link, and says when a
    refused save stopped it part way. It needs its own permission on top of
    the read permission.
  - No tool returns a label pattern or a node field value.
- `NavSyncManager::parentStatus()`, a bounded read-only report of the dynamic
  parents and their children. It is the one new public method the tools
  need.
- `drush menu-autopilot:rebuild` lists automatic children that are still
  disabled after the rebuild, with the reason. The parent link's *Menu
  Autopilot* section lists them too, and the child's own form says when a
  save, not an editor, disabled it.
- `NavSyncManager::disabledManagedChildren()` returns the same rows for other
  code.

### Changed
- No schema change: the flag is a key in the existing map field. An empty
  post-update rebuilds the container because the sync manager takes two new
  service arguments (`current_user` and a `menu_autopilot` logger channel).
  Run `drush updb`, or rebuild caches, after updating the code.
- Children that an earlier release left disabled carry no flag, so they are
  treated as editor-disabled and stay disabled. The rebuild command and the
  parent form now list them. Enable them by hand.

## [1.3.2] — 2026-09-18

### Changed
- Package and README copy no longer claim a shipped menubar or cache-tag
  fan-out to a frontend. Those are not module behaviour.

### Fixed
- **Leftover term sources no longer wipe managed children when Taxonomy
  is absent.** Reconcile and parent sync skip `type=term` parents instead
  of treating an empty resolve as “delete every owned child.” The stored
  descriptor is left unchanged until the parent form is saved.

## [1.3.1] — 2026-09-16

### Fixed
- **Taxonomy is now actually optional.** The parent-link form no longer
  builds a taxonomy-term autocomplete or offers the term source unless
  Taxonomy is enabled, matching the info.yml contract. Bundle and
  manual sources keep working on sites without Taxonomy.

## [1.3.0] — 2026-09-15

### Changed
- **Parent sync loads each parent’s children once** and partitions them
  in memory (owned / adoptable / extras) instead of re-querying on every
  policy branch.
- **Dynamic parents are found by a queryable boolean marker**
  (`menu_autopilot_dynamic`) instead of hydrating every link in a managed
  menu and PHP-filtering the serialized map. The map field remains the
  source descriptor.
- Maintainer author homepage now points at the drupal.org profile.

### Fixed
- **Turning a parent back to “Nothing (curated by hand)” no longer
  leaves sticky managed children.** The owned flag is cleared so editors
  can reclaim “Provide a menu link”. The links themselves stay.
- **Deleting a dynamic parent deletes its generated children.**
  Hand-created siblings are left as core would leave them.

## [1.2.3] — 2026-08-19

### Fixed
- **Saving an automatic child no longer prints `#parents` warnings or
  fails a pending-revision menu constraint.** The owned-child notice is
  injected in `#after_build` after processing, so it had no `#parents`
  and `FormErrorHandler` warned whenever any field failed validation.
  Hidden menu_ui input also dropped weight and parent, which looked
  like a menu-settings change on a draft. The notice is now a processed
  element and the live link's title, weight, and parent are restored
  onto the form state. (#37)

## [1.2.2] — 2026-08-18

### Fixed
- **Child menu label tokens no longer HTML-escape stored titles.** Token
  replacements used the markup API, so an ampersand in a node title or
  subtitle was saved as `&amp;` on the menu link. Admin and GraphQL
  `MenuItem.title` then showed the escaped string, and editing the link
  did not stick because the next sync rewrote it. (#34)

## [1.2.1] — 2026-08-18

### Fixed
- **Saving a title, subtitle, or any other field on an automatic child no
  longer fails as a menu-link removal.** Hiding menu_ui's widget in
  `#after_build` left `menu[enabled] = 0` because the checkbox was not
  submitted. A pending revision (content moderation draft) then hit core's
  “You can only remove the menu link in the published version of this
  content” constraint, plus `#parents` warnings on the inaccessible
  element. The existing link is restored on the form state and menu_ui is
  not allowed to write the managed child. (#31)

## [1.2.0] — 2026-08-18

### Added
- **Keep current order** (`preserve`) on term and bundle sources. Automatic
  children are still added, removed, and retitled from the source, but existing
  weights are left alone so editors can drag the overview into a custom order.
  Newly matching children append after the current maximum weight. A→Z and
  date sorts still rewrite weights on every sync.

### Changed
- **Child menu label** is the new name for the token pattern field (was
  “Child link title”), with an example that includes a subtitle field:
  `[node:title] [node:field_subtitle]`.
- The parent-link settings section is titled **Menu Autopilot: children of
  [this item]** so it is obvious which module owns the controls.
- The menu overview for a managed menu now points editors at the parent’s
  Menu Autopilot section (*Sort children by* and *Child menu label*).
- Editing an automatic child explains that its label and order are owned
  by the parent, so a one-off rename on the child does not last.
- The node edit form no longer treats an automatic child as that node’s
  own “Provide a menu link” item. Label and order stay on the parent.

### Fixed
- **Archiving or unpublishing a node from its edit form no longer fatals
  in menu_ui.** Autopilot deleted the managed child in `hook_entity_update`
  before menu_ui’s submit handler ran, so `getActive()` returned NULL and
  `menuUiNodeSave()` called `isTranslatable()` on it. Node-form sync is
  deferred until after that submit. The node-form work runs in `#after_build`
  so it sees menu_ui’s widget and appends its flush after menu_ui’s handler.
  (#29)
- **Keep current order is ignored for a hand-picked list.** Manual sources
  follow the node list even if a leftover or site-default `preserve` value
  is stored on the parent.

## [1.1.0] — 2026-08-14

### Added
- **Existing children policies** on the menu-link form, shown when a
  source is chosen. The operator picks what happens to hand-created
  children already under the parent (or elsewhere in the menu):

  - **Reuse matching links** (default): adopt hand-created links that
    already point at a source node; leave curated extras alone.
  - **Reuse matching links, remove extras:** same adoption, but delete
    unmanaged children that are not in the source.
  - **Add missing children only:** generate links only for source nodes
    that have no child yet; do not change existing hand-created links.
  - **Replace all children:** delete unmanaged children, then build the
    managed set from scratch.

  Choosing a policy shows a short description of what it will do.
- **Move matching links from elsewhere in this menu.** An optional
  checkbox reparents unmanaged matches that are not already under
  another automatic parent.
- **CI: No AI attribution gate.** Pull requests fail when commits, the
  PR title, or the PR body credit AI with authorship (shared Wilkes & Liberty
  drop-in). Covers server-side paths that local hooks cannot see.

### Changed
- **CI: the attribution check is now the shared workflow.**
  `.github/workflows/attribution.yml` becomes a thin caller pinned to
  `Wilkes-Liberty/shared-ci@v1`, and the vendored `.github/scripts/` copies are
  removed. One implementation for every repository makes copy drift structurally
  impossible instead of merely detectable. The trust property is unchanged:
  the scripts that judge a pull request are fetched from the shared repository
  at the exact commit the pin resolved to, so a pull request still cannot
  supply the code that decides whether it passes.

### Fixed
- **Enabling automatic children no longer duplicates existing child links.**
  Matching is by node URI (`entity:node/N`, `internal:/node/N`, editorial
  routes) and by path alias, so an `internal:/platforms/helios` child is
  treated as the same destination as `entity:node/N`. A later reconcile
  also removes unmanaged twins of a node the module already manages.
  Previously the reconcile only saw links it already owned, so it created
  a second copy of every matching node.
- **CI: the attribution gate no longer fails on clean commits.** The stripper
  compared each commit message against a copy that had gained a trailing newline,
  so every commit looked modified and the run ended with `strip count > 0 but tip
  unchanged`.


## [1.0.2] — 2026-07-30

### Changed
- **`composer.json` now declares `"php": ">=8.1"`.** It previously specified no PHP
  constraint at all, so the effective floor came only from whatever core happened to
  require — the supported surface was implied rather than stated, and a reader had
  to trace Drupal's own requirements to find it.

  8.1 is the real floor, checked rather than assumed: PHPCompatibility reports the
  codebase clean from 8.1 upward, Drupal 10.6 requires `>=8.1.0`, and this module
  takes no runtime dependency beyond core. It is also already verified — the
  drupal.org previous-major lane runs this suite on PHP 8.1.34 and passes.

  This does not change which sites can install today: `^10.6 || ^11.3` already implies
  the same floor. What it changes is that the claim is stated where Composer and a
  human both read it, and it stops moving silently if core's floor moves or this
  module adopts newer syntax.

### Added
- **A GitHub Actions test workflow.** GitHub ran no tests for this module at all — only
  changelog, composer-audit and dependabot-automerge — so the drupalcode pipeline was the
  only venue that could see a regression, and a PR here could go green, merge and ship
  while the suite was broken.

  `tests.yml` runs PHPUnit across the declared support range (`~10.6.0` on PHP 8.3 with
  PHPUnit 9.6, `~11.3.0` on PHP 8.3, `^11` on PHP 8.4), plus phpcs and phpstan against the
  module's own `phpcs.xml.dist` and `phpstan.neon.dist`, so the two venues check the same
  rulesets rather than two similar ones.

  Three things it deliberately does, each because the alternative has misled us before. It
  asserts the *resolved* core version matches the leg's name, because `^11.3` resolves to
  11.4 and a floor leg built that way silently retests the ceiling. It asserts a minimum
  test count rather than trusting the exit status, because an exit code says the tests that
  ran passed and cannot say which ran. And it discovers test directories rather than listing
  them, so a future submodule is covered without anyone remembering this file.

## [1.0.1] — 2026-07-23

### Fixed
- The settings form no longer declares its injected services as `readonly`. On PHP < 8.4 —
  within the supported range, since Drupal 10.6 runs on PHP 8.1+ — a `readonly` property on a
  form object is fatal when Drupal rebuilds the form from its cache
  (`DependencySerializationTrait::__wakeup()` cannot reinitialize it).

### Changed
- Added complete type declarations across the module (hook return and parameter types, entity
  type narrowing in `NavSyncManager`) so it passes PHPStan level 6 with no errors.

## [1.0.0] — 2026-07-23

First stable release.

### Changed
- Narrowed `core_version_requirement` to the oldest supported Drupal branches
  (`^10.6 || ^11.3`). The previous `^10.3 || ^11` claimed support for minor versions that
  are end-of-life upstream and were never exercised by CI. The floor now tracks the oldest
  branch still receiving upstream support.

### CI
- Added test legs for the supported floor: the suite runs against the previous major
  (10.6) and previous minor (11.3), so the version claim is verified rather than asserted.

### Documentation
- Install command uses the stable `^1.0` constraint now that 1.0.0 is released.

## [1.0.0-rc1] — 2026-07-21

### Added
- Initial release: hybrid navigation for Drupal — curated top-level menu links whose
  children are generated from published content and kept in sync automatically.
- **Sources, per parent link:** a taxonomy term (nodes whose reference field points at
  it), a content type, or a hand-picked ordered list of nodes.
- **Automatic sync** on content publish, update, unpublish, re-type, and delete:
  managed child links are created, re-titled, re-ordered, and pruned via a
  diff-before-write reconcile that is idempotent and re-entrancy-guarded.
- **Canonical URLs:** generated links always store an `entity:node/<id>` URI, so they
  resolve to the node's real path alias — never `/node/N` or an editorial route. This
  is the module's core invariant and is the reason it is headless-safe.
- **Token labels:** an optional per-source `title_pattern` (e.g. `[node:field_nav_title]`)
  lets editors give nav a shorter or decorated label without touching the page title.
  URIs are never tokenized.
- **Editor UI:** an "Automatic children" section on the menu-link form for choosing the
  source, sort, limit, and title pattern. The term reference field is chosen from a
  select of discovered taxonomy-reference fields (no machine-name typing); server-side
  validation reports missing required values as inline, accessible errors; and the
  section links to the settings page and warns when the link's menu is not managed.
- **Settings form** at Structure → Menu Autopilot (permission: *Administer Menu
  Autopilot*) to choose which menus are managed and set the default sort and limit.
  Saving reconciles immediately so newly managed menus take effect at once.
- **Drush:** `drush menu-autopilot:rebuild` (alias `ma:rebuild`) reconciles all dynamic
  parents on demand — safe to run repeatedly.
- **URI normalizer:** `NavSyncManager::normalizeNodeUris()` and
  `drush menu-autopilot:normalize-uris` (alias `ma:fix-uris`) rewrite hand-made menu
  links that target an editorial node route (e.g. `/node/12/latest`, `internal:/node/12`)
  to a canonical `entity:node/<id>` URI, so they resolve to the node's real alias instead
  of 404-ing a decoupled front end. A one-time cleanup when adopting the module; idempotent.
- Multilingual-ready storage (a single internal `menu_autopilot` map base field on
  `menu_link_content`; per-language titles use the standard translatable title field).
- Kernel test coverage for publish→child, unpublish→removal, idempotent reconcile, and
  token titles.

### Changed
- **Development branch is now `1.x`, not `1.0.x`.** A `1.x` branch ships every 1.y release
  from one line; `1.0.x` is patch-only for the 1.0 series. Track dev with
  `composer require 'drupal/menu_autopilot:1.x-dev'`. This standardizes the branch model
  across the W&L drupal.org modules.

### Fixed
- **Base field now installs when the module is enabled via configuration import.**
  `hook_install()` previously bailed out when `$is_syncing` was TRUE, so enabling the
  module through `drush config:import` or `site install --existing-config` skipped
  installing the `menu_autopilot` map field storage — leaving the field defined but with
  no database column, which errored at runtime. The base field is code-defined (not
  exported config), so its storage must be installed on every enable path; the guard is
  removed. The install remains idempotent.
