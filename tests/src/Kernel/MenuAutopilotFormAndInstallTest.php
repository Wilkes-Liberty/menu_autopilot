<?php

declare(strict_types=1);

namespace Drupal\Tests\menu_autopilot\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\KernelTests\KernelTestBase;
use Drupal\menu_autopilot\Form\MenuAutopilotSettingsForm;
use Drupal\menu_autopilot\Form\MenuLinkAutopilotForm;
use Drupal\menu_autopilot\Hook\MenuAutopilotHooks;
use Drupal\menu_autopilot\NavStatusReporter;
use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\Entity\Node;

/**
 * Covers node-form alter, install backfill, and operator-copy helpers.
 *
 * These cases call MenuAutopilotHooks form alter and after-build, the
 * 10201 marker backfill, MenuLinkAutopilotForm for operator-copy lists,
 * and NavStatusReporter for existing-children policy and sort keys.
 * They are not the sync engine.
 *
 * @group menu_autopilot
 */
#[\PHPUnit\Framework\Attributes\Group('menu_autopilot')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
final class MenuAutopilotFormAndInstallTest extends KernelTestBase {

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
   * Every Existing children policy has an operator-facing explanation.
   */
  public function testExistingChildrenHelpCoversEveryPolicy(): void {
    $form = MenuLinkAutopilotForm::create($this->container);
    $help = $form->existingChildrenHelp();
    $this->assertSame(
      ['adopt', 'adopt_prune', 'add', 'replace'],
      array_keys($help),
    );
    foreach ($help as $text) {
      $this->assertNotSame('', trim(strip_tags((string) $text)));
    }
    $named = MenuLinkContent::create([
      'title' => 'Platforms',
      'menu_name' => 'main',
      'link' => ['uri' => 'route:<nolink>'],
    ]);
    $this->assertSame(
      'Menu Autopilot: children of Platforms',
      (string) $form->parentSettingsTitle($named),
    );
    $untitled = MenuLinkContent::create([
      'title' => '',
      'menu_name' => 'main',
      'link' => ['uri' => 'route:<nolink>'],
    ]);
    $this->assertSame(
      'Menu Autopilot: children of this item',
      (string) $form->parentSettingsTitle($untitled),
    );

    // An unknown stored site default is shown as title_asc.
    $this->config('menu_autopilot.settings')
      ->set('default_sort', 'not_a_sort')
      ->save();
    $form_builder = $this->container->get('form_builder');
    $settings_form = $form_builder->getForm(MenuAutopilotSettingsForm::class);
    $this->assertSame(
      NavStatusReporter::SORT_KEYS,
      array_keys($settings_form['defaults']['default_sort']['#options']),
    );
    $this->assertSame(
      'title_asc',
      $settings_form['defaults']['default_sort']['#default_value'],
    );
  }

  /**
   * Settings checkboxes follow managedMenus() for a missing key and [].
   *
   * A missing key is main. An explicit empty list is no menus. The
   * checkboxes must not treat missing as [] or a save would stop
   * managing main.
   */
  public function testSettingsFormManagedMenusFollowsReporterDefault(): void {
    /** @var \Drupal\menu_autopilot\NavStatusReporter $reporter */
    $reporter = $this->container->get('menu_autopilot.status_reporter');
    $form_builder = $this->container->get('form_builder');

    // Install config is ['main']. Drop the key so this is the missing
    // path, not a successful read of the default file.
    $this->config('menu_autopilot.settings')->clear('managed_menus')->save();
    $form = $form_builder->getForm(MenuAutopilotSettingsForm::class);
    $this->assertSame(['main'], $reporter->managedMenus());
    $this->assertSame(['main'], $form['managed_menus']['#default_value']);

    $this->config('menu_autopilot.settings')->set('managed_menus', [])->save();
    $form = $form_builder->getForm(MenuAutopilotSettingsForm::class);
    $this->assertSame([], $reporter->managedMenus());
    $this->assertSame([], $form['managed_menus']['#default_value']);
  }

