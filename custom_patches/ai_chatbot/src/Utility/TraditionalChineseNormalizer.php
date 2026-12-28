<?php

declare(strict_types=1);

namespace Drupal\ai_chatbot\Utility;

/**
 * Normalizes Simplified Chinese prose into Taiwan Traditional Chinese.
 *
 * Preserves fenced code blocks (such as ```plotly JSON specs), inline code,
 * Markdown link targets, and URLs verbatim while converting natural-language
 * prose and Mainland IT vocabulary when the active UI language is zh-hant.
 */
final class TraditionalChineseNormalizer {

  /**
   * Unambiguous Taiwan IT and UI terminology replacements.
   *
   * Intentionally excludes scientific/neutral terms such as 數據 or 質量.
   *
   * @var array<string, string>
   */
  private const TERM_MAP = [
    '程序員' => '程式設計師',
    '數據庫' => '資料庫',
    '服務器' => '伺服器',
    '文件夾' => '資料夾',
    '軟件' => '軟體',
    '硬件' => '硬體',
    '信息' => '資訊',
    '網絡' => '網路',
    '默認' => '預設',
    '視頻' => '影片',
    '音頻' => '音訊',
    '鏈接' => '連結',
    '代碼' => '程式碼',
    '算法' => '演算法',
    '界面' => '介面',
    '兼容' => '相容',
    '調試' => '除錯',
    '鼠標' => '滑鼠',
    '光標' => '游標',
    '緩存' => '快取',
    '插件' => '外掛',
    '賬號' => '帳號',
    '賬戶' => '帳戶',
    '菜單' => '選單',
    '窗口' => '視窗',
    '屏幕' => '螢幕',
    '打印' => '列印',
    '聯繫' => '聯絡',
    '通過' => '透過',
    '創建' => '建立',
    '反饋' => '回饋',
  ];

  /**
   * Normalizes Simplified Chinese prose into Taiwan Traditional Chinese.
   */
  public static function normalize(string $text): string {
    if ($text === '') {
      return $text;
    }

    static $transliterator = FALSE;
    if ($transliterator === FALSE) {
      $transliterator = class_exists(\Transliterator::class)
        ? \Transliterator::create('Simplified-Traditional')
        : NULL;
    }

    $parts = preg_split(
      '/(```[\s\S]*?(?:```|$)|`[^`\r\n]+`|\]\([^\s\)]+\)|https?:\/\/[^\s<>()]+)/u',
      $text,
      -1,
      PREG_SPLIT_DELIM_CAPTURE
    );
    if (!is_array($parts)) {
      $parts = [$text];
    }

    foreach ($parts as $index => $part) {
      // Only convert prose segments (even indices); preserve captured code/URLs.
      if ($index % 2 !== 0 || $part === '') {
        continue;
      }
      if ($transliterator instanceof \Transliterator) {
        $part = $transliterator->transliterate($part) ?? $part;
      }
      $parts[$index] = strtr($part, self::TERM_MAP);
    }

    return implode('', $parts);
  }

  /**
   * Normalizes text only when the active/requested UI language is zh-hant.
   */
  public static function normalizeIfZhHant(string $text, ?string $langcode = NULL): string {
    if ($text === '') {
      return $text;
    }
    $lang = ($langcode !== NULL && $langcode !== '')
      ? $langcode
      : \Drupal::languageManager()->getCurrentLanguage()->getId();

    return $lang === 'zh-hant' ? self::normalize($text) : $text;
  }

}
