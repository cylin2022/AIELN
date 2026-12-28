<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\EventSubscriber;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\Core\Routing\RoutingEvents;
use Symfony\Component\Routing\RouteCollection;

/**
 * Restricts native web installers to the same administrators as our update page.
 */
final class WebUpdateRoutes extends RouteSubscriberBase {

  public static function getSubscribedEvents(): array {
    return [RoutingEvents::ALTER => ['onAlterRoutes', -2000]];
  }

  protected function alterRoutes(RouteCollection $collection): void {
    foreach ($collection as $name => $route) {
      if (str_starts_with($name, 'automatic_updates.') || str_starts_with($name, 'package_manager.')) {
        $route->setRequirement('_custom_access', '\Drupal\eln_ai_config\Form\ElnSystemUpdatesForm::access');
      }
    }
  }

}
