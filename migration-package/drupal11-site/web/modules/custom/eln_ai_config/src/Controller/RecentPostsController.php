<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Link;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;

/**
 * Sortable forum activity limited to the current user's accessible notebooks.
 */
class RecentPostsController extends ControllerBase {

  public function listing(): array {
    $account = $this->currentUser();
    $term_storage = $this->entityTypeManager()->getStorage('taxonomy_term');
    $node_storage = $this->entityTypeManager()->getStorage('node');
    $term_names = [];
    foreach ($term_storage->loadByProperties(['vid' => 'forums']) as $term) {
      $can_view = function_exists('forum_access_control_user_can_view_forum_term')
        ? forum_access_control_user_can_view_forum_term($term, $account)
        : $term->access('view', $account);
      if ($can_view) {
        $term_names[(int) $term->id()] = $term->label();
      }
    }
    natcasesort($term_names);
    $request = \Drupal::request();
    $selected = max(0, (int) $request->query->get('notebook', 0));
    $sort = (string) $request->query->get('sort', 'updated');
    $columns = ['post' => 'n.title', 'notebook' => 't.name', 'author' => 'u.name', 'replies' => 'reply_count', 'updated' => 'n.changed'];
    if (!isset($columns[$sort])) {
      $sort = 'updated';
    }
    $direction = strtolower((string) $request->query->get('direction', in_array($sort, ['replies', 'updated'], TRUE) ? 'desc' : 'asc'));
    if (!in_array($direction, ['asc', 'desc'], TRUE)) {
      $direction = 'desc';
    }
    $labels = ['post' => $this->t('Post'), 'notebook' => $this->t('Notebook'), 'author' => $this->t('Author'), 'replies' => $this->t('Replies'), 'updated' => $this->t('Updated')];
    $icons = ['post' => 'post', 'notebook' => 'book', 'author' => 'user', 'replies' => 'replies', 'updated' => 'clock'];
    $url = static fn(array $params): Url => Url::fromRoute('eln_ai_config.recent_posts', [], ['query' => $params]);
    $params = ['notebook' => $selected, 'sort' => $sort, 'direction' => $direction];
    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-recent-posts']],
      '#attached' => ['library' => ['eln_ai_config/recent_posts']],
      '#cache' => [
        'contexts' => ['user', 'user.roles', 'user.permissions', 'url.query_args'],
        'tags' => ['node_list:forum', 'taxonomy_term_list:forums', 'user_list', 'comment_list'],
      ],
    ];
    $build['toolbar'] = [
      '#type' => 'inline_template',
      '#template' => '<div class="eln-posts-toolbar">
        <form class="eln-posts-filter" method="get" action="{{ list_url }}" aria-label="{{ filter_label }}">
          <div class="eln-posts-notebook-select">{{ book_icon }}<label class="eln-posts-sr-only" for="eln-posts-notebook">{{ filter_label }}</label><select id="eln-posts-notebook" name="notebook"><option value="0">{{ all_label }} · {{ notebook_count }}</option>{% for tid, name in notebooks %}<option value="{{ tid }}"{% if tid == selected %} selected{% endif %}>{{ name }}</option>{% endfor %}</select></div>
          <label class="eln-posts-sr-only" for="eln-posts-sort">{{ sort_label }}</label><select id="eln-posts-sort" class="eln-posts-mobile-sort" name="sort">{% for key, name in sorts %}<option value="{{ key }}"{% if key == sort %} selected{% endif %}>{{ name }}</option>{% endfor %}</select>
          <input type="hidden" name="direction" value="{{ direction }}">
          <a class="eln-posts-icon-button eln-posts-mobile-direction" href="{{ reverse_url }}" title="{{ reverse_label }}" aria-label="{{ reverse_label }}">{{ direction_icon }}</a>
          <button class="eln-posts-icon-button eln-posts-apply" type="submit" title="{{ apply_label }}" aria-label="{{ apply_label }}">{{ filter_icon }}</button>
        </form>
        <div class="eln-posts-actions"><a class="eln-posts-icon-button" href="{{ forum_url }}" title="{{ browse_label }}" aria-label="{{ browse_label }}">{{ browse_icon }}</a>{% if can_add %}<a class="eln-posts-icon-button eln-posts-add" href="{{ add_url }}" title="{{ add_label }}" aria-label="{{ add_label }}">{{ add_icon }}</a>{% endif %}</div>
      </div>',
      '#context' => [
        'list_url' => $url([])->toString(), 'selected' => $selected, 'notebooks' => $term_names, 'notebook_count' => count($term_names),
        'all_label' => $this->t('All notebooks'), 'filter_label' => $this->t('Filter by notebook'),
        'sort_label' => $this->t('Sort posts'), 'sorts' => $labels, 'sort' => $sort, 'direction' => $direction,
        'reverse_url' => $url(array_replace($params, ['direction' => $direction === 'asc' ? 'desc' : 'asc']))->toString(),
        'reverse_label' => $direction === 'asc' ? $this->t('Switch to descending order') : $this->t('Switch to ascending order'),
        'direction_icon' => self::icon($direction === 'asc' ? 'up' : 'down'),
        'apply_label' => $this->t('Apply filter and sort'), 'filter_icon' => self::icon('filter'), 'book_icon' => self::icon('book'),
        'browse_label' => $this->t('Browse notebooks'), 'browse_icon' => self::icon('grid'),
        'add_label' => $this->t('New post'), 'add_icon' => self::icon('plus'),
        'forum_url' => Url::fromRoute('forum.index')->toString(),
        'add_url' => Url::fromRoute('node.add', ['node_type' => 'forum'])->toString(),
        'can_add' => $this->entityTypeManager()->getAccessControlHandler('node')->createAccess('forum', $account),
      ],
    ];
    $allowed = $selected ? (isset($term_names[$selected]) ? [$selected] : []) : array_keys($term_names);
    if (!$allowed) {
      $build['empty'] = $this->emptyState(!$term_names ? $this->t('No accessible notebooks') : $this->t('No posts in this notebook'));
      return $build;
    }
    // Join the statistics table so replies are ranked globally before paging,
    // rather than sorting only the twenty nodes on the current page.
    $query = \Drupal::database()->select('node_field_data', 'n');
    $query->join('node__taxonomy_forums', 'f', 'f.entity_id = n.nid AND f.langcode = n.langcode AND f.deleted = 0 AND f.delta = 0');
    $query->leftJoin('taxonomy_term_field_data', 't', 't.tid = f.taxonomy_forums_target_id AND t.default_langcode = 1');
    $query->leftJoin('users_field_data', 'u', 'u.uid = n.uid AND u.default_langcode = 1');
    $query->leftJoin('comment_entity_statistics', 'cs', 'cs.entity_id = n.nid AND cs.entity_type = :entity_type AND cs.field_name = :comment_field', [':entity_type' => 'node', ':comment_field' => 'comment_forum']);
    $query->addField('n', 'nid');
    $query->addExpression('COALESCE(cs.comment_count, 0)', 'reply_count');
    $query->condition('n.type', 'forum')->condition('n.status', 1)->condition('n.default_langcode', 1)
      ->condition('f.taxonomy_forums_target_id', $allowed, 'IN');
    $query->orderBy($columns[$sort], strtoupper($direction))->orderBy('n.nid', 'DESC');
    $nids = $query->extend(PagerSelectExtender::class)->element(0)->limit(20)->execute()->fetchCol();
    $rows = [];
    foreach ($node_storage->loadMultiple($nids) as $node) {
      if (!$node instanceof NodeInterface || !$node->access('view', $account)) {
        continue;
      }
      $tid = (int) ($node->get('taxonomy_forums')->target_id ?? 0);
      $notebook = Link::fromTextAndUrl($term_names[$tid], Url::fromRoute('forum.page', ['taxonomy_term' => $tid]))->toRenderable();
      $notebook['#attributes']['class'] = ['eln-posts-notebook-badge'];
      $count = $node->hasField('comment_forum') ? (int) ($node->get('comment_forum')->comment_count ?? 0) : 0;
      $rows[] = [
        ['data' => Link::fromTextAndUrl($node->getTitle(), $node->toUrl())->toRenderable(), 'class' => ['eln-posts-title']],
        ['data' => $notebook, 'data-label' => $labels['notebook']],
        ['data' => ['#plain_text' => $node->getOwner()?->getDisplayName() ?? ''], 'data-label' => $labels['author']],
        ['data' => $count, 'data-label' => $labels['replies'], 'class' => ['eln-posts-replies']],
        ['data' => ['#type' => 'html_tag', '#tag' => 'time', '#value' => \Drupal::service('date.formatter')->format($node->getChangedTime(), 'custom', 'd M Y · H:i'), '#attributes' => ['datetime' => gmdate('c', $node->getChangedTime())]], 'data-label' => $labels['updated']],
      ];
    }
    if (!$rows) {
      $build['empty'] = $this->emptyState($this->t('No posts in this notebook'));
      return $build;
    }
    $headers = [];
    foreach ($labels as $key => $label) {
      $active = $sort === $key;
      $next = $active ? ($direction === 'asc' ? 'desc' : 'asc') : (in_array($key, ['replies', 'updated'], TRUE) ? 'desc' : 'asc');
      $text = Markup::create(self::icon($icons[$key]) . '<span>' . Html::escape((string) $label) . '</span><span class="eln-posts-sort-indicator">' . self::icon($active ? ($direction === 'asc' ? 'up' : 'down') : 'sort') . '</span>');
      $link = Link::fromTextAndUrl($text, $url(['notebook' => $selected, 'sort' => $key, 'direction' => $next]))->toRenderable();
      $link['#attributes'] = ['title' => $this->t('Sort by @column: @direction', ['@column' => $label, '@direction' => $next === 'asc' ? $this->t('ascending') : $this->t('descending')])];
      $headers[] = ['data' => $link, 'aria-sort' => $active ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none'];
    }
    $build['table'] = ['#type' => 'table', '#header' => $headers, '#rows' => $rows, '#attributes' => ['class' => ['eln-recent-posts-table']]];
    $build['pager'] = ['#type' => 'pager'];
    return $build;
  }

  private function emptyState($message): array {
    return ['#type' => 'container', '#attributes' => ['class' => ['eln-posts-empty']], 'icon' => ['#markup' => self::icon('book')], 'message' => ['#plain_text' => $message]];
  }

  private static function icon(string $name): Markup {
    $paths = [
      'post' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8ZM14 2v6h6M8 13h8M8 17h5"/>',
      'book' => '<path d="M4 3h14a2 2 0 0 1 2 2v16H6a2 2 0 0 1-2-2V3ZM4 17h16M8 7h8M8 11h5"/>',
      'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
      'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
      'replies' => '<path d="M21 11a9 9 0 0 1-9 9H4l-3 2 2-6a9 9 0 1 1 18-5ZM7 9h10M7 13h6"/>',
      'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
      'plus' => '<path d="M12 5v14M5 12h14"/>',
      'filter' => '<path d="M3 4h18l-7 8v7l-4 2v-9Z"/>',
      'up' => '<path d="m6 13 6-6 6 6M12 7v14"/>',
      'down' => '<path d="m6 11 6 6 6-6M12 3v14"/>',
      'sort' => '<path d="m8 9 4-4 4 4M8 15l4 4 4-4"/>',
    ];
    return Markup::create('<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>');
  }

}