  /**
   * Parent-link save maps an unknown sort through the same allow-list.
   */
  public function testBuildLinkUnknownSortBecomesTitleAsc(): void {
    $form = MenuLinkAutopilotForm::create($this->container);
    $link = MenuLinkContent::create([
      'title' => 'Platforms',
      'menu_name' => 'main',
      'link' => ['uri' => 'route:<nolink>'],
    ]);
    $form_state = new FormState();
    $form_state->setValue('menu_autopilot', [
      'source_type' => 'bundle',
      'bundle' => 'solution',
      'sort' => 'not_a_sort',
      'limit' => 0,
      'existing_children' => 'adopt',
    ]);
    $form->buildLink($link, $form_state);

    /** @var \Drupal\menu_autopilot\NavStatusReporter $reporter */
    $reporter = $this->container->get('menu_autopilot.status_reporter');
    $this->assertSame('title_asc', $reporter->getSource($link)['sort'] ?? NULL);
  }

  /**
   * The resolver treats an unknown sort the same as title_asc.
   */
  public function testUnknownSortResolvesLikeTitleAsc(): void {
    $this->createSolution('Zebra', TRUE);
    $this->createSolution('Atlas', TRUE);
    $source = [
      'type' => 'term',
      'reference_field' => 'field_solution_type',
      'term' => (int) $this->platform->id(),
      'sort' => 'title_asc',
      'limit' => 0,
    ];
    /** @var \Drupal\menu_autopilot\NavSourceResolver $resolver */
    $resolver = $this->container->get('menu_autopilot.source_resolver');
    $this->assertSame(
      $resolver->resolve($source),
      $resolver->resolve(['sort' => 'not_a_sort'] + $source),
    );
    $ids = $resolver->resolve($source);
    $this->assertCount(2, $ids);
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $titles = [];
    foreach ($ids as $id) {
      $node = $storage->load($id);
      $this->assertInstanceOf(Node::class, $node);
      $titles[] = (string) $node->label();
    }
    $this->assertSame(['Atlas', 'Zebra'], $titles);
  }

  /**
   * Node-form alter only defers sync and registers after-build.
   *
   * After-build already sees menu_ui's widget, so matching that submit does
   * not depend on the form alter running before menu_ui.
   */
  public function testNodeFormAlterDoesNotOrderBeforeMenuUi(): void {
    $method = new \ReflectionMethod(MenuAutopilotHooks::class, 'formNodeFormAlter');
    $attributes = $method->getAttributes(Hook::class);
    $this->assertCount(1, $attributes);
    $arguments = $attributes[0]->getArguments();
    $this->assertSame(
      'form_node_form_alter',
      $arguments['hook'] ?? $arguments[0] ?? NULL,
    );
    $this->assertArrayNotHasKey('order', $arguments);

    $request = $this->container->get('request_stack')->getCurrentRequest();
    $this->assertNotNull($request);
    $form = [];
    $this->hooks()->formNodeFormAlter($form, new FormState(), 'node_article_form');
    $this->assertTrue((bool) $request->attributes->get('_menu_autopilot_defer_node_sync'));
    $this->assertSame(
      [MenuAutopilotHooks::class . ':nodeFormAfterBuild'],
      $form['#after_build'],
    );
  }

  /**
   * Node-form after-build hides a managed child and flushes after menu_ui.
   *
   * After-build runs on the finished form, so this matching does not
   * depend on the form alter running before menu_ui.
   */
  public function testNodeFormAfterBuildHidesManagedMenuAndFlushesLast(): void {
    $parent = $this->createDynamicParent();
    $this->createSolution('Atlas', TRUE);
    $children = $this->childrenOf($parent);
    $child = reset($children);
    $this->assertInstanceOf(MenuLinkContentInterface::class, $child);

    $menu_ui_submit = 'Drupal\menu_ui\Hook\MenuUiHooks:formNodeFormSubmit';
    $form = [
      'actions' => [
        'submit' => [
          '#type' => 'submit',
          '#submit' => [$menu_ui_submit],
        ],
        'preview' => [
          '#type' => 'submit',
          '#submit' => ['::submitForm'],
        ],
      ],
      'menu' => [
        'link' => [
          'entity_id' => ['#value' => $child->id()],
        ],
      ],
    ];
    $form = $this->hooks()->nodeFormAfterBuild($form, new FormState());

    $this->assertFalse($form['menu']['#access']);
    $this->assertSame(
      [MenuAutopilotHooks::class . ':flushQueuedNodeSync'],
      $form['actions']['submit']['#submit'],
    );
    $this->assertNotContains($menu_ui_submit, $form['actions']['submit']['#submit']);
    $this->assertSame(['::submitForm'], $form['actions']['preview']['#submit']);
    $this->assertSame('Menu link', (string) $form['menu_autopilot_owned']['#title']);
    $this->assertStringContainsString('Menu Autopilot', (string) $form['menu_autopilot_owned']['#markup']);
  }

