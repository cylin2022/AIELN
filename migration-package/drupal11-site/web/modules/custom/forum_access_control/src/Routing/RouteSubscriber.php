<?php

namespace Drupal\forum_access_control\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Requires login for the forum listing pages.
 */
class RouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection) {
    foreach (['forum.index', 'forum.page'] as $route_name) {
      if ($route = $collection->get($route_name)) {
        $route->setRequirement('_user_is_logged_in', 'TRUE');
      }
    }
  }

}
