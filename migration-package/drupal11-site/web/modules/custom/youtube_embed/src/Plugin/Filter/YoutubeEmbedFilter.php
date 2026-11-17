<?php

namespace Drupal\youtube_embed\Plugin\Filter;

use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Provides a filter to convert YouTube URLs to embedded videos.
 *
 * @Filter(
 *   id = "youtube_embed_filter",
 *   title = @Translation("YouTube Auto Embed"),
 *   description = @Translation("Converts YouTube URLs to embedded video players."),
 *   type = Drupal\filter\Plugin\FilterInterface::TYPE_TRANSFORM_IRREVERSIBLE,
 *   weight = 10
 * )
 */
class YoutubeEmbedFilter extends FilterBase {

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode) {
    $width = $this->settings['width'] ?? 560;
    $height = $this->settings['height'] ?? 315;

    // First, convert anchor tags with YouTube links to embeds
    // Pattern: <a href="youtube_url">...</a>
    $anchor_patterns = [
      // <a href="youtube.com/watch?v=VIDEO_ID">...</a>
      '/<a[^>]+href=["\']https?:\/\/(?:www\.)?youtube\.com\/watch\?(?:[^"\']*&)?v=([a-zA-Z0-9_-]{11})[^"\']*["\'][^>]*>.*?<\/a>/is',
      // <a href="youtu.be/VIDEO_ID">...</a>
      '/<a[^>]+href=["\']https?:\/\/youtu\.be\/([a-zA-Z0-9_-]{11})[^"\']*["\'][^>]*>.*?<\/a>/is',
    ];

    foreach ($anchor_patterns as $pattern) {
      $text = preg_replace_callback($pattern, function ($matches) use ($width, $height) {
        $video_id = $matches[1];
        return $this->buildEmbed($video_id, $width, $height);
      }, $text);
    }

    // Then, convert standalone YouTube URLs (not in iframes)
    $standalone_patterns = [
      // youtube.com/watch?v=VIDEO_ID
      '/(?<!src=["\'])https?:\/\/(?:www\.)?youtube\.com\/watch\?(?:[^"\'\s<>]*&)?v=([a-zA-Z0-9_-]{11})(?:[^"\'\s<>]*)?(?![^<]*<\/iframe>)/i',
      // youtu.be/VIDEO_ID
      '/(?<!src=["\'])https?:\/\/youtu\.be\/([a-zA-Z0-9_-]{11})(?:\?[^"\'\s<>]*)?(?![^<]*<\/iframe>)/i',
    ];

    foreach ($standalone_patterns as $pattern) {
      $text = preg_replace_callback($pattern, function ($matches) use ($width, $height) {
        $video_id = $matches[1];
        return $this->buildEmbed($video_id, $width, $height);
      }, $text);
    }

    return new FilterProcessResult($text);
  }

  /**
   * Build the YouTube embed iframe.
   */
  protected function buildEmbed($video_id, $width, $height) {
    // Sanitize video ID
    $video_id = preg_replace('/[^a-zA-Z0-9_-]/', '', $video_id);
    
    return sprintf(
      '<div class="youtube-embed-container" style="margin:1em 0;">' .
      '<iframe src="https://www.youtube.com/embed/%s" ' .
      'width="%d" height="%d" ' .
      'style="max-width:100%%; border:none;" ' .
      'frameborder="0" ' .
      'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" ' .
      'allowfullscreen></iframe></div>',
      $video_id,
      $width,
      $height
    );
  }

  /**
   * {@inheritdoc}
   */
  public function settingsForm(array $form, FormStateInterface $form_state) {
    $form['width'] = [
      '#type' => 'number',
      '#title' => $this->t('Default width'),
      '#default_value' => $this->settings['width'] ?? 560,
      '#min' => 200,
      '#max' => 1920,
    ];
    $form['height'] = [
      '#type' => 'number',
      '#title' => $this->t('Default height'),
      '#default_value' => $this->settings['height'] ?? 315,
      '#min' => 100,
      '#max' => 1080,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function tips($long = FALSE) {
    if ($long) {
      return $this->t('YouTube URLs are automatically converted to embedded video players. Supported formats: youtube.com/watch?v=VIDEO_ID, youtu.be/VIDEO_ID');
    }
    return $this->t('YouTube URLs are automatically embedded.');
  }

}
