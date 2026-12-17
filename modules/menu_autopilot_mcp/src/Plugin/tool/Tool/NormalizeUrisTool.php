<?php

declare(strict_types=1);

namespace Drupal\menu_autopilot_mcp\Plugin\tool\Tool;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\menu_autopilot\NavStatusReporter;
use Drupal\menu_autopilot\NavSyncManager;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\tool\Attribute\Tool;
use Drupal\tool\Tool\ToolOperation;
use Drupal\tool\TypedData\InputDefinition;
use Drupal\tool\TypedData\ListInputDefinition;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Runs the module's URI normalisation for named managed menus.
 */
#[Tool(
  id: 'menu_autopilot_normalize_uris',
  label: new TranslatableMarkup('Normalise menu link URIs'),
  description: new TranslatableMarkup('Rewrite menu links that target an editorial or internal node route, such as /node/12/latest, to the canonical entity:node/12 form, in the named menus. Each name must be one of the managed menus from menu_autopilot_status. Touches every matching link in those menus, managed or not. Safe to repeat: canonical links are left alone. Each change is read back from storage and reported with `applied`. `applied` is false when the save did not reach the live link, for example when a governance rule turned it into a pending revision. `completed` is false when a save was refused part way: `failed_menu` names the menu that stopped, links in it may already be changed, and later menus were not started. Lists at most 100 changes.'),
  operation: ToolOperation::Write,
  input_definitions: [
    'menus' => new ListInputDefinition(
      label: new TranslatableMarkup('Menus'),
      description: new TranslatableMarkup('One to ten menu machine names. Each must be a managed menu.'),
      required: TRUE,
      // Tool API 1.0.0-rc1 dropped InputDefinition::$multiple. The Regex
      // belongs on each name; a Count on the item would be handed a string
      // and reject every value. run() enforces the list size.
      item_definition: new InputDefinition(
        data_type: 'string',
        label: new TranslatableMarkup('Menu'),
        description: new TranslatableMarkup('A managed menu machine name.'),
        required: TRUE,
        constraints: ['Regex' => ['pattern' => '/^[a-z0-9_-]{1,32}$/D']],
      ),
    ),
  ],
)]
final class NormalizeUrisTool extends MenuAutopilotToolBase {

  /**
   * The most menus one call names.
   */
  private const MAX_MENUS = 10;

  /**
   * The most changes one result lists.
   */
  private const MAX_LISTED = 100;

  /**
   * Entity type manager.
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * Sync manager.
   */
  protected NavSyncManager $syncManager;

  /**
   * Status reporter.
   */
  protected NavStatusReporter $statusReporter;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->entityTypeManager = $container->get('entity_type.manager');
    $instance->syncManager = $container->get('menu_autopilot.sync_manager');
    $instance->statusReporter = $container->get('menu_autopilot.status_reporter');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function extraPermissions(): array {
    return ['normalize menu link uris via mcp'];
  }

  /**
   * {@inheritdoc}
   */
  protected function run(array $values): array {
    $menus = $this->menus($values['menus'] ?? NULL);

    // One menu at a time. Another module can refuse a save with an exception,
    // and the manager has then already saved the links before it. A refusal
    // for the whole call would hide those writes, so report what is known.
    $changed = [];
    $failed_menu = NULL;
    foreach ($menus as $menu) {
      try {
        $changed += $this->syncManager->normalizeNodeUris([$menu]);
      }
      catch (\Throwable $exception) {
        $failed_menu = $menu;
        $this->logger->warning('Menu Autopilot tool @tool stopped in menu @menu with @type at @source:@line. Links saved before that stay changed.', [
          '@tool' => $this->getPluginId(),
          '@menu' => $menu,
          '@type' => get_class($exception),
          '@source' => basename($exception->getFile()),
          '@line' => $exception->getLine(),
        ]);
        break;
      }
    }

    $storage = $this->entityTypeManager->getStorage('menu_link_content');
    $changes = [];
    $applied_total = 0;
    foreach ($changed as $id => $rewrite) {
      // The manager always writes entity:node/<nid>. A malformed rewrite is
      // reported as not applied.
      $to = preg_match('#^entity:node/\d+$#D', $rewrite['to']) ? $rewrite['to'] : NULL;
      // The manager reports what it saved. Read the live link back: another
      // module can turn the save into a pending revision.
      $stored = $storage->loadUnchanged($id);
      $item = $stored instanceof MenuLinkContentInterface ? $stored->get('link')->first() : NULL;
      $applied = $to !== NULL && $item !== NULL && ($item->getValue()['uri'] ?? NULL) === $to;
      $applied_total += (int) $applied;
      if (count($changes) < self::MAX_LISTED) {
        $changes[] = [
          'link_id' => (int) $id,
          'to' => $to,
          'applied' => $applied,
        ];
      }
    }

    $this->logger->info('Normalised @applied of @count menu link URIs through MCP for uid @uid.', [
      '@applied' => $applied_total,
      '@count' => count($changed),
      '@uid' => (int) $this->currentUser->id(),
    ]);
    return [
      'menus' => $menus,
      'completed' => $failed_menu === NULL,
      'failed_menu' => $failed_menu,
      'changed_total' => count($changed),
      'applied_total' => $applied_total,
      'changes' => $changes,
      'changes_truncated' => count($changed) > self::MAX_LISTED,
    ];
  }

  /**
   * Validates the menu names against the managed menus.
   *
   * @return string[]
   *   The validated names, without duplicates.
   *
   * @throws \InvalidArgumentException
   */
  private function menus(mixed $value): array {
    if (!is_array($value) || $value === [] || count($value) > self::MAX_MENUS) {
      throw new \InvalidArgumentException('Invalid menu list.');
    }
    $managed = $this->statusReporter->managedMenus();
    $menus = [];
    foreach ($value as $name) {
      if (!is_string($name) || !preg_match('/^[a-z0-9_-]{1,32}$/D', $name) || !in_array($name, $managed, TRUE)) {
        throw new \InvalidArgumentException('Not a managed menu.');
      }
      $menus[$name] = $name;
    }
    return array_values($menus);
  }

}
