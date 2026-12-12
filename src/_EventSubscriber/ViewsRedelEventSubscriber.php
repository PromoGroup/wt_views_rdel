<?php

namespace Drupal\views_redel\EventSubscriber;

use Drupal\views_bulk_operations\ViewsBulkOperationsEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Provides Views data to Views Bulk Operations.
 */
class ViewsRedelEventSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() {
    return [
      ViewsBulkOperationsEvent::NAME => ['provideViewData'],
    ];
  }

  /**
   * Provides data for non-entity Views.
   *
   * @param \Drupal\views_bulk_operations\ViewsBulkOperationsEvent $event
   *   The VBO event.
   */
  public function provideViewData(ViewsBulkOperationsEvent $event) {

    // TODO: Identify supported Views and provide row data.

  }

}