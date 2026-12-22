<?php

declare(strict_types=1);

namespace Drupal\menu_autopilot\Hook;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Hook\Order\OrderBefore;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\menu_autopilot\Form\MenuLinkAutopilotForm;
use Drupal\menu_autopilot\NavStatusReporter;
use Drupal\menu_autopilot\NavSyncManager;
use Drupal\menu_link_content\MenuLinkContentInterface;
use Drupal\node\NodeInterface;
use Drupal\system\Entity\Menu;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Runtime hook implementations for Menu Autopilot.
 *
 * Install, uninstall, update, and post-update hooks stay procedural.
 * Field-definition helpers remain in menu_autopilot.module so .install
 * can call them.
 */
final class MenuAutopilotHooks {

  use StringTranslationTrait;

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    #[Autowire(service: 'menu_autopilot.status_reporter')]
    protected readonly NavStatusReporter $statusReporter,
    #[Autowire(service: 'menu_autopilot.sync_manager')]
    protected readonly NavSyncManager $syncManager,
    protected readonly RequestStack $requestStack,
    protected readonly MenuLinkAutopilotForm $linkForm,
  ) {}

  /**
   * Implements hook_help().
   */
  #[Hook('help')]
  public function help(string $route_name, RouteMatchInterface $route_match): ?string {
    if ($route_name === 'help.page.menu_autopilot') {
      $output = '';
      $output .= '<h2>' . $this->t('About') . '</h2>';
      $output .= '<p>' . $this->t('Menu Autopilot brings hybrid navigation to Drupal: editors curate the top level of a menu by hand, while the children of chosen parents are generated from published content and kept in sync automatically. It is to navigation what Pathauto is to URL aliases.') . '</p>';
      $output .= '<h2>' . $this->t('Choosing which menus are managed') . '</h2>';
      $output .= '<p>' . $this->t('On the <a href=":settings">Menu Autopilot settings</a> page, enable the menus that may have automatic children (the main menu is enabled by default) and set the default sort and limit for new dynamic parents.', [':settings' => Url::fromRoute('menu_autopilot.settings_form')->toString()]) . '</p>';
      $output .= '<h2>' . $this->t('Marking a parent dynamic') . '</h2>';
      $output .= '<p>' . $this->t('Edit any link that is not an automatic child and open the <em>Menu Autopilot</em> section (labelled “Menu Autopilot: children of …” for that item). Pick a source: a taxonomy term (all nodes whose reference field points at it), a content type, or a hand-picked list of nodes. Choose what to do with children that are already there: reuse matching links (optionally removing extras), add only the missing ones, or replace every child. An optional checkbox moves matching unmanaged links from elsewhere in the same menu under this parent. Generated children are then created, reordered, renamed, and removed as content is published, updated, and unpublished.') . '</p>';
      $output .= '<p>' . $this->t('To keep a drag-and-drop order, set <em>Sort children by</em> to “Keep current order”. To include a subtitle or other field in the label, set <em>Child menu label</em> on that same parent (for example <code>[node:title] [node:field_subtitle]</code>). Those controls live on the parent link, not on the menu overview.') . '</p>';
      $output .= '<h2>' . $this->t('Clean URLs') . '</h2>';
      $output .= '<p>' . $this->t('Generated links always store a canonical <code>entity:node/&lt;id&gt;</code> URI, which resolves to the node’s real path alias. They never leak an editorial route such as <code>/node/12/latest</code>.') . '</p>';
      return $output;
    }
    return NULL;
  }

  /**
   * Implements hook_entity_base_field_info().
   *
   * Adds the internal Autopilot fields to every menu_link_content entity.
   *
   * The `menu_autopilot` map holds the source descriptor on a dynamic parent
   * and `['managed' => TRUE, 'node' => <nid>]` on a generated child.
   * `menu_autopilot_dynamic` is a queryable boolean for parents whose source
   * is not `none`. menu_link_content is a content entity and does not support
   * third-party settings, so base fields are the correct home; they are
   * installed by menu_autopilot_install() via the entity definition update
   * manager.
   */
  #[Hook('entity_base_field_info')]
  public function entityBaseFieldInfo(EntityTypeInterface $entity_type): array {
    if ($entity_type->id() === 'menu_link_content') {
      return [
        'menu_autopilot' => \_menu_autopilot_base_field(),
        'menu_autopilot_dynamic' => \_menu_autopilot_dynamic_field(),
      ];
    }
    return [];
  }

  /**
   * Implements hook_entity_field_access().
   *
   * The two Autopilot fields on menu links are written only by this module:
   * the menu link form's entity builder, the sync manager and the Drush and
   * MCP commands that call it. Those set the values in code, which field
   * access does not govern. Everything that does consult field access is an
   * outside writer or reader (JSON:API, core REST, a form widget, a
   * formatter), and none of them has a reason to touch these fields.
   *
   * The internal flag on the definitions only keeps the fields out of
   * normalized output. It does not stop a write: JSON:API and REST both accept
   * an internal field in a PATCH from any account that may update the link. A
   * stored map can mark a link as a managed child, or as a dynamic parent whose
   * next sync deletes its other children, without the checks the form applies.
   *
   * Every operation is forbidden, for every account, including user 1.
   * Forbidden outranks another module's neutral or allowed result. Only a
   * hook_entity_field_access_alter() implementation that removes this module's
   * result could reopen the fields.
   */
  #[Hook('entity_field_access')]
  public function entityFieldAccess(string $operation, FieldDefinitionInterface $field_definition, AccountInterface $account, ?FieldItemListInterface $items = NULL): AccessResultInterface {
    if ($field_definition->getTargetEntityTypeId() !== 'menu_link_content') {
      return AccessResult::neutral();
    }
    if (!in_array($field_definition->getName(), ['menu_autopilot', 'menu_autopilot_dynamic'], TRUE)) {
      return AccessResult::neutral();
    }
    return AccessResult::forbidden('The Menu Autopilot fields are module-owned. They are written only by Menu Autopilot and are not readable or writable through field access.');
  }

  /**
   * Implements hook_entity_presave().
   */
  #[Hook('entity_presave')]
  public function entityPresave(EntityInterface $entity): void {
    if (!$entity instanceof MenuLinkContentInterface) {
      return;
    }
    if ($entity->hasField('menu_autopilot_dynamic')) {
      $data = $this->statusReporter->getData($entity);
      $dynamic = empty($data['managed']) && (($data['source']['type'] ?? 'none') !== 'none');
      $entity->set('menu_autopilot_dynamic', $dynamic);
    }
    $this->syncManager->flagManagedIfParentMoving($entity);
    $this->syncManager->clearStaleDisabledBySaveFlag($entity);
  }

  /**
   * Implements hook_entity_insert().
   */
  #[Hook('entity_insert')]
  public function entityInsert(EntityInterface $entity): void {
    $this->react($entity);
  }

  /**
   * Implements hook_entity_update().
   */
  #[Hook('entity_update')]
  public function entityUpdate(EntityInterface $entity): void {
    $this->react($entity);
  }

  /**
   * Implements hook_entity_predelete().
   *
   * Runs while the parent is still queryable. hook_entity_delete is too late:
   * children are looked up by the parent's uuid and menu name.
   */
  #[Hook('entity_predelete')]
  public function entityPredelete(EntityInterface $entity): void {
    if ($entity instanceof MenuLinkContentInterface) {
      $this->syncManager->onParentDeleted($entity);
    }
  }

  /**
   * Implements hook_entity_delete().
   */
  #[Hook('entity_delete')]
  public function entityDelete(EntityInterface $entity): void {
    // A deleted node is already gone from storage, so re-syncing any parent
    // that owned a link for it drops that link.
    if ($entity instanceof NodeInterface) {
      $this->react($entity);
    }
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for node_form.
   *
   * OrderBefore makes the previous alphabetical-before-menu_ui ordering
   * explicit. The work that needs $form['menu'] and a flush submit after
   * menu_ui's handler is done in #after_build, which runs once the form is
   * fully built.
   */
  #[Hook('form_node_form_alter', order: new OrderBefore(['menu_ui']))]
  public function formNodeFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $this->requestStack->getCurrentRequest()?->attributes->set('_menu_autopilot_defer_node_sync', TRUE);
    $form['#after_build'][] = static::class . ':nodeFormAfterBuild';
  }

  /**
   * After-build: hide menu_ui's widget on automatic children and flush last.
   *
   * Menu UI treats the first menu_link_content pointing at the node as that
   * node's own "Provide a menu link" item. When that link is an automatic
   * child, writing it on node save creates pending menu-link revisions and
   * archiving fatals after this module has already deleted the child.
   *
   * @param array $form
   *   The complete form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return array
   *   The form array.
   */
  public function nodeFormAfterBuild(array $form, FormStateInterface $form_state): array {
    $flush = static::class . ':flushQueuedNodeSync';
    foreach (array_keys($form['actions'] ?? []) as $action) {
      if ($action === 'preview') {
        continue;
      }
      if (($form['actions'][$action]['#type'] ?? '') !== 'submit') {
        continue;
      }
      $submit = $form['actions'][$action]['#submit'] ?? [];
      if (!in_array($flush, $submit, TRUE)) {
        $submit[] = $flush;
        $form['actions'][$action]['#submit'] = $submit;
      }
    }

    $entity_id = $form['menu']['link']['entity_id']['#value'] ?? NULL;
    if (!$entity_id) {
      return $form;
    }
    $link = $this->entityTypeManager->getStorage('menu_link_content')->load($entity_id);
    if (!$link instanceof MenuLinkContentInterface) {
      return $form;
    }
    // Owned children hide menu_ui's widget.
    $data = $this->statusReporter->getData($link);
    if (empty($data['managed'])) {
      return $form;
    }

    // Hide menu_ui's widget so editors do not treat this as the node's own
    // link. #after_build is too late to stop input processing: an unrendered
    // checkbox arrives as enabled=0, weight/parent drop to the empty defaults,
    // and a pending revision then fails MenuSettingsConstraint. Restore the
    // live link and do not let menu_ui write it.
    //
    // Stamp #parents on the notice. This element is injected after processing,
    // so FormErrorHandler's getError() walk would otherwise warn
    // "Undefined array key #parents" whenever any other field fails validation.
    $form['menu']['#access'] = FALSE;
    $form['menu_autopilot_owned'] = [
      '#type' => 'item',
      '#title' => $this->t('Menu link'),
      '#markup' => $this->t('This page appears in the menu as an automatic child. To change its label or order, edit the parent menu item and open its <em>Menu Autopilot</em> section.'),
      '#weight' => -2,
      '#group' => 'advanced',
      '#parents' => ['menu_autopilot_owned'],
      '#array_parents' => ['menu_autopilot_owned'],
    ];

    $values = $form_state->getValue('menu');
    if (!is_array($values)) {
      $values = [];
    }
    $values['enabled'] = 1;
    $values['entity_id'] = $entity_id;
    $values['title'] = $link->getTitle();
    $values['description'] = (string) $link->getDescription();
    $values['weight'] = (int) $link->getWeight();
    $values['menu_name'] = $link->getMenuName();
    $values['parent'] = $link->getParentId();
    $values['menu_parent'] = $link->getMenuName() . ':' . $link->getParentId();
    $form_state->setValue('menu', $values);

    foreach (array_keys($form['actions'] ?? []) as $action) {
      if (($form['actions'][$action]['#type'] ?? '') !== 'submit') {
        continue;
      }
      $submit = $form['actions'][$action]['#submit'] ?? [];
      $form['actions'][$action]['#submit'] = array_values(array_filter(
        $submit,
        static fn ($handler): bool => !self::isMenuUiNodeSubmit($handler),
      ));
    }

    return $form;
  }

  /**
   * Submit handler: reconcile nodes queued during this form save.
   *
   * @param array $form
   *   The complete form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  public function flushQueuedNodeSync(array &$form, FormStateInterface $form_state): void {
    $this->syncManager->flushQueued();
  }

  /**
   * Implements hook_form_FORM_ID_alter() for menu_edit_form.
   *
   * The overview is where editors try to rename and drag automatic children,
   * so say here how labels and order are actually controlled.
   */
  #[Hook('form_menu_edit_form_alter')]
  public function formMenuEditFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $form_object = $form_state->getFormObject();
    $menu = $form_object instanceof EntityFormInterface ? $form_object->getEntity() : NULL;
    if (!$menu instanceof Menu) {
      return;
    }
    $managed = $this->statusReporter->managedMenus();
    if (!in_array($menu->id(), $managed, TRUE)) {
      return;
    }
    $form['menu_autopilot_overview_help'] = [
      '#type' => 'item',
      '#weight' => -20,
      '#markup' => '<p>' . $this->t('Menu Autopilot keeps automatic children in sync with published content. To keep a drag-and-drop order or set a label pattern, edit the <em>parent</em> link and open its <em>Menu Autopilot</em> section (for example “Menu Autopilot: children of Platforms”). Use <em>Sort children by</em> → “Keep current order”, and <em>Child menu label</em> such as <code>[node:title] [node:field_subtitle]</code>.') . '</p>',
    ];
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for menu_link_content_form.
   *
   * Adds a "Menu Autopilot" section to the menu link form so an editor can
   * turn any link into a dynamic parent. The values are persisted onto the
   * link's `menu_autopilot` base field by
   * MenuLinkAutopilotForm::linkFormBuilder().
   */
  #[Hook('form_menu_link_content_form_alter')]
  public function formMenuLinkContentFormAlter(array &$form, FormStateInterface $form_state, string $form_id): void {
    $this->linkForm->alterLinkForm($form, $form_state);
  }

  /**
   * Routes a saved or deleted entity to the sync manager.
   *
   * Node changes reconcile every dynamic parent the node can affect; menu-link
   * changes reconcile that link's own children when it is a dynamic parent.
   * The sync manager's re-entrancy guard means the child links it writes here
   * do not trigger a second, nested reconcile.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The entity that was just saved or deleted.
   */
  private function react(EntityInterface $entity): void {
    if ($this->syncManager->isSyncing()) {
      return;
    }
    if ($entity instanceof NodeInterface) {
      // Node forms save the entity before menu_ui's submit handler runs. Queue
      // until that handler has finished so we do not delete a link it still
      // holds by entity id.
      if ($this->shouldDeferNodeSync()) {
        $this->syncManager->queueNode($entity);
        return;
      }
      $this->syncManager->syncNode($entity);
    }
    elseif ($entity instanceof MenuLinkContentInterface) {
      $this->syncManager->releaseOwnedChildrenIfSourceCleared($entity);
      $this->syncManager->syncParentIfDynamic($entity);
    }
  }

  /**
   * TRUE while a node form submit is in progress.
   */
  private function shouldDeferNodeSync(): bool {
    return (bool) $this->requestStack->getCurrentRequest()?->attributes->get('_menu_autopilot_defer_node_sync');
  }

  /**
   * Whether a submit handler is menu_ui's node-form writer.
   */
  private static function isMenuUiNodeSubmit(mixed $handler): bool {
    return $handler === 'menu_ui_form_node_form_submit'
      || $handler === 'Drupal\menu_ui\Hook\MenuUiHooks:formNodeFormSubmit';
  }

}
