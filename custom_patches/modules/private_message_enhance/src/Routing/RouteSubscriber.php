<?php

declare(strict_types=1);

namespace Drupal\private_message_enhance\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Routes Private Message pages through MessageCenterController.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    if ($route = $collection->get('private_message.private_message_page')) {
      $route->setDefault('_controller', '\Drupal\private_message_enhance\Controller\MessageCenterController::page');
    }
    if ($route = $collection->get('entity.private_message_thread.canonical')) {
      $defaults = $route->getDefaults();
      unset($defaults['_entity_view']);
      $defaults['_controller'] = '\Drupal\private_message_enhance\Controller\MessageCenterController::threadPage';
      $route->setDefaults($defaults);
    }
  }

}
