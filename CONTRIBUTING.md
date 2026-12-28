# Contributing to Menu Autopilot

Thanks for helping improve Menu Autopilot. Contributions of all kinds are welcome —
bug reports, patches, docs, and test coverage.

## Where development happens

- **Code and pull requests:**
  [github.com/Wilkes-Liberty/menu_autopilot](https://github.com/Wilkes-Liberty/menu_autopilot)
- **Mirror:** [git.drupalcode.org/project/menu_autopilot](https://git.drupalcode.org/project/menu_autopilot)
- **Releases:** [drupal.org/project/menu_autopilot](https://www.drupal.org/project/menu_autopilot)
  (installable with Composer)

Module bugs and feature requests use the [Drupal.org issue queue](https://www.drupal.org/project/issues/menu_autopilot).
GitHub carries code, pull requests, and GitHub-specific workflow issues.
Keep the Drupal.org issue as the canonical record for module behavior; do not
duplicate it as a second GitHub issue.

## Branches

- `1.x` is the active development and release branch.
- Branch your work off `1.x` with a short, descriptive name:
  `feature/<slug>`, `fix/<slug>`, or `chore/<slug>` (lowercase, hyphenated).
- Open your pull request against `1.x`.

## Making a change

1. Fork and branch off `1.x`.
2. Make your change, following Drupal coding standards (see below).
3. Add or update tests for any behavior change.
4. Add a unique `changelog.d/<issue>-<slug>.md` fragment for anything users
   would notice. The `CHANGELOG updated` CI check is opt-in: apply the
   `changelog` label to PRs whose changes belong in the release notes and it
   enforces the entry (Dependabot PRs are exempt).
5. Open a pull request with a clear description of the problem and the fix.

## Coding standards & checks

This module targets Drupal 11.4+/12 and PHP 8.3+ (the Drupal 11 minimum). Please run the same checks CI runs:

```bash
# Drupal coding standards (from the module root; phpcs.xml.dist is
# Drupal+DrupalPractice plus this module's extensions and excludes)
phpcs --standard=phpcs.xml.dist -p

# Static analysis (phpstan.neon.dist includes the MCP tools; phpstan.neon
# is the Drupal.org file that skips them because those jobs lack the classes)
phpstan analyse -c phpstan.neon.dist

# Tests (from a Drupal codebase that contains the module)
phpunit -c web/core web/modules/contrib/menu_autopilot
```

## Accessibility

Accessibility is a first-class goal of this project. See `docs/accessibility.md` for
the recommended frontend pattern (disclosure navigation, not a menubar). The module
ships menu data, not frontend markup. Please call out accessibility implications in
your pull request.

## License

By contributing, you agree that your contributions are licensed under the
[GPL-2.0-or-later](https://www.gnu.org/licenses/old-licenses/gpl-2.0.html) license that
covers the project.

## Changelog fragments

Follow [the changelog workflow](.github/CHANGELOG.md) for independent PR notes
and lossless release compilation. Existing opt-in entry policy is unchanged.

## Verification across hosts

I use [Drupal.org CI](https://git.drupalcode.org/project/menu_autopilot/-/pipelines)
for the shared Drupal checks. GitHub adds optional MCP coverage, test counts and static analysis with Tool API and Drush installed.

Compare the full commit IDs before using a result from another host.
Record any pending or failed checks in the review. After an approved
merge, mirror the reviewed branch without force and verify that revision
on Drupal.org before packaging. Review skipped and allowed failures separately.
