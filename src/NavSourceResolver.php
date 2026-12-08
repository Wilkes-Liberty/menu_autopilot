<?php

declare(strict_types=1);

namespace Drupal\menu_autopilot;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\node\NodeInterface;

/**
 * Resolves an "automatic children" source descriptor to published node IDs.
 *
 * A source descriptor is a small array stored on a parent menu link:
 * @code
 *   [
 *     'type' => 'term'|'bundle'|'manual'|'none',
 *     'term' => (int) taxonomy term id,      // type = term
 *     'reference_field' => (string) node field that references the term,
 *     'bundle' => (string) content type,     // type = bundle (and optional term filter)
 *     'nodes' => (int[]) ordered node ids,   // type = manual
 *     'existing_children' => 'adopt'|'adopt_prune'|'add'|'replace',
 *                            // how to treat unmanaged children already under
 *                            // the parent. Consumed by NavSyncManager.
 *     'reparent_matches' => (bool) move unmanaged matches from elsewhere
 *                            in the same menu under this parent.
 *     'sort' => 'title_asc'|'title_desc'|'created_desc'|'created_asc'|'preserve',
 *               // preserve: title ASC for new children / limit; weights stay.
 *     'limit' => (int) 0 for unlimited,
 *     'title_pattern' => (string) optional token pattern for child link titles
 *                        (e.g. '[node:title]'); empty = use the node label.
 *                        Consumed by NavSyncManager, not the resolver.
 *   ]
 * @endcode
 *
 * resolve() returns published IDs, honoring sort and limit. matches()
 * answers whether one node belongs, using the same type, term, bundle,
 * and manual rules, without those filters. The sync manager uses
 * matches() so a draft or a node past the cap still looks like a
 * member.
 */
final class NavSourceResolver {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * Resolve a source descriptor to an ordered list of published node IDs.
   *
   * @param array $source
   *   The source descriptor.
   *
   * @return int[]
   *   Ordered, de-duplicated, published node IDs.
   */
  public function resolve(array $source): array {
    return match ($source['type'] ?? 'none') {
      'manual' => $this->resolveManual($source['nodes'] ?? []),
      'term', 'bundle' => $this->resolveQuery($source),
      default => [],
    };
  }

  /**
   * Whether a node belongs to a source, ignoring published state and limit.
   *
   * Do not call resolve() for this: that path drops unpublished nodes
   * and applies limit, so a draft or a node past the cap would look
   * like it never belonged.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node that may belong.
   * @param array $source
   *   The source descriptor.
   *
   * @return bool
   *   TRUE when the node matches the type, term, bundle, or manual
   *   rules. Leftover type=term without Taxonomy is FALSE, the same
   *   empty answer resolve() gives.
   */
  public function matches(NodeInterface $node, array $source): bool {
    return match ($source['type'] ?? 'none') {
      'manual' => in_array(
        (int) $node->id(),
        array_map('intval', $source['nodes'] ?? []),
        TRUE,
      ),
      'bundle' => $node->bundle() === ($source['bundle'] ?? NULL),
      'term' => $this->matchesTerm($node, $source),
      default => FALSE,
    };
  }

  /**
   * Resolve an explicit, ordered node list to its published members.
   */
  private function resolveManual(array $nodeIds): array {
    $nodeIds = array_values(array_unique(array_map('intval', $nodeIds)));
    if ($nodeIds === []) {
      return [];
    }
    $published = array_map('intval', $this->baseQuery()
      ->condition('nid', $nodeIds, 'IN')
      ->execute());
    // Preserve the editor's chosen order; keep only published nodes.
    return array_values(array_filter(
      $nodeIds,
      static fn (int $id): bool => in_array($id, $published, TRUE),
    ));
  }

  /**
   * Resolve a term- or bundle-based source.
   */
  private function resolveQuery(array $source): array {
    // Term sources need the Taxonomy entity type; bundle/manual do not.
    if ($this->termSourceUnavailable($source)) {
      return [];
    }

    $query = $this->baseQuery();

    if (($source['type'] ?? '') === 'term') {
      $field = (string) ($source['reference_field'] ?? '');
      $term = (int) ($source['term'] ?? 0);
      if ($field === '' || $term === 0) {
        return [];
      }
      $query->condition($field, $term);
      if (!empty($source['bundle'])) {
        $query->condition('type', $source['bundle']);
      }
    }
    else {
      $bundle = (string) ($source['bundle'] ?? '');
      if ($bundle === '') {
        return [];
      }
      $query->condition('type', $bundle);
    }

    $this->applySort($query, (string) ($source['sort'] ?? 'title_asc'));
    $limit = (int) ($source['limit'] ?? 0);
    if ($limit > 0) {
      $query->range(0, $limit);
    }
    return array_map('intval', array_values($query->execute()));
  }

  /**
   * Whether a node belongs to a term source.
   *
   * An optional bundle on the descriptor further restricts membership.
   */
  private function matchesTerm(NodeInterface $node, array $source): bool {
    if ($this->termSourceUnavailable($source)) {
      return FALSE;
    }
    $field = (string) ($source['reference_field'] ?? '');
    $term = (int) ($source['term'] ?? 0);
    if ($field === '' || $term === 0 || !$node->hasField($field)) {
      return FALSE;
    }
    if (!empty($source['bundle']) && $node->bundle() !== $source['bundle']) {
      return FALSE;
    }
    foreach ($node->get($field) as $item) {
      if ((int) ($item->target_id ?? 0) === $term) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * TRUE when a leftover term source cannot run because Taxonomy is gone.
   *
   * Empty resolve() and false matches() are the same signal: this
   * descriptor has no members until Taxonomy is back.
   */
  private function termSourceUnavailable(array $source): bool {
    return ($source['type'] ?? '') === 'term'
      && !$this->moduleHandler->moduleExists('taxonomy');
  }

  /**
   * A published-nodes entity query with access checks disabled.
   *
   * Menu visibility is governed by the generated links (and the menu tree's own
   * access checks), not by the current user; the resolver only ever considers
   * published content.
   */
  private function baseQuery(): QueryInterface {
    return $this->entityTypeManager->getStorage('node')->getQuery()
      ->condition('status', 1)
      ->accessCheck(FALSE);
  }

  /**
   * Apply a sort key to the query.
   *
   * Preserve uses title ascending so newly appended children (and a limit,
   * if set) have a stable order. Existing child weights are left alone by
   * NavSyncManager. Unknown keys use the reporter allow-list default
   * (title_asc).
   */
  private function applySort(QueryInterface $query, string $sort): void {
    // Honor only SORT_KEYS. Preserve is title ASC for the query; weights
    // stay with the sync manager.
    $sort = in_array($sort, NavStatusReporter::SORT_KEYS, TRUE)
      ? $sort
      : 'title_asc';
    [$field, $direction] = match ($sort) {
      'title_desc' => ['title', 'DESC'],
      'created_desc' => ['created', 'DESC'],
      'created_asc' => ['created', 'ASC'],
      default => ['title', 'ASC'],
    };
    $query->sort($field, $direction);
  }

}
