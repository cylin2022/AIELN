<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Plugin\views\style;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\eln_ai_config\Ui\AlbumBrowser;
use Drupal\views\Attribute\ViewsStyle;
use Drupal\views\Plugin\views\style\StylePluginBase;

/**
 * Render permitted albums without building the old table or all photo fields.
 */
#[ViewsStyle(
  id: 'eln_album_cards',
  title: new TranslatableMarkup('AiELN album cards'),
  display_types: ['normal'],
  no_ui: TRUE,
  register_theme: FALSE,
)]
final class AlbumCards extends StylePluginBase {

  protected $usesGrouping = FALSE;

  public function evenEmpty() {
    return TRUE;
  }

  public function render() {
    return AlbumBrowser::build($this->view);
  }

}
