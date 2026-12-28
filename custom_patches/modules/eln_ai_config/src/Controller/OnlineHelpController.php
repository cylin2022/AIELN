<?php

declare(strict_types=1);

namespace Drupal\eln_ai_config\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;

/**
 * Concise trilingual quick-start help page (/help) for logged-in lab members.
 */
class OnlineHelpController extends ControllerBase {

  /**
   * Renders the Online Help quick guide tailored to the active UI language.
   */
  public function guide(): array {
    $lang = $this->languageManager()->getCurrentLanguage()->getId();

    $forum_url = Url::fromRoute('forum.index')->toString();
    $add_post_url = Url::fromRoute('node.add', ['node_type' => 'forum'])->toString();
    $recent_url = Url::fromRoute('eln_ai_config.recent_posts')->toString();
    $bookmarks_url = Url::fromUserInput('/bookmarks')->toString();
    $messages_url = Url::fromUserInput('/private-messages')->toString();
    $profile_url = Url::fromRoute('user.page')->toString();

    $copy = $this->getLocalizedCopy($lang, [
      'forum' => $forum_url,
      'add_post' => $add_post_url,
      'recent' => $recent_url,
      'bookmarks' => $bookmarks_url,
      'messages' => $messages_url,
      'profile' => $profile_url,
    ]);

    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['eln-online-help']],
      '#attached' => ['library' => ['eln_ai_config/online_help']],
      '#cache' => [
        'contexts' => ['languages:language_interface'],
      ],
      'content' => [
        '#type' => 'inline_template',
        '#template' => '
          <section class="eln-help-hero">
            <div class="eln-help-hero-text">
              <h2>{{ hero_title }}</h2>
              <p>{{ hero_subtitle }}</p>
            </div>
            <div class="eln-help-quick-actions">
              <a class="eln-help-btn" href="{{ add_post_url }}">{{ plus_icon }}<span>{{ cta_new_note }}</span></a>
              <a class="eln-help-btn" href="{{ forum_url }}">{{ book_icon }}<span>{{ cta_notebooks }}</span></a>
              <a class="eln-help-btn" href="{{ recent_url }}">{{ clock_icon }}<span>{{ cta_recent }}</span></a>
            </div>
          </section>

          <div class="eln-help-grid">
            {% for section in sections %}
              <article class="eln-help-card">
                <div class="eln-help-card-head">
                  <span class="eln-help-badge" aria-hidden="true">{{ section.icon }}</span>
                  <h3>{{ section.title }}</h3>
                </div>
                <ul class="eln-help-list">
                  {% for item in section.items %}
                    <li><strong>{{ item.lead }}</strong>{{ item.body }}</li>
                  {% endfor %}
                </ul>
                {% if section.links %}
                  <div class="eln-help-card-links">
                    {% for link in section.links %}
                      <a class="eln-help-chip-link" href="{{ link.url }}">{{ link.label }} →</a>
                    {% endfor %}
                  </div>
                {% endif %}
              </article>
            {% endfor %}
          </div>
        ',
        '#context' => $copy + [
          'add_post_url' => $add_post_url,
          'forum_url' => $forum_url,
          'recent_url' => $recent_url,
          'plus_icon' => self::icon('plus'),
          'book_icon' => self::icon('book'),
          'clock_icon' => self::icon('clock'),
        ],
      ],
    ];
  }

  /**
   * Returns a safe static inline SVG icon for quick-action buttons.
   */
  private static function icon(string $name): Markup {
    $paths = [
      'plus' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
      'book' => '<path d="M2 4h6a4 4 0 0 1 4 4v13a3 3 0 0 0-3-3H2z"/><path d="M22 4h-6a4 4 0 0 0-4 4v13a3 3 0 0 1 3-3h7z"/>',
      'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    ];
    $inner = $paths[$name] ?? '';
    return Markup::create('<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>');
  }

  /**
   * Returns the 4 core onboarding topics localized for ja, zh-hant, and en.
   */
  private function getLocalizedCopy(string $lang, array $urls): array {
    if ($lang === 'ja') {
      return [
        'hero_title' => 'AiELN クイック利用ガイド',
        'hero_subtitle' => 'はじめての基本設定から、実験記録の投稿・返信、AI「きらり」を活用した執筆支援、メンバー共有までの手順をまとめています。',
        'cta_new_note' => '実験記録を作成',
        'cta_notebooks' => '実験ノート一覧',
        'cta_recent' => '最近の投稿',
        'sections' => [
          [
            'icon' => '🧭',
            'title' => '1. はじめての方へ（基本ナビゲーション）',
            'items' => [
              ['lead' => '言語切替とマイページ：', 'body' => '画面右上の言語ボタン（EN／繁體中文／日本語）から表示言語を即座に切り替えられます。「マイページ」ではアバター画像やパスワードを変更できます。'],
              ['lead' => '実験ノートの探し方：', 'body' => '上部メニューの「実験ノート」から権限のあるプロジェクト別ノートを開き、右上の「表示形式」でカード／テーブル表示を切り替えられます。「最近の投稿」では最新活動を一覧できます。'],
              ['lead' => 'ブックマーク整理：', 'body' => '重要なプロトコルや実験記録の右上にある丸い「ブックマーク」アイコンを押すと保存され、上部の「ブックマーク」からフォルダ別に管理できます。'],
            ],
            'links' => [
              ['label' => '実験ノート', 'url' => $urls['forum']],
              ['label' => 'ブックマーク', 'url' => $urls['bookmarks']],
              ['label' => 'マイページ', 'url' => $urls['profile']],
            ],
          ],
          [
            'icon' => '✍️',
            'title' => '2. 実験記録の投稿と返信方法',
            'items' => [
              ['lead' => '新規投稿の手順：', 'body' => '実験ノート内の「＋」ボタン（または「実験記録を作成」）を押し、対象の実験ノートを選択してタイトルと本文を入力します。画像やデータファイルはエディターへそのままドラッグ＆ドロップで挿入でき、マイクボタンから音声入力（日／EN／繁）も利用できます。'],
              ['lead' => '記録への返信・議論：', 'body' => '各実験記録の右上にある丸い「↩️ 返信」アイコン（またはコメント横の返信アイコン）を押すと、観察結果の追記やディスカッションを返信できます。'],
              ['lead' => '編集・改訂履歴・PDF：', 'body' => '投稿後も右上の丸いアイコンから編集（✏️）、改訂履歴の確認（🕒）、PDF 出力・印刷が行えます。'],
            ],
            'links' => [
              ['label' => '実験記録を作成', 'url' => $urls['add_post']],
              ['label' => '最近の投稿', 'url' => $urls['recent']],
            ],
          ],
          [
            'icon' => '✨',
            'title' => '3. AI「きらり」との対話・記事作成と返信への活用',
            'items' => [
              ['lead' => 'きらりとの対話・ページ連携：', 'body' => '画面右下の「きらり」アイコンを押して開きます（タイトルバーやアイコンはドラッグで移動可能）。「このページを連携」をオンにするか本文を選択して質問すると、閲覧中の記録を踏まえた要約・実験解析・CSV 統計解析を行えます。'],
              ['lead' => '記事の新規作成・編集に活用：', 'body' => '記録の作成・編集画面できらりを開き、「この実験条件からプロトコル案を作成して」「考察を整理して」と依頼します。回答が出たら「📥 エディターに挿入」を押すだけで、本文エディター（グラフ画像含む）へ直接挿入されます。'],
              ['lead' => '返信コメントの作成に活用：', 'body' => '投稿を読みながらきらりに確認事項や返信案を作成させ、「↩️ 返信」エディターを開いて「📥 エディターに挿入」を押すと、返信欄へそのまま反映して素早く投稿できます。'],
            ],
            'links' => [],
          ],
          [
            'icon' => '🔗',
            'title' => '4. 実験記録の共有方法',
            'items' => [
              ['lead' => '共有ボタンを開く：', 'body' => '共有したい実験記録ページを開き、タイトル横の丸い「🔗 ラボメンバーに共有」アイコンをクリックします（またはページ下部の共有パネルを展開します）。'],
              ['lead' => '権限に応じた安全な送信：', 'body' => 'その実験ノートの閲覧権限を持つラボメンバーだけが候補に表示されます。送信先メンバー（複数選択可）を選び、一言メッセージを添えて送信すると、相手の「メッセージ」へ記事への直リンク付き通知が届きます。'],
            ],
            'links' => [
              ['label' => 'メッセージを確認', 'url' => $urls['messages']],
            ],
          ],
        ],
      ];
    }

    if ($lang === 'zh-hant') {
      return [
        'hero_title' => 'AiELN 快速使用說明',
        'hero_subtitle' => '帶您快速掌握新手導覽、實驗紀錄發文與回覆、利用「小星」輔助撰寫與回應，以及貼文安全分享流程。',
        'cta_new_note' => '新增實驗紀錄',
        'cta_notebooks' => '瀏覽實驗筆記本',
        'cta_recent' => '最新貼文',
        'sections' => [
          [
            'icon' => '🧭',
            'title' => '1. 新手上路',
            'items' => [
              ['lead' => '語系切換與個人設定：', 'body' => '右上角可隨時切換「EN／繁體中文／日本語」介面；點擊「個人檔案」可更換預設外星人／動物頭像或上傳個人照片與修改密碼。'],
              ['lead' => '瀏覽實驗筆記本：', 'body' => '由上方「實驗筆記本」進入您有權限的專案筆記本，可於右上角切換「卡片／表格」檢視；或點選「最新貼文」掌握團隊最新實驗動態。'],
              ['lead' => '收藏常用書籤：', 'body' => '在任何筆記或紀錄右上角點擊圓形「書籤」圖示即可收藏常用 SOP，並由上方「我的書籤」建立資料夾分類管理。'],
            ],
            'links' => [
              ['label' => '實驗筆記本', 'url' => $urls['forum']],
              ['label' => '我的書籤', 'url' => $urls['bookmarks']],
              ['label' => '個人檔案', 'url' => $urls['profile']],
            ],
          ],
          [
            'icon' => '✍️',
            'title' => '2. 如何發文與如何回應',
            'items' => [
              ['lead' => '如何發表實驗紀錄：', 'body' => '進入實驗筆記本點擊右上角「＋」（或點選「新增實驗紀錄」），選擇所屬筆記本並輸入標題與內容。可直接將圖片或數據檔案拖曳進編輯器插入，亦可使用工具列麥克風進行「繁／EN／日」語音輸入，完成後按「發布」。'],
              ['lead' => '如何回應貼文與留言：', 'body' => '在貼文頁面右上角點擊圓形「↩️ 回覆貼文」圖示（或於特定留言旁點擊回覆圖示），即可在回覆編輯器中補充實驗觀察、插入圖表並送出討論。'],
              ['lead' => '修改與版本追蹤：', 'body' => '貼文右上角圓形按鈕列亦提供修改貼文（✏️）、檢視歷史「版本紀錄」（🕒）、下載 PDF 與列印功能。'],
            ],
            'links' => [
              ['label' => '新增實驗紀錄', 'url' => $urls['add_post']],
              ['label' => '最新貼文', 'url' => $urls['recent']],
            ],
          ],
          [
            'icon' => '✨',
            'title' => '3. 如何與小星對話，並利用小星撰寫文章與回應內容',
            'items' => [
              ['lead' => '開啟小星與連動對話：', 'body' => '點擊畫面右下角頭像開啟「小星」（長按懸浮球或拖曳視窗標題列可自由移動位置）。開啟「連動本頁」或直接在頁面上反白選取文字，即可請小星摘要重點、分析實驗、檢索歷史紀錄或執行「📊 CSV 沙盒分析」。'],
              ['lead' => '利用小星撰寫與修改文章：', 'body' => '在「新增實驗紀錄」或「修改貼文」頁面中點擊右下角開啟小星，輸入實驗條件或草稿大綱（例如：「請依這組條件整理成實驗步驟與觀察表格」），待小星回覆後點擊工具列的「📥 插入編輯器」，內容（含生成的圖表）就會直接寫入編輯器。'],
              ['lead' => '利用小星撰寫回應內容：', 'body' => '閱讀貼文時先請小星分析實驗結果或草擬探討回覆；接著點擊「↩️ 回覆貼文」開啟回覆編輯器（或滑至下方回覆欄），再點擊小星視窗的「📥 插入編輯器」，即可將草擬好的回應直接帶入並修改送出。'],
            ],
            'links' => [],
          ],
          [
            'icon' => '🔗',
            'title' => '4. 如何分享貼文',
            'items' => [
              ['lead' => '開啟貼文分享：', 'body' => '打開欲分享的實驗紀錄，點擊標題列右側的圓形「🔗 分享給實驗室成員」圖示（或展開頁面底部的分享面板）。'],
              ['lead' => '權限把關與直達連結：', 'body' => '系統只會列出「擁有該實驗筆記本瀏覽權限」的成員名單；勾選一位或多位對象並輸入簡短說明後送出，對方即可在上方「站內訊息」收到附帶該篇貼文直達連結的通知。'],
            ],
            'links' => [
              ['label' => '查看站內訊息', 'url' => $urls['messages']],
            ],
          ],
        ],
      ];
    }

    return [
      'hero_title' => 'AiELN Quick Start Guide',
      'hero_subtitle' => 'Step-by-step essentials for getting started, posting and replying, drafting records and replies with Stella, and sharing notes securely.',
      'cta_new_note' => 'Create Record',
      'cta_notebooks' => 'Experiment Notebooks',
      'cta_recent' => 'Recent Posts',
      'sections' => [
        [
          'icon' => '🧭',
          'title' => '1. Getting Started',
          'items' => [
            ['lead' => 'Language & profile: ', 'body' => 'Switch between EN, 繁體中文, and 日本語 anytime in the top-right header. Visit User Profile to pick a preset avatar, upload your photo, or update your password.'],
            ['lead' => 'Browse notebooks: ', 'body' => 'Open Experiment Notebooks (Forum) to access projects you belong to, toggle Card / Table view in the top-right corner, or check Recent Posts for the latest lab updates.'],
            ['lead' => 'Save bookmarks: ', 'body' => 'Click the circular Bookmark icon on any record or protocol to save it, then organize saved items into folders under My Bookmarks.'],
          ],
          'links' => [
            ['label' => 'Experiment Notebooks', 'url' => $urls['forum']],
            ['label' => 'My Bookmarks', 'url' => $urls['bookmarks']],
            ['label' => 'User Profile', 'url' => $urls['profile']],
          ],
        ],
        [
          'icon' => '✍️',
          'title' => '2. How to Post & Reply',
          'items' => [
            ['lead' => 'Create a record: ', 'body' => 'Click "+" inside a notebook (or Create Forum Post), select the target notebook, and write your title and notes. Drag images or data files straight into the editor, or use the microphone button for voice dictation (EN / 繁 / 日).'],
            ['lead' => 'Reply & discuss: ', 'body' => 'On any record, click the circular "↩️ Reply" icon in the top-right action bar (or beside an individual comment) to add follow-up observations, charts, or discussion replies.'],
            ['lead' => 'Edit & version history: ', 'body' => 'Use the circular action icons on a post to Edit (✏️), inspect full Version History (🕒), export PDF, or print.'],
          ],
          'links' => [
            ['label' => 'Create Record', 'url' => $urls['add_post']],
            ['label' => 'Recent Posts', 'url' => $urls['recent']],
          ],
        ],
        [
          'icon' => '✨',
          'title' => '3. Chatting with Stella & Drafting Posts or Replies',
          'items' => [
            ['lead' => 'Chat & page sync: ', 'body' => 'Click the bottom-right Stella avatar to open the assistant (drag the header or floating button anywhere). Keep "Link this page" active or highlight text on the page to summarize, analyze experiments, or run "📊 CSV sandbox analysis".'],
            ['lead' => 'Draft or edit posts with Stella: ', 'body' => 'On the Create Record or Edit Post screen, open Stella and ask her to structure your protocol, polish academic prose, or summarize results. Click "📥 Insert into editor" to insert Stella’s reply (including generated plots) directly into the editor.'],
            ['lead' => 'Write replies with Stella: ', 'body' => 'While reading a post, ask Stella to help draft troubleshooting suggestions or a discussion reply; open the "↩️ Reply" editor and click "📥 Insert into editor" to populate your reply immediately.'],
          ],
          'links' => [],
        ],
        [
          'icon' => '🔗',
          'title' => '4. How to Share Posts',
          'items' => [
            ['lead' => 'Open the Share panel: ', 'body' => 'On any experiment record, click the circular "🔗 Share to Lab Members" icon in the top-right action bar (or expand the share box below the post).'],
            ['lead' => 'Permission-safe delivery: ', 'body' => 'Only lab members who already have view access to that notebook are listed. Select one or more recipients and send a short note — they will receive a notification in Messages with a direct link to the post.'],
          ],
          'links' => [
            ['label' => 'Open Messages', 'url' => $urls['messages']],
          ],
        ],
      ],
    ];
  }

}
