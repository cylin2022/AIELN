<?php

declare(strict_types=1);

namespace Drupal\ai_chatbot\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Controller\ControllerBase;
use Drupal\ai\Exception\AiBadRequestException;
use Drupal\ai\Exception\AiQuotaException;
use Drupal\ai\Exception\AiRateLimitException;
use Drupal\ai\Exception\AiRequestErrorException;
use Drupal\ai\Exception\AiSetupFailureException;
use Drupal\ai\OperationType\Chat\ChatMessage;
use Drupal\ai\OperationType\Chat\StreamedChatMessageIterator;
use Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager;
use Drupal\ai_assistant_api\AiAssistantApiRunner;
use Drupal\ai_assistant_api\Data\UserMessage;
use Drupal\ai_assistant_api\Entity\AiAssistant;
use Drupal\ai_chatbot\Service\MessagesButtons;
use Drupal\ai_chatbot\EventSubscriber\AiAgentSystemPromptSubscriber;
use Drupal\ai_chatbot\Utility\TraditionalChineseNormalizer;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Yaml\Yaml;

/**
 * Returns responses for AI Deepchat routes.
 */
class DeepChatApi extends ControllerBase {

  /**
   * All buttons available for the assistant.
   *
   * @var array
   */
  protected array $buttons = [];

  /**
   * Should show structured results.
   *
   * @var bool
   */
  protected bool $showStructuredResults = FALSE;

  /**
   * Active UI language code for this request.
   *
   * @var string
   */
  protected string $activeUiLang = '';

  /**
   * Constructs a new DeepChatApi object.
   *
   * @param \Drupal\ai_assistant_api\AiAssistantApiRunner $aiAssistantClient
   *   The AI Assistant API client.
   * @param \Drupal\ai_chatbot\Service\MessagesButtons $messagesButtons
   *   The messages buttons render service.
   * @param \Drupal\Core\Access\CsrfTokenGenerator $csrfTokenGenerator
   *   The CSRF token generator.
   * @param \Drupal\ai\Service\FunctionCalling\FunctionCallPluginManager $functionCallPluginManager
   *   The function call plugin manager.
   */
  public function __construct(
    protected AiAssistantApiRunner $aiAssistantClient,
    protected MessagesButtons $messagesButtons,
    protected CsrfTokenGenerator $csrfTokenGenerator,
    protected FunctionCallPluginManager $functionCallPluginManager,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new static(
      $container->get('ai_assistant_api.runner'),
      $container->get('ai_chatbot.buttons'),
      $container->get('csrf_token'),
      $container->get('plugin.manager.ai.function_calls'),
    );
  }

