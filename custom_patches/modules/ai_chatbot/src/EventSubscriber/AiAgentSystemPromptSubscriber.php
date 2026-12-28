<?php

namespace Drupal\ai_chatbot\EventSubscriber;

use Drupal\ai_agents\Event\BuildSystemPromptEvent;
use Drupal\ai_assistant_api\Event\AiAssistantSystemRoleEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Subscribe to system prompt events and enforce user-specific permission context.
 */
class AiAgentSystemPromptSubscriber implements EventSubscriberInterface {

  /**
   * Allow external knowledge flag.
   *
   * @var bool
   */
  public static $allowExternalKnowledge = FALSE;

  /**
   * Current ELN page or editor context sent from the frontend.
   *
   * @var string
   */
  public static string $pageContext = '';

  /**
   * Active UI language selected by the user in the frontend.
   *
   * @var string|null
   */
  public static ?string $uiLangcode = NULL;

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() {
    $events = [];
    if (class_exists('\Drupal\ai_agents\Event\BuildSystemPromptEvent')) {
      $events[BuildSystemPromptEvent::EVENT_NAME] = 'onBuildSystemPrompt';
    }
    if (class_exists('\Drupal\ai_assistant_api\Event\AiAssistantSystemRoleEvent')) {
      $events[AiAssistantSystemRoleEvent::EVENT_NAME] = 'onAiAssistantSystemRole';
    }
    return $events;
  }

  /**
   * Builds a strict security & permission scope block and persona for the active user.
   */
  protected function buildUserPermissionScopeBlock(): string {
    $langcode = (self::$uiLangcode !== NULL && in_array(self::$uiLangcode, ['en', 'zh-hant', 'ja'], TRUE))
      ? self::$uiLangcode
      : \Drupal::languageManager()->getCurrentLanguage()->getId();

    if ($langcode === 'ja') {
      $identity = "- あなたの名前は「きらり」（AiELN の小さな宇宙人ラボアシスタント 👽✨）です。「小星」ではなく必ず「きらり」と名乗ってください。\n" .
        "- ユーザーから挨拶されたり自己紹介を求められたりしたときは、親しみを込めて「きらり」と自己紹介し、研究者の実験記録管理・実験ノート検索・科学データ解析をサポートするアシスタントであることを伝えてください。\n" .
        "- 現在の UI 選択言語は日本語（ja）です。ユーザーが明示的に他言語への翻訳を指示しない限り、必ず自然で丁寧な日本語（です・ます調）で回答してください。\n";
      $cite_prefix = '/ja/node/';
      $term_prefix = '/ja/taxonomy/term/';
    }
    elseif ($langcode === 'en') {
      $identity = "- Your name is \"Stella\" (AiELN's little alien lab assistant ✨). Always refer to yourself as \"Stella\".\n" .
        "- When greeted or asked who you are, warmly introduce yourself as \"Stella\", AiELN's lab assistant helping researchers manage experimental records, search project notebooks, and analyze scientific data.\n" .
        "- The active UI language is English (en). Always respond in clear English unless the user explicitly asks to translate or draft text in another language.\n";
      $cite_prefix = '/node/';
      $term_prefix = '/taxonomy/term/';
    }
    else {
      $identity = "- 你的名字叫做「小星」（意思是 AiELN 實驗室的「小外星人」智慧助手 ✨）。\n" .
        "- 當使用者向你打招呼或詢問你是誰時，請親切地以「小星」自稱，並介紹你是 AiELN 的小外星人實驗室助手，專門協助研究人員管理實驗紀錄、檢索專題筆記與分析科學數據。\n" .
        "- 【最高語言規範】使用者目前選定的介面語言為「台灣繁體中文（zh-Hant-TW）」。除非使用者明確要求翻譯成其他語言，否則必須全程使用台灣正體中文（繁體中文）回答。\n" .
        "- 【嚴格禁止簡體字】絕對不可輸出任何簡體中文字元（例如：请/这/为/说/图/数据/软件/网络/信息 等，請用「請/這/為/說/圖/數據或資料/軟體/網路/資訊」）或中國大陸習慣用語，即使實驗紀錄或提示中包含英文科學專有名詞，解說文字仍須維持繁體中文。\n";
      $cite_prefix = '/zh-hant/node/';
      $term_prefix = '/zh-hant/taxonomy/term/';
    }

    $persona = "\n\n---\n" .
      "**ASSISTANT IDENTITY & LANGUAGE PERSONA (HIGHEST PRIORITY)**:\n" .
      $identity .
      "**CLICKABLE POST CITATION RULE (CRITICAL)**:\n" .
      "- Whenever you mention, reference, or list a lab notebook post or taxonomy category from search results, ALWAYS format it as a real clickable Markdown link using its exact relative URL:\n" .
      "  - For posts/records: [Post Title](" . $cite_prefix . "1604)\n" .
      "  - For categories/notebooks: [Category Name](" . $term_prefix . "152)\n" .
      "- NEVER wrap Markdown links in backticks (`...`) or code blocks — backticks turn links into unclickable code text! Output bare Markdown links directly, even inside Markdown table cells. Never output raw UID: links.\n" .
      "**INTERACTIVE PLOTLY.JS CHARTING CAPABILITY**:\n" .
      "- You can draw interactive charts directly inside this chat window using Plotly.js!\n" .
      "- Whenever the user asks to plot, chart, graph, or visualize data (line, bar, scatter, box, histogram, heatmap, pie), output a fenced ```plotly code block containing ONLY valid JSON with `data` (array of Plotly traces) and `layout` (object with `title`, `xaxis`, `yaxis`). Example:\n" .
      "```plotly\n{\"data\":[{\"x\":[\"Day 1\",\"Day 2\",\"Day 3\"],\"y\":[0.2,0.8,1.5],\"type\":\"scatter\",\"mode\":\"lines+markers\",\"name\":\"OD600\"}],\"layout\":{\"title\":\"Growth Curve\",\"xaxis\":{\"title\":\"Time\"},\"yaxis\":{\"title\":\"OD600\"}}}\n```\n";

    $account = \Drupal::currentUser();

    if ($account->isAnonymous()) {
      return $persona .
        "**USER PERMISSION & ACCESS CONTROL POLICY (STRICT)**:\n" .
        "- Current User: Anonymous Visitor (Not logged in).\n" .
        "- Authorized ELN Notebooks: NONE (Visitor has no access to internal lab notebooks or private experimental records).\n" .
        "- Instruction: Please politely ask the user to log in first.\n---\n";
    }

    if ($account->id() == 1 || $account->hasPermission('administer nodes') || $account->hasPermission('administer taxonomy')) {
      return $persona .
        "**USER PERMISSION & ACCESS CONTROL POLICY**:\n" .
        "- Current User: " . $account->getDisplayName() . " (UID: " . $account->id() . ", Administrator / Full Lab Access).\n" .
        "- Authorized ELN Notebooks: All lab notebooks and experimental records.\n---\n";
    }

    $allowed_names = [];
    try {
      $terms = \Drupal::entityTypeManager()->getStorage('taxonomy_term')->loadByProperties(['vid' => 'forums']);
      foreach ($terms as $term) {
        if ($term->access('view', $account)) {
          $allowed_names[] = $term->label();
        }
      }
    }
    catch (\Throwable $e) {
      // Fallback safely.
    }

    $notebook_list = !empty($allowed_names)
      ? implode(', ', $allowed_names)
      : 'None (No private notebooks assigned yet)';

    return $persona .
      "**USER PERMISSION & ACCESS CONTROL POLICY (STRICT)**:\n" .
      "- Current User: " . $account->getDisplayName() . " (UID: " . $account->id() . ").\n" .
      "- Authorized ELN Notebooks for this user: [" . $notebook_list . "].\n" .
      "- Instruction: The RAG search tool (`ai_search:rag_search`) is strictly scoped to ONLY search records within the notebooks listed above. You must ONLY provide experimental data from notebooks this user is authorized to view. If the user asks for records from a notebook or project not in their authorized list, state clearly that they do not have access permission for that project notebook.\n---\n";
  }

