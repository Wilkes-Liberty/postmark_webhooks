<?php

declare(strict_types=1);

namespace Drupal\postmark_webhooks\Hook;

use Drupal\Core\Extension\Requirement\RequirementSeverity;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\postmark_webhooks\Diagnostics\HealthEvaluator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Status-report findings for Postmark Webhooks.
 */
final class PostmarkWebhooksRequirements {

  use StringTranslationTrait;

  /**
   * Health severities mapped to status-report severities.
   */
  private const SEVERITIES = [
    'ok' => RequirementSeverity::OK,
    'unknown' => RequirementSeverity::Info,
    'warning' => RequirementSeverity::Warning,
    'error' => RequirementSeverity::Error,
  ];

  public function __construct(
    #[Autowire(service: 'postmark_webhooks.health')]
    private readonly HealthEvaluator $health,
  ) {}

  /**
   * Implements hook_runtime_requirements().
   *
   * @return array<string, array<string, mixed>>
   *   Requirements keyed by ID.
   */
  #[Hook('runtime_requirements')]
  public function runtime(): array {
    try {
      $report = $this->health->evaluate();
    }
    catch (\Throwable $exception) {
      return [
        'postmark_webhooks_health' => [
          'title' => $this->t('Postmark Webhooks'),
          'value' => 'error',
          'severity' => RequirementSeverity::Error,
          'description' => $this->t('Health evaluation could not run. Database updates may still be pending.'),
        ],
      ];
    }
    $requirements['postmark_webhooks_health'] = [
      'title' => $this->t('Postmark Webhooks'),
      'value' => $report['severity'],
      'severity' => self::SEVERITIES[$report['severity']],
      'description' => $this->t('Local intake counters do not prove that Postmark can reach this endpoint.'),
    ];
    foreach ($report['checks'] as $check) {
      $requirements['postmark_webhooks_health_' . $check['id']] = [
        'title' => $this->t('Postmark Webhooks: @id', ['@id' => $check['id']]),
        'value' => $check['status'],
        'severity' => self::SEVERITIES[$check['severity']],
        'description' => $this->t('@detail', ['@detail' => $check['detail']]),
      ];
    }
    return $requirements;
  }

}