  /**
   * Handles the DeepChat API request.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The HTTP request.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
   *   The JSON or Streamed response.
   */
  public function api(Request $request): JsonResponse|StreamedResponse {
    // Get the request content and decode it.
    $content = $request->getContent();
    $data = Json::decode($content);

    // Propagate the selected UI language to the system prompt & output normalizer.
    $requested_lang = (isset($data['ui_lang']) && is_string($data['ui_lang'])) ? trim($data['ui_lang']) : '';
    $ui_lang = in_array($requested_lang, ['en', 'zh-hant', 'ja'], TRUE)
      ? $requested_lang
      : \Drupal::languageManager()->getCurrentLanguage()->getId();
    $this->activeUiLang = $ui_lang;
    AiAgentSystemPromptSubscriber::$uiLangcode = $ui_lang;

    // Retrieve the assistant_id from request payload.
    if (!isset($data['assistant_id'])) {
      // Assistant ID is required.
      return new JsonResponse(['error' => $this->t('assistant_id is required.')], 422);
    }

    // Load the AiAssistant entity.
    $assistant = $this->entityTypeManager()->getStorage('ai_assistant')->load($data['assistant_id']);

    if (!$assistant instanceof AiAssistant) {
      return new JsonResponse(['error' => $this->t('Invalid assistant ID.')], 422);
    }

    // Set the assistant in the AiAssistantApiRunner.
    $this->aiAssistantClient->setAssistant($assistant);

    if (isset($data['stream']) && $data['stream'] === 1) {
      $this->aiAssistantClient->streamedOutput(TRUE);
    }

    // Optionally, set the thread_id if provided.
    if (isset($data['thread_id']) && is_string($data['thread_id']) && preg_match('/^[a-zA-Z0-9_-]{8,64}$/', $data['thread_id'])) {
      $this->aiAssistantClient->setThreadsKey($data['thread_id']);
      $this->aiAssistantClient->setCurrentThreadsKey($data['thread_id']);
    }

    // Set the context if provided.
    if (isset($data['contexts']) && is_array($data['contexts'])) {
      $this->aiAssistantClient->setContext($data['contexts']);
    }

    if (isset($data['verbose_mode']) && $data['verbose_mode']) {
      $this->aiAssistantClient->setVerboseMode(TRUE);
    }

    // Check if 'messages' array is provided.
    if (isset($data['messages']) && is_array($data['messages'])) {
      $messages = $data['messages'];

      // Extract user messages.
      $conversation = [];
      foreach ($messages as $message) {
        if (isset($message['role'], $message['text'])) {
          $role = $message['role'];
          $text = $message['text'];
          if ($role === 'user') {
            $conversation[] = new UserMessage($text);
          }
        }
      }

      if (empty($conversation)) {
        return new JsonResponse(['error' => $this->t('No user messages provided.')], 400);
      }

      // Set the latest user message.
      $latestUserMessage = end($conversation);

      // Store the last question in session if it's not a retry command or dummy text.
      $message_text = $latestUserMessage->getMessage();

      // Extract active ELN page/editor context if provided.
      $page_context = '';
      if (!empty($data['page_context']) && is_string($data['page_context'])) {
        $page_context = trim(mb_substr($data['page_context'], 0, 12000));
      }
      elseif (!empty($data['contexts']['page_context']) && is_string($data['contexts']['page_context'])) {
        $page_context = trim(mb_substr($data['contexts']['page_context'], 0, 12000));
      }

      if ($message_text !== 'Retry with General Knowledge' && $message_text !== 'dummy_loading') {
        \Drupal::logger('ai_chatbot')->info('Stored the latest chatbot question in the user session (@characters characters).', [
          '@characters' => mb_strlen($message_text),
        ]);
        $request->getSession()->set('ai_chatbot_last_question', $message_text);
        $request->getSession()->set('ai_chatbot_page_context', $page_context);
      }
      elseif (empty($page_context)) {
        $page_context = (string) $request->getSession()->get('ai_chatbot_page_context', '');
      }

      if (!empty($page_context)) {
        AiAgentSystemPromptSubscriber::$pageContext = $page_context;
      }

      // Check for retry command.
      if ($message_text === 'Retry with General Knowledge') {
        \Drupal::logger('ai_chatbot')->info('General-knowledge retry requested (@count conversation messages).', [
          '@count' => count($messages),
        ]);
        // Find the last actual question.
        $last_question = NULL;
        // Iterate backwards from the second to last message.
        for ($i = count($messages) - 2; $i >= 0; $i--) {
          if ($messages[$i]['role'] === 'user' && $messages[$i]['text'] !== 'Retry with General Knowledge') {
            $last_question = $messages[$i]['text'];
            break;
          }
        }

        // Fallback to session if not found in messages.
        if (!$last_question) {
          $last_question = $request->getSession()->get('ai_chatbot_last_question');
          if ($last_question) {
            \Drupal::logger('ai_chatbot')->info('Recovered the previous question from the user session.');
          }
        }

        if ($last_question) {
          \Drupal::logger('ai_chatbot')->info('Retrying with general knowledge enabled.');
          $latestUserMessage = new UserMessage($last_question);
          // Enable the override for this request only.
          AiAgentSystemPromptSubscriber::$allowExternalKnowledge = TRUE;
        }
        else {
          \Drupal::logger('ai_chatbot')->warning('Could not find last question for retry.');
        }
      }

      $this->aiAssistantClient->setUserMessage($latestUserMessage);
      $this->aiAssistantClient->setThrowException(TRUE);

      // Set the structured result data.
      $this->showStructuredResults = isset($data['structured_results']) && $data['structured_results'];

      // Set the copy and insert-to-editor buttons if wanted.
      if (isset($data['show_copy_icon']) && $data['show_copy_icon']) {
        $module_path = $this->moduleHandler()->getModule('ai_chatbot')->getPath();
        $this->buttons[] = [
          'svg' => $module_path . '/assets/copy-icon.svg',
          'weight' => 1,
          'class' => ['copy'],
          'alt' => $this->t('Copy message'),
          'title' => $this->t('Copy message'),
        ];
        $this->buttons[] = [
          'svg' => $module_path . '/assets/insert-icon.svg',
          'weight' => 2,
          'class' => ['insert-to-editor'],
          'alt' => $this->t('Insert into ELN Editor'),
          'title' => $this->t('Insert into ELN Editor'),
        ];
      }

      // Process the user's message.
      try {
        $response = $this->aiAssistantClient->process();

        // Handle the response, which could be a ChatMessage or Stream.
        $normalizedResponse = $response->getNormalized();

        // Decide response type based on the request.
        if ($normalizedResponse instanceof ChatMessage) {
          return $this->createResponse($normalizedResponse);
        }
        else {
          return $this->createStreamedResponse($normalizedResponse);
        }
      }
      catch (\Exception $e) {
        $error_message = $assistant->get('error_message');

        // Try to find a specific error message to use.
        if ($e instanceof AiBadRequestException) {
          $error_message = $assistant->get('specific_error_messages')['AiBadRequestException'] ?? $error_message;
        }
        elseif ($e instanceof AiRateLimitException) {
          $error_message = $assistant->get('specific_error_messages')['AiRateLimitException'] ?? $error_message;
        }
        elseif ($e instanceof AiQuotaException) {
          $error_message = $assistant->get('specific_error_messages')['AiQuotaException'] ?? $error_message;
        }
        elseif ($e instanceof AiSetupFailureException) {
          $error_message = $assistant->get('specific_error_messages')['AiSetupFailureException'] ?? $error_message;
        }
        elseif ($e instanceof AiRequestErrorException) {
          $error_message = $assistant->get('specific_error_messages')['AiRequestErrorException'] ?? $error_message;
        }

        // Log the error.
        $this->getLogger('ai_chatbot')->error('The chatbot had an error: @message', ['@message' => $e->getMessage()]);

        // Otherwise use the default error message.
        return new JsonResponse([
          'error' => $error_message,
        ], 500);

      }
    }
    else {
      // No messages provided in the request.
      return new JsonResponse(['error' => $this->t('No messages provided.')], 400);
    }
  }

