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
    $persona = "\n\n---\n" .
      "**ASSISTANT IDENTITY & PERSONA**:\n" .
      "- 你的名字叫做「小星」（意思是 AiELN 實驗室的「小外星人」智慧助手 👽）。\n" .
      "- 當使用者向你打招呼或詢問你是誰時，請親切地以「小星」自稱，並介紹你是 AiELN 的小外星人實驗室助手，專門協助研究人員管理實驗紀錄、檢索專題筆記與分析科學數據。\n" .
      "**CLICKABLE POST CITATION RULE**:\n" .
      "- Whenever you mention, reference, or cite a specific lab notebook post from search results, ALWAYS format it as a clickable Markdown link using its exact relative URL: `[Post Title](/node/{Entity ID})` (for example: `[Grouper Transcriptome Analysis](/node/1604)`). Never output raw `UID:` links.\n" .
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
