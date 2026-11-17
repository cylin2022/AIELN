<?php

namespace Drupal\card_view\Plugin\views\style;

use Drupal\core\form\FormStateInterface;
use Drupal\views\Plugin\views\style\StylePluginBase;

/**
 * Card Grid style plugin.
 *
 * @ViewsStyle(
 *   id = "card_grid",
 *   title = @Translation("Card Grid"),
 *   help = @Translation("Displays content in a NotebookLM-style card grid."),
 *   theme = "views_view_card_grid",
 *   display_types = {"normal"}
 * )
 */
class CardGrid extends StylePluginBase {

  /**
   * {@inheritdoc}
   */
  protected $usesRowPlugin = TRUE;

  /**
   * {@inheritdoc}
   */
  protected $usesRowClass = TRUE;

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();
    $options['columns'] = ['default' => 'auto'];
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    parent::buildOptionsForm($form, $form_state);
    
    $form['columns'] = [
      '#type' => 'select',
      '#title' => $this->t('Columns'),
      '#options' => [
        'auto' => $this->t('Auto (responsive)'),
        '2' => '2',
        '3' => '3',
        '4' => '4',
        '5' => '5',
      ],
      '#default_value' => $this->options['columns'],
      '#description' => $this->t('Number of columns in the grid.'),
    ];
  }

}