  /**
   * Returns a normal response.
   */
  public function createResponse($normalizedResponse): JsonResponse {
    $assistantResponseText = TraditionalChineseNormalizer::normalizeIfZhHant(
      $normalizedResponse->getText(),
      $this->activeUiLang
    );
    // Set the assistant message for logging or further processing.
    // Only if it does not contain tools.
    if (empty($normalizedResponse->getTools())) {
      $this->aiAssistantClient->setAssistantMessage($assistantResponseText);
    }
    // Change the response if needed.
    $extra = $this->moduleHandler()->invokeAll('deepchat_prepend_message', [
      $assistantResponseText,
      'text',
      $this->aiAssistantClient->getAssistant()->id(),
      $this->aiAssistantClient->getThreadsKey(),
    ]);

    $converter = $this->getCommonMarkConverter();
    $assistantResponseText = $this->rewriteMarkdownMessage($assistantResponseText);
    $assistantResponseText = $converter ? $converter->convert($assistantResponseText) : $assistantResponseText;
    $assistantResponseText = (string) $assistantResponseText;
    if (empty($normalizedResponse->getTools())) {
      $assistantResponseText .= $this->renderStructuredResults();
      if (!empty($extra)) {
        foreach ($extra as $message) {
          $assistantResponseText .= $message;
        }
      }

      // Check for failure and add retry button.
      if ($this->isFailureResponse($assistantResponseText)) {
        $assistantResponseText .= '<div class="chat-retry-container" style="margin-top: 12px; display: block;"><button type="button" class="chat-retry-button" style="all: revert; display: inline-flex; align-items: center; justify-content: center; padding: 10px 20px; background-color: #4a90d9; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; font-weight: 500; line-height: 1; color: #ffffff; text-align: center; white-space: nowrap; box-shadow: 0 2px 4px rgba(0,0,0,0.1); transition: background-color 0.2s;" onmouseover="this.style.backgroundColor=\'#3a7bc8\'" onmouseout="this.style.backgroundColor=\'#4a90d9\'" onclick="const el = document.querySelector(\'deep-chat\'); if (el) { el.submitUserMessage({text: \'Retry with General Knowledge\'}); }">🔄 Retry with General Knowledge</button></div>';
      }

      $assistantResponseText .= $this->messagesButtons->getRenderedButtons($this->buttons, $this->aiAssistantClient->getAssistant()->id(), $this->aiAssistantClient->getThreadsKey());
    }
    else {
      // If its empty string, we return that a tool was used.
      $agents = [];
      foreach ($normalizedResponse->getTools() as $tool) {
        $agents[$tool->getName()] = $this->functionCallPluginManager->getFunctionCallFromFunctionName($tool->getName())->getPluginDefinition()['name'] ?? $tool->getName();
      }
      $assistantResponseText = $this->t('Calling @tools', [
        '@tools' => implode(', ', $agents),
      ]) . $assistantResponseText;
    }

    // Default to JSON response.
    return new JsonResponse([
      'html' => $assistantResponseText,
      'should_continue' => !empty($normalizedResponse->getTools()),
    ]);
  }

