<?php

namespace Drupal\postmark_mailer_test;

use Drupal\Core\State\StateInterface;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Captures actual transport calls after all Mailer Plus processing.
 */
final class CaptureTransport extends AbstractTransport {

  /**
   * Constructs the test double with the capture store.
   */
  public function __construct(private readonly StateInterface $state) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function doSend(SentMessage $message): void {
    $messages = $this->state->get('postmark_mailer_test.messages', []);
    $messages[] = $message->getOriginalMessage();
    $this->state->set('postmark_mailer_test.messages', $messages);
  }

  /**
   * {@inheritdoc}
   */
  public function __toString(): string {
    return 'postmark-test://default';
  }

}
