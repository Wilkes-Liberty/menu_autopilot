<?php

declare(strict_types=1);

namespace Drupal\menu_autopilot_mcp\Plugin\tool\Tool;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\mcp_sentinel\McpPolicyProfileInterface;
use Drupal\mcp_sentinel\Plugin\tool\Tool\McpEntityToolTrait;
use Drupal\mcp_sentinel\Plugin\tool\Tool\McpGovernedToolBase;
use Drupal\mcp_sentinel\Service\McpExfiltrationGuard;
use Drupal\tool\ExecutableResult;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shares access, rate limiting and refusal handling for Menu Autopilot tools.
 *
 * This module's own refusals are one fixed message. Caller input, exception
 * text, label patterns and node field values never reach a result.
 */
abstract class MenuAutopilotToolBase extends McpGovernedToolBase {

  use McpEntityToolTrait;

  /**
   * Permission every tool in this module requires.
   */
  public const PERMISSION = 'use menu autopilot mcp tools';

  /**
   * Largest JSON result a tool returns, in bytes.
   *
   * The resolved profile's response-size cap applies when it is lower.
   */
  protected const MAX_RESULT_BYTES = 131072;

  /**
   * Sentinel's response-size resolver, for releases before 2.32.0.
   *
   * MCP Sentinel 2.32.0 added governanceExfiltrationGuard to the parent. The
   * declared floor, 2.22.0, does not have it, so this copy keeps the profile
   * cap applied there.
   */
  protected ?McpExfiltrationGuard $exfiltrationGuard = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    $instance = parent::create($container, $configuration, $plugin_id, $plugin_definition);
    $instance->exfiltrationGuard = $container->has('mcp_sentinel.exfiltration_guard')
      ? $container->get('mcp_sentinel.exfiltration_guard')
      : NULL;
    return $instance;
  }

  /**
   * Runs the operation against Menu Autopilot's own services.
   *
   * @param array $values
   *   Input values. Only the inputs the tool defines.
   *
   * @return array
   *   Result without a label pattern or a node field value.
   *
   * @throws \InvalidArgumentException
   *   When an input is not acceptable. The message is never relayed.
   */
  abstract protected function run(array $values): array;

  /**
   * Additional permissions a tool requires beyond the shared one.
   *
   * @return string[]
   *   Permission names.
   */
  protected function extraPermissions(): array {
    return [];
  }

  /**
   * {@inheritdoc}
   */
  protected function checkGovernedDiscoveryAccess(AccountInterface $account): AccessResultInterface {
    return $this->checkGovernedAccess([], $account);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkGovernedAccess(array $values, AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIfHasPermissions(
      $account,
      array_merge([self::PERMISSION], $this->extraPermissions()),
    )->setCacheMaxAge(0);
  }

  /**
   * {@inheritdoc}
   */
  protected function doExecute(array $values): ExecutableResult {
    try {
      // ToolBase::execute() does not call access(). Recheck for PHP callers.
      if (!$this->checkAccess($values, $this->currentUser)) {
        return $this->refused();
      }
      // An input the tool does not define is a caller error, not a no-op.
      if (array_diff_key($values, $this->getInputDefinitions()) !== []) {
        return $this->refused();
      }
      $profile = $this->governancePolicyResolver?->resolve($this->currentUser);
      if ($profile === NULL) {
        return $this->refused();
      }
      if ($limited = $this->checkRateLimit($profile, $this->getPluginId())) {
        return $limited;
      }
      $result = $this->run($values);
      if (strlen(json_encode($result, JSON_THROW_ON_ERROR)) > $this->resultLimit($profile)) {
        return $this->refused();
      }
      return ExecutableResult::success($this->t('Menu Autopilot operation completed.'), $result);
    }
    catch (\Throwable $exception) {
      // Record the failure class only. Messages can carry caller input.
      $this->logger->warning('Menu Autopilot tool @tool failed with @type at @source:@line.', [
        '@tool' => $this->getPluginId(),
        '@type' => get_class($exception),
        '@source' => basename($exception->getFile()),
        '@line' => $exception->getLine(),
      ]);
      return $this->refused();
    }
  }

  /**
   * The smaller of this module's ceiling and the profile's response-size cap.
   *
   * @throws \LogicException
   *   When no response-size guard is available. doExecute() then refuses.
   */
  protected function resultLimit(McpPolicyProfileInterface $profile): int {
    // The parent's guard (MCP Sentinel 2.32.0 and later) wins. `??` reads it
    // without a warning on older releases, where the property does not exist.
    $guard = $this->governanceExfiltrationGuard ?? $this->exfiltrationGuard;
    if ($guard === NULL) {
      // Without a guard the profile cap is unknown. Refuse, do not skip it.
      throw new \LogicException('No MCP Sentinel response-size guard.');
    }
    $cap = (int) $guard->effectiveResponseSizeCap($profile);
    return $cap > 0 ? min(static::MAX_RESULT_BYTES, $cap) : static::MAX_RESULT_BYTES;
  }

  /**
   * The refusal this module's own code returns.
   */
  protected function refused(): ExecutableResult {
    return ExecutableResult::failure($this->t('Menu Autopilot operation refused. Check permissions, inputs and limits.'));
  }

}