  /**
   * The owned-child notice must be a processed element (#parents).
   *
   * FormErrorHandler calls FormState::getError() on every child. An
   * after-build item without #parents warns whenever any other field fails
   * validation (the editor sees only the PHP warning; the real error is
   * often on the hidden menu widget).
   */
  public function testOwnedNoticeHasParentsSoFormErrorsDoNotWarn(): void {
    $parent = $this->createDynamicParent();
    $this->createSolution('Atlas', TRUE);
    $children = $this->childrenOf($parent);
    $child = reset($children);
    $this->assertInstanceOf(MenuLinkContentInterface::class, $child);

    $form = [
      'actions' => [
        'submit' => [
          '#type' => 'submit',
          '#submit' => ['Drupal\menu_ui\Hook\MenuUiHooks:formNodeFormSubmit'],
        ],
      ],
      'menu' => [
        'link' => [
          'entity_id' => ['#value' => $child->id()],
        ],
      ],
    ];
    $form_state = new FormState();
    $form = $this->hooks()->nodeFormAfterBuild($form, $form_state);

    $this->assertSame(['menu_autopilot_owned'], $form['menu_autopilot_owned']['#parents']);
    $this->assertSame(['menu_autopilot_owned'], $form['menu_autopilot_owned']['#array_parents']);

    // FormErrorHandler calls getError() on every child. The production
    // warning was this call on the unprocessed notice while another field
    // had an error. Do not walk the stub form tree (its menu children are
    // also unprocessed).
    $form_state->setErrorByName('title', 'Required.');
    $warnings = [];
    set_error_handler(static function (int $severity, string $message) use (&$warnings): bool {
      $warnings[] = $message;
      return TRUE;
    });
    $form_state->getError($form['menu_autopilot_owned']);
    restore_error_handler();

    foreach ($warnings as $warning) {
      $this->assertStringNotContainsString('#parents', $warning);
    }
  }

  /**
   * Hiding the widget must not look like removing the menu link.
   *
   * Menu UI processes input before #after_build. An unrendered checkbox is
   * enabled=0, and a pending revision then fails with "You can only remove
   * the menu link in the published version of this content."
   */
  public function testHidingManagedMenuDoesNotLookLikeRemoval(): void {
    $parent = $this->createDynamicParent();
    $node = $this->createSolution('Atlas', TRUE);
    $children = $this->childrenOf($parent);
    $child = reset($children);
    $this->assertInstanceOf(MenuLinkContentInterface::class, $child);

    $menu_ui_submit = 'Drupal\menu_ui\Hook\MenuUiHooks:formNodeFormSubmit';
    $form_state = new FormState();
    $form_state->setValue('menu', [
      'enabled' => 0,
      'entity_id' => $child->id(),
      'title' => '',
      'description' => '',
      'menu_parent' => 'main:',
      'weight' => 0,
    ]);
    $form = [
      'actions' => [
        'submit' => [
          '#type' => 'submit',
          '#submit' => [$menu_ui_submit],
        ],
      ],
      'menu' => [
        'link' => [
          'entity_id' => ['#value' => $child->id()],
        ],
      ],
    ];
    $form = $this->hooks()->nodeFormAfterBuild($form, $form_state);

    $this->assertFalse($form['menu']['#access']);
    $this->assertSame(1, (int) $form_state->getValue(['menu', 'enabled']));
    $this->assertSame((string) $child->id(), (string) $form_state->getValue(['menu', 'entity_id']));
    $this->assertSame($child->getTitle(), $form_state->getValue(['menu', 'title']));
    $this->assertSame((int) $child->getWeight(), (int) $form_state->getValue(['menu', 'weight']));
    $this->assertSame(
      $child->getMenuName() . ':' . $child->getParentId(),
      $form_state->getValue(['menu', 'menu_parent']),
    );
    $this->assertNotContains($menu_ui_submit, $form['actions']['submit']['#submit']);
    $this->assertContains(MenuAutopilotHooks::class . ':flushQueuedNodeSync', $form['actions']['submit']['#submit']);

    $this->enableModules(['menu_ui']);
    $node->setNewRevision();
    $node->isDefaultRevision(FALSE);
    $node->menu = $form_state->getValue('menu');
    $messages = [];
    foreach ($node->validate() as $violation) {
      $messages[] = (string) $violation->getMessage();
    }
    $this->assertNotContains(
      'You can only remove the menu link in the published version of this content.',
      $messages,
    );
    foreach ($messages as $message) {
      $this->assertStringNotContainsString('menu', strtolower($message));
    }
  }