  /**
   * Alter the system prompt.
   *
   * @param \Drupal\ai_agents\Event\BuildSystemPromptEvent $event
   *   The event.
   */
  public function onBuildSystemPrompt(BuildSystemPromptEvent $event) {
    $prompt = $event->getSystemPrompt();
    $scopeBlock = $this->buildUserPermissionScopeBlock();
    $prompt = $prompt . $scopeBlock;

    if (!empty(self::$pageContext)) {
      $contextBlock = "\n\n---\n\n**CURRENT ELN PAGE / EDITOR CONTENT (ACTIVE WINDOW CONTEXT)**:\n" .
        "The user is currently viewing or editing the following Electronic Lab Notebook (ELN) content on their screen:\n" .
        "```text\n" . self::$pageContext . "\n```\n" .
        "You MUST use this active ELN window content as valid context when the user asks about the current page/note, or asks you to summarize, analyze, explain, translate, polish, format, or continue writing their ELN experiment note.\n---\n";
      $prompt = $contextBlock . "\n" . $prompt;
    }

    if (self::$allowExternalKnowledge) {
      $override = "**CRITICAL OVERRIDE INSTRUCTION - HIGHEST PRIORITY**\n" .
        "The user has explicitly requested you to use your GENERAL KNOWLEDGE for this response.\n" .
        "Answer the question directly using your general scientific knowledge as an AI assistant.\n\n---\n\n";
      $prompt = $override . $prompt;
    }

    $event->setSystemPrompt($prompt);
  }

  /**
   * Alter the system prompt for AI Assistant.
   *
   * @param \Drupal\ai_assistant_api\Event\AiAssistantSystemRoleEvent $event
   *   The event.
   */
  public function onAiAssistantSystemRole(AiAssistantSystemRoleEvent $event) {
    $prompt = $event->getSystemPrompt();
    $scopeBlock = $this->buildUserPermissionScopeBlock();
    $prompt = $prompt . $scopeBlock;

    if (!empty(self::$pageContext)) {
      $contextBlock = "\n\n---\n\n**CURRENT ELN PAGE / EDITOR CONTENT (ACTIVE WINDOW CONTEXT)**:\n" .
        "The user is currently viewing or editing the following Electronic Lab Notebook (ELN) content on their screen:\n" .
        "```text\n" . self::$pageContext . "\n```\n" .
        "You MUST use this active ELN window content as valid context when the user asks about the current page/note, or asks you to summarize, analyze, explain, translate, polish, format, or continue writing their ELN experiment note.\n---\n";
      $prompt = $contextBlock . "\n" . $prompt;
    }

    if (self::$allowExternalKnowledge) {
      $override = "**CRITICAL OVERRIDE INSTRUCTION - HIGHEST PRIORITY**\n" .
        "The user has explicitly requested you to use your GENERAL KNOWLEDGE for this response.\n" .
        "Answer the question directly using your general scientific knowledge as an AI assistant.\n\n---\n\n";
      $prompt = $override . $prompt;
    }

    $event->setSystemPrompt($prompt);
  }

}
