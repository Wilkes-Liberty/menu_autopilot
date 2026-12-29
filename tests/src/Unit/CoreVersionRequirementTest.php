<?php

declare(strict_types=1);

namespace Drupal\Tests\menu_autopilot\Unit;

use Composer\Semver\Semver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The declared Drupal range must keep the supported floors and include 12.
 *
 * The floor is 11.4: Drupal 10.6 and 11.3 reached end of life upstream on
 * 2026-12-11, and CI runs 11.4 as the floor leg. The range must not quietly
 * reopen 10.x or 11.3, and the optional MCP submodule must not claim 12 until
 * its dependencies do. The tools submodule also requires Tool API 1.0.0-rc1:
 * NormalizeUrisTool uses ListInputDefinition after rc1 dropped
 * InputDefinition::$multiple. MCP Sentinel is 2.x only
 * (`>=2.22.0, <3.0.0`): composer suggest and CI pin ^2.22 because 3.x
 * denies the governed-tool tests.
 *
 * @group menu_autopilot
 */
final class CoreVersionRequirementTest extends TestCase {

  /**
   * Composer and the main info file must declare the same range.
   */
  public function testMainModuleDeclaresTheSupportedRange(): void {
    $expected = '^11.4 || ^12';
    $this->assertSame($expected, $this->infoRequirement('menu_autopilot.info.yml'));
    $this->assertSame($expected, $this->composerCoreConstraint());
  }

  /**
   * Tool API declares ^10.5 || ^11, so the tools submodule cannot claim 12.
   */
  public function testMcpSubmoduleDoesNotClaimDrupal12(): void {
    $this->assertSame(
      '^11.4',
      $this->infoRequirement('modules/menu_autopilot_mcp/menu_autopilot_mcp.info.yml'),
    );
  }

  /**
   * MCP tools need Tool API 1.0.0-rc1; beta8 cannot load ListInputDefinition.
   */
  public function testMcpSubmoduleRequiresToolApiRc1(): void {
    $expected = '>=1.0.0-rc1';
    $dependencies = $this->infoDependencies(
      'modules/menu_autopilot_mcp/menu_autopilot_mcp.info.yml',
    );
    $this->assertContains('tool:tool (' . $expected . ')', $dependencies);

    // Composer suggest is documentation, not a solver constraint, but it
    // must not still advertise the beta8 floor the tools already outgrew.
    $suggest = $this->composerSuggest('drupal/tool');
    $this->assertStringContainsString('^1.0.0-rc1', $suggest);
    $this->assertStringNotContainsString('beta8', $suggest);

    // beta12 is the last 1.0.0 beta; it still has InputDefinition::$multiple.
    $this->assertFalse(Semver::satisfies('1.0.0-beta8', $expected));
    $this->assertFalse(Semver::satisfies('1.0.0-beta12', $expected));
    $this->assertTrue(Semver::satisfies('1.0.0-rc1', $expected));
    $this->assertTrue(Semver::satisfies('1.0.0', $expected));
  }

  /**
   * MCP tools need Sentinel 2.22+ on the 2.x line; 3.x is not claimed.
   */
  public function testMcpSubmoduleRequiresSentinel2x(): void {
    $expected = '>=2.22.0, <3.0.0';
    $dependencies = $this->infoDependencies(
      'modules/menu_autopilot_mcp/menu_autopilot_mcp.info.yml',
    );
    $this->assertContains('mcp_sentinel:mcp_sentinel (' . $expected . ')', $dependencies);

    // Composer suggest is documentation, not a solver constraint, but it
    // must not advertise 3.x while CI still pins ^2.22.
    $suggest = $this->composerSuggest('drupal/mcp_sentinel');
    $this->assertStringContainsString('^2.22', $suggest);
    $this->assertStringNotContainsString('^3', $suggest);

    // 2.22 remains the floor (the 2.22-2.31 guard copy still applies).
    // 3.8.2 is the 3.x release CI names as denying these governed-tool tests.
    $this->assertFalse(Semver::satisfies('2.21.99', $expected));
    $this->assertTrue(Semver::satisfies('2.22.0', $expected));
    $this->assertTrue(Semver::satisfies('2.31.0', $expected));
    $this->assertTrue(Semver::satisfies('2.32.0', $expected));
    $this->assertFalse(Semver::satisfies('3.0.0', $expected));
    $this->assertFalse(Semver::satisfies('3.8.2', $expected));
  }