  /**
   * Creates a StreamedResponse for the assistant's reply.
   *
   * @param \Drupal\ai\OperationType\Chat\StreamedChatMessageIteratorInterface $streamedMessages
   *   The text generated by the AI assistant.
   *   The thread identifier.
   *
   * @return \Symfony\Component\HttpFoundation\StreamedResponse
   *   The streamed response.
   */
  private function createStreamedResponse(StreamedChatMessageIterator $streamedMessages): StreamedResponse {
    $response = new StreamedResponse();

    // Set headers for streaming.
    $response->headers->set('Content-Type', 'text/plain');
    $response->headers->set('Cache-Control', 'no-cache');
    $response->headers->set('Connection', 'keep-alive');

    $activeLang = $this->activeUiLang;
    $response->setCallback(function () use ($streamedMessages, $activeLang) {
      $saveMessage = '';

      // Disable PHP output buffering.
      while (ob_get_level() > 0) {
        ob_end_flush();
      }

      // Ensure implicit flush is enabled.
      ini_set('implicit_flush', '1');
      ob_start();
      // Make sure to start session.
      $this->aiAssistantClient->startSession();
      foreach ($streamedMessages as $chunk) {
        $saveMessage .= $chunk->getText();
        $displayMessage = TraditionalChineseNormalizer::normalizeIfZhHant($saveMessage, $activeLang);
        // Send each chunk.
        $this->createSseMessage($displayMessage, TRUE);
        ob_flush();
      }

      $finalMessage = TraditionalChineseNormalizer::normalizeIfZhHant($saveMessage, $activeLang);
      $this->aiAssistantClient->setAssistantMessage($finalMessage);
      ob_flush();

      $extra = $this->moduleHandler()->invokeAll('deepchat_prepend_message', [
        $finalMessage,
        'text',
        $this->aiAssistantClient->getAssistant()->id(),
        $this->aiAssistantClient->getThreadsKey(),
      ]);
      if (!empty($extra)) {
        foreach ($extra as $message) {
          $this->createSseMessage($message);
        }
      }
      // Send the structured results.
      $this->createSseMessage($this->renderStructuredResults());

      // Check for failure and add retry button.
      if ($this->isFailureResponse($finalMessage)) {
        $retry_button = '<div class="chat-retry-container" style="margin-top: 12px; display: block;"><button type="button" class="chat-retry-button" style="all: revert; display: inline-flex; align-items: center; justify-content: center; padding: 10px 20px; background-color: #4a90d9; border: none; border-radius: 6px; cursor: pointer; font-size: 14px; font-weight: 500; line-height: 1; color: #ffffff; text-align: center; white-space: nowrap; box-shadow: 0 2px 4px rgba(0,0,0,0.1); transition: background-color 0.2s;" onmouseover="this.style.backgroundColor=\'#3a7bc8\'" onmouseout="this.style.backgroundColor=\'#4a90d9\'" onclick="const el = document.querySelector(\'deep-chat\'); if (el) { el.submitUserMessage({text: \'Retry with General Knowledge\'}); }">🔄 Retry with General Knowledge</button></div>';
        $this->createSseMessage($retry_button);
      }

      // Send the buttons.
      $this->createSseMessage($this->messagesButtons->getRenderedButtons($this->buttons, $this->aiAssistantClient->getAssistant()->id(), $this->aiAssistantClient->getThreadsKey()));
      // Check if the output buffer is empty.
      while (ob_get_level() > 0) {
        ob_end_flush();
      }
    });

    return $response;
  }

  /**
   * Gets an x-csrf-token back.
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The response object.
   */
  public function setSession(Request $request): Response {
    $session = $request->getSession();
    // Create a session for the user if they are anonymous.
    if (!$session->isStarted()) {
      $session->start();
    }
    // Set a session variable.
    $session->set('deepchat', 'true');
    return new Response($this->csrfTokenGenerator->get("api/deepchat"));
  }

