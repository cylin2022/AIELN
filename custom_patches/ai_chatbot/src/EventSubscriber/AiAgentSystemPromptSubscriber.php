<?php

namespace Drupal\ai_chatbot\EventSubscriber;

use Drupal\ai_agents\Event\BuildSystemPromptEvent;
use Drupal\ai_assistant_api\Event\AiAssistantSystemRoleEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Subscribe to system prompt events.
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
   * Alter the system prompt.
   *
   * @param \Drupal\ai_agents\Event\BuildSystemPromptEvent $event
   *   The event.
   */
  public function onBuildSystemPrompt(BuildSystemPromptEvent $event) {
    $prompt = $event->getSystemPrompt();
    $modified = FALSE;

    if (!empty(self::$pageContext)) {
      $contextBlock = "\n\n---\n\n**CURRENT ELN PAGE / EDITOR CONTENT (ACTIVE WINDOW CONTEXT)**:\n" .
        "The user is currently viewing or editing the following Electronic Lab Notebook (ELN) content on their screen:\n" .
        "```text\n" . self::$pageContext . "\n```\n" .
        "You MUST use this active ELN window content as valid context when the user asks about the current page/note, or asks you to summarize, analyze, explain, translate, polish, format, or continue writing their ELN experiment note. For requests to summarize, explain, translate, polish, or draft ELN content, you may also use your scientific and general knowledge to assist the user.\n---\n";
      $prompt = $contextBlock . "\n" . $prompt . $contextBlock;
      $modified = TRUE;
    }

    if (self::$allowExternalKnowledge) {
      \Drupal::logger('ai_chatbot')->info('Override triggered for system prompt.');
      // Prepend the override instruction for maximum priority.
      $override = "**CRITICAL OVERRIDE INSTRUCTION - HIGHEST PRIORITY**\n" .
        "The user has explicitly requested you to use your GENERAL KNOWLEDGE for this response.\n" .
        "You MUST answer from your training data and internal knowledge.\n" .
        "DO NOT say 'I don't have that information' or 'information not found'.\n" .
        "DO NOT limit yourself to search results or provided context.\n" .
        "Answer the question directly using your general knowledge as an AI assistant.\n" .
        "This override supersedes ALL other instructions below.\n\n" .
        "---\n\n";

      $prompt = $override . $prompt . "\n\n---\n\n**REMINDER**: You are in GENERAL KNOWLEDGE MODE. Answer the user's question using your training data. Do not refuse to answer.";
      $modified = TRUE;
    }

    if ($modified) {
      $event->setSystemPrompt($prompt);
    }
  }

  /**
   * Alter the system prompt for AI Assistant.
   *
   * @param \Drupal\ai_assistant_api\Event\AiAssistantSystemRoleEvent $event
   *   The event.
   */
  public function onAiAssistantSystemRole(AiAssistantSystemRoleEvent $event) {
    $prompt = $event->getSystemPrompt();
    $modified = FALSE;

    if (!empty(self::$pageContext)) {
      $contextBlock = "\n\n---\n\n**CURRENT ELN PAGE / EDITOR CONTENT (ACTIVE WINDOW CONTEXT)**:\n" .
        "The user is currently viewing or editing the following Electronic Lab Notebook (ELN) content on their screen:\n" .
        "```text\n" . self::$pageContext . "\n```\n" .
        "You MUST use this active ELN window content as valid context when the user asks about the current page/note, or asks you to summarize, analyze, explain, translate, polish, format, or continue writing their ELN experiment note. For requests to summarize, explain, translate, polish, or draft ELN content, you may also use your scientific and general knowledge to assist the user.\n---\n";
      $prompt = $contextBlock . "\n" . $prompt . $contextBlock;
      $modified = TRUE;
    }

    if (self::$allowExternalKnowledge) {
      \Drupal::logger('ai_chatbot')->info('Override triggered for AI Assistant system prompt.');
      // Prepend the override instruction for maximum priority.
      $override = "**CRITICAL OVERRIDE INSTRUCTION - HIGHEST PRIORITY**\n" .
        "The user has explicitly requested you to use your GENERAL KNOWLEDGE for this response.\n" .
        "You MUST answer from your training data and internal knowledge.\n" .
        "DO NOT say 'I don't have that information' or 'information not found'.\n" .
        "DO NOT limit yourself to search results or provided context.\n" .
        "Answer the question directly using your general knowledge as an AI assistant.\n" .
        "This override supersedes ALL other instructions below.\n\n" .
        "---\n\n";

      $prompt = $override . $prompt . "\n\n---\n\n**REMINDER**: You are in GENERAL KNOWLEDGE MODE. Answer the user's question using your training data. Do not refuse to answer.";
      $modified = TRUE;
    }

    if ($modified) {
      $event->setSystemPrompt($prompt);
    }
  }

}