  /**
   * A released child is a normal menu link again on the node form.
   *
   * Turning the source off clears the owned flag and keeps the child.
   * After-build must not hide menu_ui's widget: the editor can reclaim
   * the link. The sync half of this case stays on NavSyncManagerTest.
   */
  public function testNodeFormAfterBuildLeavesReleasedChildVisible(): void {
    $parent = $this->createDynamicParent();
    $this->createSolution('Atlas', TRUE);
    $children = $this->childrenOf($parent);
    $child = reset($children);
    $this->assertInstanceOf(MenuLinkContentInterface::class, $child);
    $reporter = $this->container->get('menu_autopilot.status_reporter');
    $this->assertNotEmpty($reporter->getData($child)['managed']);

    $parent->set('menu_autopilot', NULL);
    $parent->save();

    $child = $this->reloadLink((int) $child->id());
    $this->assertEmpty($reporter->getData($child)['managed'] ?? NULL);

    $form = [
      'actions' => [
        'submit' => [
          '#type' => 'submit',
          '#submit' => ['Drupal\menu_ui\Hook\MenuUiHooks:formNodeFormSubmit'],
        ],
      ],
      'menu' => [
        'link' => [
          'entity_id' => ['#value' => $child->id()],
        ],
      ],
    ];
    $form = $this->hooks()->nodeFormAfterBuild($form, new FormState());
    $this->assertArrayNotHasKey('menu_autopilot_owned', $form);
    $this->assertTrue(($form['menu']['#access'] ?? TRUE) !== FALSE);
  }

  /**
   * The marker backfill does not save parents (which would reconcile).
   */
  public function testUpdate10201DoesNotReconcileParents(): void {
    $parent = $this->createDynamicParent();
    $this->createSolution('Atlas', TRUE);

    $stale_node = Node::create([
      'type' => 'solution',
      'title' => 'Stale',
      'status' => 0,
    ]);
    $stale_node->save();
    $stale = MenuLinkContent::create([
      'title' => 'Stale',
      'menu_name' => 'main',
      'parent' => 'menu_link_content:' . $parent->uuid(),
      'link' => ['uri' => 'entity:node/' . $stale_node->id()],
      'menu_autopilot' => ['managed' => TRUE, 'node' => (int) $stale_node->id()],
    ]);
    $stale->save();
    $this->assertCount(2, $this->childrenOf($parent));

    $this->container->get('module_handler')->loadInclude('menu_autopilot', 'install');
    menu_autopilot_update_10201();

    $this->assertCount(2, $this->childrenOf($parent), 'A marker backfill must not sync dynamic parents.');
    $this->assertTrue((bool) $this->reloadLink((int) $parent->id())->get('menu_autopilot_dynamic')->value);
  }

  /**
   * The dynamic-parent marker is queryable and skips managed children.
   */
  public function testDynamicParentMarkerIsQueryable(): void {
    $parent = $this->createDynamicParent();
    $this->createSolution('Atlas', TRUE);
    $children = $this->childrenOf($parent);
    $child = reset($children);
    $this->assertInstanceOf(MenuLinkContentInterface::class, $child);
    $this->assertFalse((bool) $child->get('menu_autopilot_dynamic')->value);

    $storage = $this->container->get('entity_type.manager')->getStorage('menu_link_content');
    $ids = $storage->getQuery()
      ->condition('menu_name', 'main')
      ->condition('menu_autopilot_dynamic', TRUE)
      ->accessCheck(FALSE)
      ->execute();
    $this->assertSame(
      [(int) $parent->id()],
      array_values(array_map('intval', $ids)),
    );
  }

  /**
   * The runtime hook class.
   */
  private function hooks(): MenuAutopilotHooks {
    return $this->container->get(MenuAutopilotHooks::class);
  }

}