  /**
   * Rewrite markdown message.
   *
   * @param string $message
   *   The message to rewrite.
   *
   * @return string
   *   The rewritten message.
   */
  public function rewriteMarkdownMessage(string $message): string {
    // Unwrap accidental backticks around Markdown links (e.g. `[Title](/ja/node/1963)`)
    // or standalone internal Drupal entity URLs so CommonMark renders clickable <a> tags.
    $message = preg_replace('/`+\s*(\[[^\]\r\n]+\]\([^\)\s]+\))\s*`+/u', '$1', $message) ?? $message;
    $message = preg_replace('/`+(\[[^\]\r\n]+\])`+\s*\(([^\)\s]+)\)/u', '$1($2)', $message) ?? $message;
    $message = preg_replace('/(\[[^\]\r\n]+\])\s*`+\(([^\)\s]+)\)`+/u', '$1($2)', $message) ?? $message;
    $message = preg_replace('/`+(\/(?:(?:ja|zh-hant|en)\/)?(?:node|taxonomy\/term|forum)\/\d+)`+/u', '[$1]($1)', $message) ?? $message;

    // Find any link from a markdown message an iterate them.
    $pattern = '/\[([^\]\r\n]+)\]\(([^\)\s]+)\)/u';
    preg_match_all($pattern, $message, $matches, PREG_SET_ORDER);
    foreach ($matches as $match) {
      $link = trim($match[2]);
      $text = $match[1];
      // If the link does not start with a protocol or slash, add the base URL.
      if (strpos($link, '://') === FALSE && strpos($link, '/') !== 0) {
        $link = base_path() . $link;
      }
      // Sometimes it adds double slashes at the start.
      if (substr($link, 0, 2) === '//') {
        $link = substr($link, 1);
      }

      $message = str_replace($match[0], "[$text]($link)", $message);
    }

    return $message;
  }

  /**
   * Send SSE message.
   *
   * @param string $message
   *   The message to send.
   * @param bool $is_chunk
   *   If the message is a chunk.
   * @param string $type
   *   The type of message.
   */
  public function createSseMessage(string $message, bool $is_chunk = FALSE, string $type = 'html') {
    $message = $this->rewriteMarkdownMessage($message);
    $converter = $this->getCommonMarkConverter();
    if ($is_chunk) {
      // Send the chunk.
      $html = $converter ? $converter->convert($message)->__toString() : $message;
      if ($html) {
        echo 'data: ' . Json::encode([$type => $html, 'overwrite' => TRUE]) . "\n\n";
        flush();
      }
    }
    else {
      echo 'data: ' . Json::encode([$type => $message]) . "\n\n";
      flush();
    }
  }

  /**
   * Get the structured results if wanted.
   *
   * @return string
   *   The structured results.
   */
  public function renderStructuredResults(): string {
    $results = '';
    if ($this->showStructuredResults) {
      $structured = $this->aiAssistantClient->getStructuredResults();
      if ($structured) {
        // Add the button.
        $this->buttons[] = [
          'svg' => $this->moduleHandler()->getModule('ai_chatbot')->getPath() . '/assets/combine-left-right-icon.svg',
          'weight' => 1,
          'class' => ['structured-results'],
          'alt' => $this->t('Structured results'),
          'title' => $this->t('Structured results'),
        ];
        $results .= '<div class="structured-results-dump"><pre>' . Yaml::dump($structured, 10) . "</pre></div>";
      }
    }
    return $results;
  }

  /**
   * Check if the response indicates a failure to find information.
   *
   * @param string $message
   *   The message to check.
   *
   * @return bool
   *   TRUE if it's a failure response.
   */
  protected function isFailureResponse(string $message): bool {
    $failure_phrases = [
      "I don't have that information",
      "I do not have that information",
      "I cannot answer that",
      "I can't answer that",
      "information is not found",
      "not found in the search results",
      "I don't know",
      "I do not know",
      "I’m sorry",
      "I'm sorry",
    ];

    foreach ($failure_phrases as $phrase) {
      if (stripos($message, $phrase) !== FALSE) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Gets the common mark converter if available.
   *
   * @return \League\CommonMark\CommonMarkConverter|null
   *   The common mark converter.
   */
  public function getCommonMarkConverter() {
    $converter = NULL;
    // Try to use GithubFlavoredMarkdownConverter for table support.
    if (class_exists('League\CommonMark\GithubFlavoredMarkdownConverter')) {
      // @codingStandardsIgnoreLine
      $converter = new \League\CommonMark\GithubFlavoredMarkdownConverter();
    }
    elseif (class_exists('League\CommonMark\CommonMarkConverter')) {
      // Fallback to basic CommonMarkConverter if GFM is not available.
      // @codingStandardsIgnoreLine
      $converter = new \League\CommonMark\CommonMarkConverter();
    }
    return $converter;
  }

}
