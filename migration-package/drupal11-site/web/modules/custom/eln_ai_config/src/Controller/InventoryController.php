<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Controller;

use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\eln_ai_config\Access\InventoryAccess;

/**
 * Permission-scoped asset and supply search with native entity operations.
 */
final class InventoryController extends ControllerBase {

  public function overview(): array {
    foreach (['property', 'supplies'] as $type) {
      if (InventoryAccess::canView($this->currentUser(), $type)) {
        return $this->listing($type);
      }
    }
    throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException();
  }

  public function listing(string $inventory_type): array {
    $build = $this->base();
    $account = $this->currentUser();
    $q = mb_substr(trim((string) \Drupal::request()->query->get('q', '')), 0, 200);
    $build['actions'] = $this->actions($inventory_type, $q);
    $storage = $this->entityTypeManager()->getStorage('node');
    $query = $storage->getQuery()->accessCheck(TRUE)
      ->condition('type', $inventory_type)->condition('status', 1)
      ->sort('changed', 'DESC')->sort('nid', 'DESC')->pager(25);
    if ($q !== '') {
      $query->condition('title', $q, 'CONTAINS');
    }
    $headers = [$this->t('Name'), $this->t('Location'), $this->t('Custodian'), $inventory_type === 'supplies' ? $this->t('Quantity') : $this->t('Serial number')];
    $rows = [];
    $has_operations = FALSE;
    foreach ($storage->loadMultiple($query->execute()) as $node) {
      if (!$node->access('view', $account)) {
        continue;
      }
      $field = static function (string $name) use ($node): string {
        return $node->hasField($name) ? (string) ($node->get($name)->value ?? '—') : '—';
      };
      $suffix = $inventory_type === 'supplies' ? '_supplies' : '';
      $links = [];
      foreach (['update' => ['edit-form', $this->t('Edit'), 'edit'], 'delete' => ['delete-form', $this->t('Delete'), 'delete']] as $operation => [$rel, $label, $icon]) {
        if ($node->access($operation, $account)) {
          $links[$operation] = [
            'title' => self::icon($icon),
            'url' => $node->toUrl($rel),
            'attributes' => ['class' => ['eln-inventory-icon-button', 'eln-inventory-' . $icon], 'title' => $label, 'aria-label' => $this->t('@action: @title', ['@action' => $label, '@title' => $node->label()])],
          ];
        }
      }
      $has_operations = $has_operations || (bool) $links;
      $rows[] = [
        ['data' => Link::fromTextAndUrl($node->label(), $node->toUrl())->toRenderable(), 'data-label' => $headers[0]],
        ['data' => $field('field_location' . $suffix), 'data-label' => $headers[1]],
        ['data' => $field('field_keeper' . $suffix), 'data-label' => $headers[2]],
        ['data' => $field($inventory_type === 'supplies' ? 'field_number_supplies' : 'field_serial'), 'data-label' => $headers[3]],
        ['data' => $links ? ['#theme' => 'links', '#links' => $links, '#attributes' => ['class' => ['eln-inventory-row-actions']]] : ['#plain_text' => '—'], 'class' => ['eln-inventory-operations']],
      ];
    }
    if (!$rows) {
      $build['empty'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['eln-inventory-empty']],
        'icon' => ['#markup' => self::icon($q === '' ? ($inventory_type === 'property' ? 'box' : 'layers') : 'search')],
        'message' => ['#markup' => '<p>' . ($q === '' ? ($inventory_type === 'property' ? $this->t('No assets yet') : $this->t('No supplies yet')) : $this->t('No matching records')) . '</p>'],
      ];
      return $build;
    }
    if ($has_operations) {
      $headers[] = $this->t('Operations');
    }
    else {
      foreach ($rows as &$row) {
        array_pop($row);
      }
      unset($row);
    }
    $build['table'] = [
      '#type' => 'table',
      '#header' => $headers,
      '#rows' => $rows,
      '#attributes' => ['class' => ['eln-inventory-table']],
    ];
    $build['pager'] = ['#type' => 'pager'];
    return $build;
  }

  private function base(): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-inventory']],
      '#attached' => ['library' => ['eln_ai_config/inventory']],
      '#cache' => ['contexts' => ['user', 'user.permissions', 'user.roles:authenticated', 'url.query_args'], 'tags' => ['node_list:property', 'node_list:supplies']],
    ];
  }

  private function actions(string $type, string $q): array {
    $toolbar = ['#type' => 'container', '#attributes' => ['class' => ['eln-inventory-toolbar']]];
    $toolbar['categories'] = [
      '#type' => 'html_tag', '#tag' => 'nav',
      '#attributes' => ['class' => ['eln-inventory-tabs'], 'aria-label' => $this->t('Asset and supply categories')],
    ];
    foreach (['property' => $this->t('Assets'), 'supplies' => $this->t('Supplies')] as $bundle => $label) {
      if (InventoryAccess::canView($this->currentUser(), $bundle)) {
        $text = Markup::create(self::icon($bundle === 'property' ? 'box' : 'layers') . '<span>' . Html::escape((string) $label) . '</span>');
        $toolbar['categories'][$bundle] = Link::fromTextAndUrl($text, Url::fromRoute('eln_ai_config.inventory_' . $bundle))->toRenderable();
        if ($bundle === $type) {
          $toolbar['categories'][$bundle]['#attributes']['aria-current'] = 'page';
        }
      }
    }
    $url = Url::fromRoute('eln_ai_config.inventory_' . $type)->toString();
    $toolbar['search'] = [
      '#type' => 'inline_template',
      '#template' => '<form method="get" action="{{ url }}" class="eln-inventory-search" role="search" aria-label="{{ label }}"><label class="eln-inventory-sr-only" for="inventory-search">{{ label }}</label><input id="inventory-search" name="q" type="search" maxlength="200" value="{{ q }}" placeholder="{{ label }}" autocomplete="off">{% if q %}<a class="eln-inventory-icon-button eln-inventory-clear" href="{{ url }}" title="{{ clear_label }}" aria-label="{{ clear_label }}">{{ clear_icon }}</a>{% endif %}<button class="eln-inventory-icon-button" type="submit" title="{{ search_label }}" aria-label="{{ search_label }}">{{ search_icon }}</button></form>',
      '#context' => [
        'q' => $q, 'url' => $url,
        'label' => ($type === 'property' ? $this->t('Search asset names') : $this->t('Search supply names')),
        'search_label' => $this->t('Search'), 'clear_label' => $this->t('Clear search'),
        'search_icon' => self::icon('search'), 'clear_icon' => self::icon('close'),
      ],
    ];
    if ($this->entityTypeManager()->getAccessControlHandler('node')->createAccess($type, $this->currentUser())) {
      $label = ($type === 'property' ? $this->t('Add asset') : $this->t('Add supply'));
      $toolbar['add'] = Link::fromTextAndUrl(self::icon('plus'), Url::fromRoute('node.add', ['node_type' => $type]))->toRenderable();
      $toolbar['add']['#attributes'] = ['class' => ['eln-inventory-icon-button', 'eln-inventory-add'], 'title' => $label, 'aria-label' => $label];
    }
    return $toolbar;
  }

  private static function icon(string $name): MarkupInterface {
    $paths = [
      'box' => '<path d="m12 3 9 5-9 5-9-5 9-5Z"/><path d="M3 8v9l9 5 9-5V8M12 13v9M7.5 5.5l9 5"/>',
      'layers' => '<path d="m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5"/>',
      'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
      'close' => '<path d="m6 6 12 12M6 18 18 6"/>',
      'plus' => '<path d="M12 5v14M5 12h14"/>',
      'edit' => '<path d="m15 5 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15l-1 6Z"/>',
      'delete' => '<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>',
    ];
    return Markup::create('<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>');
  }

}
