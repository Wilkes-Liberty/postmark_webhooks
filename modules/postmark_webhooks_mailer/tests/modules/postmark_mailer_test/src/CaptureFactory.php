<?php

namespace Drupal\postmark_mailer_test;

use Drupal\Core\State\StateInterface;
use Symfony\Component\Mailer\Transport\AbstractTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * Creates a capture-only transport with no network or delivery side effects.
 */
final class CaptureFactory extends AbstractTransportFactory {

  /**
   * Constructs the test double with the capture store.
   */
  public function __construct(private readonly StateInterface $state) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  public function create(Dsn $dsn): TransportInterface {
    return new CaptureTransport($this->state);
  }

  /**
   * {@inheritdoc}
   */
  protected function getSupportedSchemes(): array {
    return ['postmark-test'];
  }

}