  /**
   * Supported floors and Drupal 12 satisfy the constraint; prior minors do not.
   */
  public function testConstraintKeepsFloorsAndIncludesDrupal12(): void {
    $constraint = $this->composerCoreConstraint();
    $this->assertFalse(Semver::satisfies('10.6.99', $constraint));
    $this->assertFalse(Semver::satisfies('11.3.99', $constraint));
    $this->assertTrue(Semver::satisfies('11.4.0', $constraint));
    $this->assertTrue(Semver::satisfies('12.0.0', $constraint));
    $this->assertFalse(Semver::satisfies('13.0.0', $constraint));
  }

  /**
   * Reads core_version_requirement from an info.yml under the module root.
   */
  private function infoRequirement(string $relative): string {
    $info = $this->infoFile($relative);
    $this->assertArrayHasKey('core_version_requirement', $info);
    $this->assertIsString($info['core_version_requirement']);
    return $info['core_version_requirement'];
  }

  /**
   * Reads dependencies from an info.yml under the module root.
   */
  private function infoDependencies(string $relative): array {
    $info = $this->infoFile($relative);
    $raw = $info['dependencies'] ?? NULL;
    $this->assertIsArray($raw);
    $dependencies = [];
    foreach ($raw as $dependency) {
      $this->assertIsString($dependency);
      $dependencies[] = $dependency;
    }
    return $dependencies;
  }

  /**
   * Parses an info.yml under the module root.
   */
  private function infoFile(string $relative): array {
    $path = $this->moduleRoot() . '/' . $relative;
    $this->assertFileExists($path);
    $info = Yaml::parseFile($path);
    $this->assertIsArray($info);
    return $info;
  }

  /**
   * Reads the drupal/core Composer constraint.
   */
  private function composerCoreConstraint(): string {
    $composer = $this->composerJson();
    $this->assertIsString($composer['require']['drupal/core'] ?? NULL);
    return $composer['require']['drupal/core'];
  }

  /**
   * Reads a composer.json suggest description.
   */
  private function composerSuggest(string $package): string {
    $composer = $this->composerJson();
    $this->assertIsString($composer['suggest'][$package] ?? NULL);
    return $composer['suggest'][$package];
  }

  /**
   * Parses the module composer.json.
   */
  private function composerJson(): array {
    $path = $this->composerJsonPath();
    $this->assertFileExists($path);
    $composer = json_decode((string) file_get_contents($path), TRUE);
    $this->assertIsArray($composer);
    return $composer;
  }

  /**
   * The module composer.json, read from the project mount on drupal.org.
   *
   * On drupal.org GitLab CI the checkout is also the Composer project
   * root. expand_composer_json.php overwrites its composer.json and drops
   * require.drupal/core, and gitlab_templates moves the module's own file
   * onto web/modules/custom/menu_autopilot. Reading the checkout file there
   * yields a null constraint.
   */
  private function composerJsonPath(): string {
    $root = $this->moduleRoot();
    foreach (glob($root . '/web/modules/*/menu_autopilot') ?: [] as $mount) {
      if (is_file($mount . '/menu_autopilot.info.yml') && is_readable($mount . '/composer.json')) {
        return $mount . '/composer.json';
      }
    }
    return $root . '/composer.json';
  }

  /**
   * The module root, three directories above tests/src/Unit.
   */
  private function moduleRoot(): string {
    return dirname(__DIR__, 3);
  }

}
