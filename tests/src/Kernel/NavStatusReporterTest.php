<?php

declare(strict_types=1);

namespace Drupal\Tests\menu_autopilot\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_autopilot\Form\MenuAutopilotSettingsForm;
use Drupal\menu_autopilot\NavStatusReporter;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\menu_link_content\MenuLinkContentInterface;

/**
 * Covers the read-only status reporter.
 *
 * @group menu_autopilot
 * @coversDefaultClass \Drupal\menu_autopilot\NavStatusReporter
 */
#[\PHPUnit\Framework\Attributes\Group('menu_autopilot')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
final class NavStatusReporterTest extends KernelTestBase {

  use MenuAutopilotKernelFixtureTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'node',
    'taxonomy',
    'link',
    'menu_link_content',
    'path_alias',
    'menu_autopilot',
  ];

  /**
   * An explicit empty managed_menus list means no menus, not main.
   *
   * Only a missing value uses the install default. Saving [] (unchecking
   * every menu) must not fall back to main. The settings form uses the
   * same helper so a missing key does not render empty and then write [].
   *
   * @covers ::managedMenus
   */
  public function testEmptyManagedMenusMeansNoMenus(): void {
    /** @var \Drupal\menu_autopilot\NavStatusReporter $reporter */
    $reporter = $this->container->get('menu_autopilot.status_reporter');
    $form_builder = $this->container->get('form_builder');

    // Install config is ['main']. Drop the key so this is the missing
    // path, not a successful read of the default file.
    $this->config('menu_autopilot.settings')->clear('managed_menus')->save();
    $this->assertSame(['main'], $reporter->managedMenus(), 'A missing value uses the install default.');
    $form = $form_builder->getForm(MenuAutopilotSettingsForm::class);
    $this->assertSame(['main'], $form['managed_menus']['#default_value']);

    $this->config('menu_autopilot.settings')->set('managed_menus', [])->save();
    $this->assertSame([], $reporter->managedMenus());
    $form = $form_builder->getForm(MenuAutopilotSettingsForm::class);
    $this->assertSame([], $form['managed_menus']['#default_value']);
  }

  /**
   * The status report counts each kind of child and is bounded.
   *
   * @covers ::parentStatus
   */
  public function testParentStatusCountsChildrenAndIsBounded(): void {
    $parent = $this->createDynamicParent([
      'existing_children' => 'add',
      'title_pattern' => '[node:title] pattern-marker',
    ]);
    $this->createDynamicParent();
    $owned = $this->createSolution('Atlas', TRUE);
    $disabled = $this->createSolution('Beacon', TRUE);
    $unpublished = $this->createSolution('Draft', FALSE);
    foreach ($this->childrenOf($parent) as $link) {
      if (str_starts_with($link->getTitle(), 'Beacon')) {
        $link->set('enabled', FALSE)->save();
      }
    }
    // Add-only leaves a hand-made node link unmanaged, so it stays adoptable.
    MenuLinkContent::create([
      'title' => 'Hand made',
      'menu_name' => 'main',
      'parent' => 'menu_link_content:' . $parent->uuid(),
      'link' => ['uri' => 'entity:node/' . $unpublished->id()],
    ])->save();
    MenuLinkContent::create([
      'title' => 'Curated',
      'menu_name' => 'main',
      'parent' => 'menu_link_content:' . $parent->uuid(),
      'link' => ['uri' => 'route:<nolink>'],
    ])->save();

    /** @var \Drupal\menu_autopilot\NavStatusReporter $reporter */
    $reporter = $this->container->get('menu_autopilot.status_reporter');
    $report = $reporter->parentStatus();

    $this->assertSame(['main'], $report['managed_menus']);
    $this->assertSame(2, $report['parents_total']);
    $this->assertFalse($report['parents_truncated']);
    $row = array_column($report['parents'], NULL, 'uuid')[$parent->uuid()];
    $this->assertSame('Platforms', $row['title']);
    $this->assertSame('term', $row['source_type']);
    $this->assertSame('add', $row['existing_children']);
    $this->assertSame(
      [
        'owned' => 2,
        'adoptable' => 1,
        'extra' => 1,
        'disabled' => 1,
        'disabled_by_save' => 0,
        'stale_translations' => 0,
      ],
      $row['counts'],
    );
    $this->assertSame(
      [['title' => 'Beacon pattern-marker', 'node' => (int) $disabled->id(), 'disabled_by_save' => FALSE]],
      $row['disabled_children'],
    );
    $this->assertFalse($row['disabled_children_truncated']);
    $this->assertNotSame((int) $owned->id(), $row['disabled_children'][0]['node']);

    // The label pattern is never part of the report.
    $json = json_encode($report);
    $this->assertStringNotContainsString('title_pattern', $json);
    $this->assertStringNotContainsString('[node:', $json);

    $bounded = $reporter->parentStatus(1, 0);
    $this->assertSame(2, $bounded['parents_total']);
    $this->assertTrue($bounded['parents_truncated']);
    $this->assertCount(1, $bounded['parents']);
    $this->assertSame([], $bounded['parents'][0]['disabled_children']);
  }

  /**
   * The reporter reads menus, sources, order and disabled children.
   *
   * @covers ::managedMenus
   * @covers ::getSource
   * @covers ::existingChildrenPolicy
   * @covers ::sortKey
   * @covers ::sortOptions
   * @covers ::isManaged
   * @covers ::getData
   * @covers ::preservesEditorOrder
   * @covers ::disabledManagedChildren
   */
  public function testReporterReadsMenusSourcesOrderAndDisabledChildren(): void {
    $parent = $this->createDynamicParent(['existing_children' => 'add']);
    $this->createSolution('Atlas', TRUE);
    $children = $this->childrenOf($parent);
    $child = reset($children);
    $this->assertInstanceOf(MenuLinkContentInterface::class, $child);

    /** @var \Drupal\menu_autopilot\NavStatusReporter $reporter */
    $reporter = $this->container->get('menu_autopilot.status_reporter');

    $this->assertSame(['main'], $reporter->managedMenus());

    $source = $reporter->getSource($parent);
    $this->assertSame('term', $source['type']);
    $this->assertSame('add', $source['existing_children']);
    $this->assertSame('add', $reporter->existingChildrenPolicy($source));
    $this->assertSame('adopt', $reporter->existingChildrenPolicy(['existing_children' => 'unknown']));
    $this->assertSame('title_asc', $reporter->sortKey($source));
    $this->assertSame(
      'title_asc',
      $reporter->sortKey(['sort' => 'unknown']),
    );
    foreach (NavStatusReporter::SORT_KEYS as $key) {
      $this->assertSame($key, $reporter->sortKey(['sort' => $key]));
      $this->assertNotSame(
        '',
        trim(strip_tags((string) $reporter->sortOptions()[$key])),
      );
    }

    $this->assertFalse($reporter->isManaged($parent));
    $this->assertTrue($reporter->isManaged($child));
    $data = $reporter->getData($child);
    $this->assertTrue($data['managed']);
    $this->assertGreaterThan(0, (int) ($data['node'] ?? 0));

    $this->assertFalse($reporter->preservesEditorOrder($source));
    $this->assertTrue($reporter->preservesEditorOrder(['type' => 'bundle', 'sort' => 'preserve']));
    $this->assertTrue($reporter->preservesEditorOrder(['type' => 'term', 'sort' => 'preserve']));
    $this->assertFalse($reporter->preservesEditorOrder(['type' => 'manual', 'sort' => 'preserve']));
    $this->assertFalse($reporter->preservesEditorOrder(['type' => 'bundle', 'sort' => 'title_asc']));
    $this->assertFalse($reporter->preservesEditorOrder([]));

    $child->set('enabled', FALSE)->save();
    $rows = $reporter->disabledManagedChildren();
    $this->assertCount(1, $rows);
    $this->assertSame((int) $parent->id(), $rows[0]['parent_id']);
    $this->assertSame((int) $child->id(), $rows[0]['link_id']);
    $this->assertSame((int) ($data['node'] ?? 0), $rows[0]['node']);
    $this->assertFalse($rows[0]['disabled_by_save']);
    $this->assertSame($rows, $reporter->disabledManagedChildren($parent));
    $other = MenuLinkContent::create([
      'title' => 'Other',
      'menu_name' => 'main',
      'link' => ['uri' => 'route:<nolink>'],
    ]);
    $other->save();
    $this->assertSame([], $reporter->disabledManagedChildren($other));
  }

}
