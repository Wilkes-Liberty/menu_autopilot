<?php

declare(strict_types=1);

namespace Drupal\Tests\menu_autopilot\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;

/**
 * Covers source membership, which is not the same as resolve().
 *
 * @group menu_autopilot
 * @coversDefaultClass \Drupal\menu_autopilot\NavSourceResolver
 */
#[\PHPUnit\Framework\Attributes\Group('menu_autopilot')]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
final class NavSourceResolverTest extends KernelTestBase {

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
   * Membership ignores published state and limit; resolve() applies both.
   *
   * @covers ::matches
   * @covers ::resolve
   */
  public function testMatchesIgnoresPublishedAndLimit(): void {
    $atlas = $this->createSolution('Atlas', TRUE);
    $zebra = $this->createSolution('Zebra', TRUE);
    $draft = $this->createSolution('Draft', FALSE);
    $outsider = Node::create([
      'type' => 'solution',
      'title' => 'Untagged',
      'status' => 1,
    ]);
    $outsider->save();

    $source = [
      'type' => 'term',
      'reference_field' => 'field_solution_type',
      'term' => (int) $this->platform->id(),
      'sort' => 'title_asc',
      'limit' => 1,
    ];
    /** @var \Drupal\menu_autopilot\NavSourceResolver $resolver */
    $resolver = $this->container->get('menu_autopilot.source_resolver');

    $this->assertTrue($resolver->matches($atlas, $source));
    $this->assertTrue(
      $resolver->matches($zebra, $source),
      'Limit does not drop membership.',
    );
    $this->assertTrue(
      $resolver->matches($draft, $source),
      'An unpublished node still belongs; sync drops the link elsewhere.',
    );
    $this->assertFalse($resolver->matches($outsider, $source));
    $this->assertFalse(
      $resolver->matches($atlas, ['type' => 'none'] + $source),
    );
    $this->assertTrue(
      $resolver->matches($atlas, $source + ['bundle' => 'solution']),
    );
    $this->assertFalse(
      $resolver->matches($atlas, $source + ['bundle' => 'page']),
    );

    $resolved = $resolver->resolve($source);
    $this->assertCount(
      1,
      $resolved,
      'Limit still applies to resolve(), not matches().',
    );
    $this->assertSame([(int) $atlas->id()], $resolved);
    $this->assertNotContains((int) $draft->id(), $resolved);
  }

  /**
   * Bundle and manual membership ignore published state and limit too.
   *
   * @covers ::matches
   * @covers ::resolve
   */
  public function testMatchesBundleAndManualWithoutPublishedOrLimit(): void {
    $atlas = $this->createSolution('Atlas', TRUE);
    $draft = $this->createSolution('Draft', FALSE);
    /** @var \Drupal\menu_autopilot\NavSourceResolver $resolver */
    $resolver = $this->container->get('menu_autopilot.source_resolver');

    $bundle = [
      'type' => 'bundle',
      'bundle' => 'solution',
      'sort' => 'title_asc',
      'limit' => 1,
    ];
    $this->assertTrue($resolver->matches($atlas, $bundle));
    $this->assertTrue($resolver->matches($draft, $bundle));
    $this->assertFalse($resolver->matches($atlas, [
      'type' => 'bundle',
      'bundle' => 'page',
    ]));
    $this->assertCount(1, $resolver->resolve($bundle));

    $manual = [
      'type' => 'manual',
      'nodes' => [(int) $draft->id(), (int) $atlas->id()],
      'limit' => 1,
    ];
    $this->assertTrue(
      $resolver->matches($draft, $manual),
      'A draft on the manual list still belongs.',
    );
    $this->assertTrue($resolver->matches($atlas, $manual));
    $this->assertFalse($resolver->matches($atlas, [
      'type' => 'manual',
      'nodes' => [(int) $draft->id()],
    ]));
    $this->assertSame(
      [(int) $atlas->id()],
      $resolver->resolve($manual),
      'Manual resolve() keeps editor order and drops unpublished nodes.',
    );
  }

}
