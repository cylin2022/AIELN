(function (Drupal, once) {
  'use strict';

  /**
   * Show a non-intrusive toast message.
   */
  function showElnToast(message, duration = 2600) {
    let toast = document.querySelector('.ai-eln-toast');
    if (!toast) {
      toast = document.createElement('div');
      toast.className = 'ai-eln-toast';
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.classList.add('is-visible');
    clearTimeout(toast._hideTimer);
    toast._hideTimer = setTimeout(() => {
      toast.classList.remove('is-visible');
    }, duration);
  }

  /**
   * Find the primary CKEditor 5 instance on the page if any.
   */
  function getActiveCkEditor() {
    if (!Drupal.CKEditor5Instances || Drupal.CKEditor5Instances.size === 0) {
      return null;
    }
    let fallbackEditor = null;
    for (const [, editor] of Drupal.CKEditor5Instances) {
      if (editor && editor.ui && editor.ui.view && editor.ui.view.editable) {
        if (!fallbackEditor) {
          fallbackEditor = editor;
        }
        const el = editor.ui.view.editable.element;
        if (el && (el === document.activeElement || el.contains(document.activeElement))) {
          return editor;
        }
      }
    }
    return fallbackEditor;
  }

  /**
   * Extract clean HTML and plain text from a DeepChat AI message bubble.
   */
  function extractCleanMessageFromBubble(bubbleEl) {
    if (!bubbleEl) {
      return { html: '', text: '' };
    }
    const clone = bubbleEl.cloneNode(true);
    const removeSelectors = [
      '.chat-buttons',
      '.step-messages',
      '.loading-wrapper',
      '.chat-retry-container',
      '.structured-results-dump',
      '.deep-chat-temporary-message'
    ];
    removeSelectors.forEach((sel) => {
      clone.querySelectorAll(sel).forEach((node) => node.remove());
    });
    return {
      html: clone.innerHTML.trim(),
      text: (clone.innerText || clone.textContent || '').trim()
    };
  }

  /**
   * Get the latest AI message bubble inside <deep-chat> shadowRoot.
   */
  function getLatestAiBubble() {
    const deepChat = document.querySelector('deep-chat');
    if (!deepChat || !deepChat.shadowRoot) {
      return null;
    }
    const aiBubbles = deepChat.shadowRoot.querySelectorAll('.ai-message-text, .message-bubble');
    if (!aiBubbles.length) {
      return null;
    }
    // Filter out user messages and intro headers.
    const validAiBubbles = Array.from(aiBubbles).filter((el) => {
      if (el.classList.contains('user-message-text')) {
        return false;
      }
      if (el.closest('.user-message')) {
        return false;
      }
      if (el.querySelector('.chat-header')) {
        return false;
      }
      return true;
    });
    return validAiBubbles.length ? validAiBubbles[validAiBubbles.length - 1] : null;
  }

  /**
   * Global bridge between the Floating AI Assistant and the ELN Content Window.
   */
  Drupal.aiElnBridge = {
    pageSyncEnabled: window.localStorage.getItem('Drupal.ai.pageSync') !== 'false',
    quotedSelection: '',
    showToast: showElnToast,

    setQuotedSelection: function (text) {
      this.quotedSelection = (text || '').trim();
      const banner = document.querySelector('[data-eln-context-banner]');
      const bannerText = document.querySelector('[data-eln-context-text]');
      if (!banner || !bannerText) {
        return;
      }
      if (this.quotedSelection) {
        const preview = this.quotedSelection.length > 65
          ? this.quotedSelection.substring(0, 65) + '…'
          : this.quotedSelection;
        bannerText.textContent = '📌 ' + Drupal.t('已選取文字：') + ' "' + preview + '"';
        banner.classList.remove('hidden');
      } else {
        bannerText.textContent = '';
        banner.classList.add('hidden');
      }
    },

    /**
     * Extract current ELN page/editor content to share with the AI Assistant.
     */
    getPageContext: function (forceInclude = false) {
      if (!forceInclude && !this.pageSyncEnabled && !this.quotedSelection) {
        return '';
      }

      const parts = [];
      const pageUrl = window.location.pathname;
      const titleInput = document.querySelector('input[name="title[0][value]"]');
      const pageTitleEl = document.querySelector('#page-title h1, h1.page-title, main h1, h1');
      const pageTitle = titleInput && titleInput.value
        ? titleInput.value.trim()
        : (pageTitleEl ? pageTitleEl.textContent.trim() : document.title);

      parts.push('Page Title: ' + pageTitle);
      parts.push('Page Path: ' + pageUrl);

      if (this.quotedSelection) {
        parts.push('\n[USER SELECTED / HIGHLIGHTED TEXT ON ELN PAGE]:\n' + this.quotedSelection);
      }

      if (forceInclude || this.pageSyncEnabled) {
        // 1. Check if CKEditor 5 is active (editing or creating an ELN note).
        const editor = getActiveCkEditor();
        if (editor) {
          try {
            const rawHtml = editor.getData();
            const doc = new DOMParser().parseFromString(rawHtml, 'text/html');
            const editorText = (doc.body.innerText || doc.body.textContent || '').trim();
            if (editorText) {
              parts.push('\n[ACTIVE ELN EDITOR DRAFT CONTENT]:\n' + editorText.substring(0, 8000));
            }
          } catch (e) {
            // Fallback to editable element text.
          }
        }

        // 2. Extract main ELN content from the page view.
        const contentSelectors = [
          'article.node .node__content',
          'article.node',
          '.region-content .views-element-container',
          '#sidebar-box-main',
          'main'
        ];
        let mainText = '';
        for (const selector of contentSelectors) {
          const el = document.querySelector(selector);
          if (el) {
            const clone = el.cloneNode(true);
            clone.querySelectorAll('script, style, .block-ai-deepchat-block, .contextual, nav, .ck-toolbar').forEach((n) => n.remove());
            const text = (clone.innerText || clone.textContent || '').replace(/\n{3,}/g, '\n\n').trim();
            if (text.length > 40) {
              mainText = text.substring(0, 8000);
              break;
            }
          }
        }
        if (mainText) {
          parts.push('\n[ELN PAGE CONTENT]:\n' + mainText);
        }
      }

      return parts.join('\n').substring(0, 11000);
    },

    /**
     * Insert HTML or text from an AI response into the ELN CKEditor 5 or form field.
     */
    insertBubbleIntoEditor: function (bubbleEl) {
      const targetBubble = bubbleEl || getLatestAiBubble();
      if (!targetBubble) {
        showElnToast(Drupal.t('尚無可插入的 AI 回覆內容'));
        return;
      }

      const { html, text } = extractCleanMessageFromBubble(targetBubble);
      if (!text) {
        showElnToast(Drupal.t('尚無可插入的 AI 回覆內容'));
        return;
      }

      const editor = getActiveCkEditor();
      if (editor) {
        try {
          const viewFragment = editor.data.processor.toView(html || text);
          const modelFragment = editor.data.toModel(viewFragment);
          editor.model.change((writer) => {
            editor.model.insertContent(modelFragment);
          });
          const editableEl = editor.ui.view.editable.element;
          if (editableEl) {
            editableEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            editableEl.classList.remove('ai-eln-editor-highlight');
            void editableEl.offsetWidth;
            editableEl.classList.add('ai-eln-editor-highlight');
            editableEl.focus();
          }
          showElnToast('✓ ' + Drupal.t('已將 AI 回覆插入至 ELN 編輯器'));
          return;
        } catch (err) {
          console.warn('CKEditor 5 insert fallback:', err);
        }
      }

      // Fallback: check if there is a visible textarea in the main content region.
      const textarea = document.querySelector('#main-container textarea:not([style*="display: none"]), form.node-form textarea:not([style*="display: none"])');
      if (textarea) {
        const start = textarea.selectionStart || textarea.value.length;
        const end = textarea.selectionEnd || textarea.value.length;
        const prefix = textarea.value.substring(0, start);
        const suffix = textarea.value.substring(end);
        textarea.value = prefix + (prefix && !prefix.endsWith('\n') ? '\n\n' : '') + text + suffix;
        textarea.focus();
        textarea.scrollIntoView({ behavior: 'smooth', block: 'center' });
        showElnToast('✓ ' + Drupal.t('已將 AI 回覆插入至表單欄位'));
        return;
      }

      // If not on an edit page, copy to clipboard and inform user.
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text);
      }
      showElnToast('📋 ' + Drupal.t('目前頁面無開啟編輯器，已自動複製 AI 回覆至剪貼簿'));
    },

    /**
     * Open the floating AI window and submit a message or focus input.
     */
    askAiWithContext: function (promptText, quotedText, autoSubmit = true) {
      document.body.classList.add('ai-chatbot-opened');
      window.localStorage.setItem('Drupal.ai.chatbotExpanded', 'true');

      if (typeof quotedText === 'string' && quotedText.trim()) {
        this.setQuotedSelection(quotedText.trim());
      }

      const deepChat = document.querySelector('deep-chat');
      if (!deepChat) {
        return;
      }

      if (autoSubmit && promptText) {
        if (typeof deepChat.submitUserMessage === 'function') {
          deepChat.submitUserMessage({ text: promptText });
        }
      } else if (deepChat.shadowRoot) {
        const inputEl = deepChat.shadowRoot.querySelector('#text-input, [contenteditable="true"], textarea, input');
        if (inputEl) {
          inputEl.focus();
        }
      }
    }
  };

  /**
   * Initialize Selection Floating Action Bar on ELN content.
   */
  function initSelectionPopover() {
    if (document.querySelector('.ai-eln-selection-popover')) {
      return;
    }

    const popover = document.createElement('div');
    popover.className = 'ai-eln-selection-popover';
    popover.setAttribute('role', 'toolbar');
    popover.setAttribute('aria-label', Drupal.t('AI Assistant Quick Actions'));

    const actions = [
      {
        label: '✨ ' + Drupal.t('詢問 AI'),
        title: Drupal.t('引用選取文字並向 AI 提問'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext('', selText, false);
          showElnToast('📌 ' + Drupal.t('已引用選取文字，請在 AI 視窗輸入問題'));
        }
      },
      {
        label: '📝 ' + Drupal.t('摘要'),
        title: Drupal.t('請 AI 摘要選取的實驗內容'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext(
            '請幫我摘要以下選取的 ELN 內容重點：\n\n「' + selText.substring(0, 1500) + '」',
            selText,
            true
          );
        }
      },
      {
        label: '🔬 ' + Drupal.t('解釋/分析'),
        title: Drupal.t('請 AI 解釋或分析選取的內容'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext(
            '請幫我詳細解釋並分析以下選取的 ELN 實驗內容或數據：\n\n「' + selText.substring(0, 1500) + '」',
            selText,
            true
          );
        }
      },
      {
        label: '✍️ ' + Drupal.t('潤飾/翻譯'),
        title: Drupal.t('請 AI 潤飾這段實驗紀錄或翻譯'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext(
            '請幫我將以下 ELN 實驗紀錄文字進行專業學術潤飾（並提供中英文對照建議）：\n\n「' + selText.substring(0, 1500) + '」',
            selText,
            true
          );
        }
      }
    ];

    let currentSelectionText = '';

    actions.forEach((act) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'ai-eln-selection-btn';
      btn.textContent = act.label;
      btn.title = act.title;
      btn.addEventListener('mousedown', (e) => {
        // Prevent losing text selection before click fires.
        e.preventDefault();
        e.stopPropagation();
      });
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        const textToUse = currentSelectionText;
        popover.classList.remove('is-visible');
        if (textToUse) {
          act.handler(textToUse);
        }
      });
      popover.appendChild(btn);
    });

    document.body.appendChild(popover);

    const updatePopoverPosition = () => {
      const sel = window.getSelection();
      if (!sel || sel.isCollapsed || sel.rangeCount === 0) {
        popover.classList.remove('is-visible');
        return;
      }

      const text = sel.toString().trim();
      if (text.length < 4) {
        popover.classList.remove('is-visible');
        return;
      }

      // Ignore selections inside the AI chatbot block itself.
      const anchorNode = sel.anchorNode;
      const anchorEl = anchorNode && (anchorNode.nodeType === 1 ? anchorNode : anchorNode.parentElement);
      if (anchorEl && (anchorEl.closest('.block-ai-deepchat-block') || anchorEl.closest('.ai-eln-selection-popover'))) {
        popover.classList.remove('is-visible');
        return;
      }

      const range = sel.getRangeAt(0);
      const rect = range.getBoundingClientRect();
      if (!rect || (rect.width === 0 && rect.height === 0)) {
        popover.classList.remove('is-visible');
        return;
      }

      currentSelectionText = text;
      popover.classList.add('is-visible');

      const popRect = popover.getBoundingClientRect();
      let left = rect.left + (rect.width / 2) - (popRect.width / 2);
      let top = rect.top - popRect.height - 10;

      if (top < 12) {
        top = rect.bottom + 10;
      }
      left = Math.max(12, Math.min(window.innerWidth - popRect.width - 12, left));

      popover.style.left = Math.round(left) + 'px';
      popover.style.top = Math.round(top) + 'px';
    };

    document.addEventListener('mouseup', (e) => {
      if (e.target && e.target.closest && e.target.closest('.ai-eln-selection-popover')) {
        return;
      }
      setTimeout(updatePopoverPosition, 20);
    });

    document.addEventListener('keyup', (e) => {
      if (e.key === 'Escape') {
        popover.classList.remove('is-visible');
        return;
      }
      if (e.shiftKey) {
        setTimeout(updatePopoverPosition, 20);
      }
    });

    document.addEventListener('scroll', () => {
      if (popover.classList.contains('is-visible')) {
        popover.classList.remove('is-visible');
      }
    }, { passive: true });
  }

  Drupal.behaviors.aiChatbot = {
    attach: function (context) {
      const toggleChatbot = (isOpen) => {
        if (window.Drupal.ginCoreNavigation) {
          window.Drupal.ginCoreNavigation.collapseToolbar();
        }
        document.body.classList.toggle('ai-chatbot-opened', isOpen);
        window.localStorage.setItem('Drupal.ai.chatbotExpanded', isOpen ? 'true' : 'false');
      };

      once('ai-chatbot', '.button--ai-chatbot', context).forEach(($toolbarIcon) => {
        $toolbarIcon.classList.remove('hidden');

        if ($toolbarIcon.classList.contains('button--primary')) {
          $toolbarIcon.classList.add('button');
        }

        if (window.localStorage.getItem('Drupal.ai.chatbotExpanded') === 'true') {
          toggleChatbot(true);
        }

        $toolbarIcon.addEventListener('click', () => {
          toggleChatbot(!document.body.classList.contains('ai-chatbot-opened'));
        });
      });

      once('ai-chatbot-toolbar', '.ai-deepchat.toolbar', context).forEach(($chatContainer) => {
        const chatBlock = $chatContainer.closest('.block-ai-deepchat-block');

        // Portal the block directly to document.body so parent region flex/overflow rules never trap it.
        if (chatBlock && chatBlock.parentElement !== document.body) {
          document.body.appendChild(chatBlock);
        }

        initSelectionPopover();

        const $header = $chatContainer.querySelector('.sidebar-header');
        const $dropdownMenu = $chatContainer.querySelector('.chat-dropdown');
        const $menuButton = $chatContainer.querySelector('.chat-dropdown-button');
        const $clearHistoryButton = $chatContainer.querySelector('.clear-history');
        const $closeButton = $chatContainer.querySelector('.toolbar-button.close');
        const $maximizeButton = $chatContainer.querySelector('[data-action="toggle-maximize"]');
        const $clearContextBtn = $chatContainer.querySelector('[data-eln-context-clear]');

        // Ensure docked mode is disabled and page wrapper is never squeezed.
        document.body.classList.remove('ai-chatbot-docked');
        try {
          window.localStorage.removeItem('Drupal.ai.chatbotDocked');
        } catch (e) {}

        const updateModeUI = () => {
          const isMaximized = document.body.classList.contains('ai-chatbot-maximized');
          if ($maximizeButton) {
            $maximizeButton.classList.toggle('is-active', isMaximized);
          }
        };
        updateModeUI();

        // Restore saved floating position & dimensions.
        const applySavedGeometry = () => {
          if (!chatBlock || document.body.classList.contains('ai-chatbot-maximized')) {
            return;
          }
          try {
            const savedGeo = JSON.parse(window.localStorage.getItem('Drupal.ai.floatingGeo') || 'null');
            if (savedGeo) {
              if (typeof savedGeo.width === 'number') {
                const w = Math.max(320, Math.min(window.innerWidth - 20, savedGeo.width));
                chatBlock.style.width = w + 'px';
              }
              if (typeof savedGeo.height === 'number') {
                const h = Math.max(400, Math.min(window.innerHeight - 20, savedGeo.height));
                chatBlock.style.height = h + 'px';
              }
              if (typeof savedGeo.left === 'number' && typeof savedGeo.top === 'number') {
                const rectW = chatBlock.offsetWidth || 420;
                const rectH = chatBlock.offsetHeight || 620;
                const clampedLeft = Math.max(10, Math.min(window.innerWidth - rectW - 10, savedGeo.left));
                const clampedTop = Math.max(10, Math.min(window.innerHeight - rectH - 10, savedGeo.top));
                chatBlock.style.left = clampedLeft + 'px';
                chatBlock.style.top = clampedTop + 'px';
                chatBlock.style.right = 'auto';
                chatBlock.style.bottom = 'auto';
              }
            }
          } catch (e) {
            // Ignore malformed storage.
          }
        };

        const resetWindowGeometry = () => {
          if (!chatBlock) return;
          document.body.classList.remove('ai-chatbot-docked', 'ai-chatbot-maximized');
          window.localStorage.removeItem('Drupal.ai.floatingGeo');
          window.localStorage.setItem('Drupal.ai.chatbotDocked', 'false');
          chatBlock.style.left = 'auto';
          chatBlock.style.top = 'auto';
          chatBlock.style.right = '24px';
          chatBlock.style.bottom = '24px';
          chatBlock.style.width = '420px';
          chatBlock.style.height = '620px';
          updateModeUI();
        };

        applySavedGeometry();

        // Toggle dropdown menu
        const toggleMenu = (event) => {
          if (event) event.stopPropagation();
          if ($dropdownMenu) {
            $dropdownMenu.classList.toggle('active');
          }
        };

        if ($menuButton) {
          $menuButton.addEventListener('click', toggleMenu);
        }

        document.addEventListener('click', (e) => {
          if ($dropdownMenu && $dropdownMenu.classList.contains('active') && !$dropdownMenu.contains(e.target)) {
            $dropdownMenu.classList.remove('active');
          }
        });

        if ($clearHistoryButton) {
          $clearHistoryButton.addEventListener('click', (e) => {
            if (typeof Drupal.clearDeepchatMessages === 'function') {
              Drupal.clearDeepchatMessages(e);
            }
            toggleMenu(e);
          });
        }

        if ($closeButton) {
          $closeButton.addEventListener('click', () => {
            toggleChatbot(false);
          });
        }

        if ($maximizeButton) {
          $maximizeButton.addEventListener('click', (e) => {
            e.stopPropagation();
            const willMax = !document.body.classList.contains('ai-chatbot-maximized');
            document.body.classList.toggle('ai-chatbot-maximized', willMax);
            if (!willMax) {
              applySavedGeometry();
            }
            updateModeUI();
          });
        }

        if ($clearContextBtn) {
          $clearContextBtn.addEventListener('click', () => {
            Drupal.aiElnBridge.setQuotedSelection('');
          });
        }

        // Wire ELN interaction toolbar buttons
        const syncChip = $chatContainer.querySelector('[data-eln-action="toggle-sync"]');
        if (syncChip) {
          syncChip.classList.toggle('is-active', Drupal.aiElnBridge.pageSyncEnabled);
        }

        $chatContainer.querySelectorAll('[data-eln-action]').forEach((btn) => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const action = btn.getAttribute('data-eln-action');
            if (action === 'toggle-sync') {
              Drupal.aiElnBridge.pageSyncEnabled = !Drupal.aiElnBridge.pageSyncEnabled;
              window.localStorage.setItem('Drupal.ai.pageSync', Drupal.aiElnBridge.pageSyncEnabled ? 'true' : 'false');
              btn.classList.toggle('is-active', Drupal.aiElnBridge.pageSyncEnabled);
              showElnToast(
                Drupal.aiElnBridge.pageSyncEnabled
                  ? '🟢 ' + Drupal.t('已開啟「連結本頁 ELN 內容」，AI 將自動讀取目前頁面')
                  : '⚪ ' + Drupal.t('已關閉自動連結本頁內容')
              );
            } else if (action === 'summarize-page') {
              Drupal.aiElnBridge.pageSyncEnabled = true;
              if (syncChip) syncChip.classList.add('is-active');
              Drupal.aiElnBridge.askAiWithContext(
                '請讀取我目前開啟的 ELN 頁面（或編輯器草稿）內容，為我整理出結構化的重點摘要、關鍵實驗條件與結論。',
                '',
                true
              );
            } else if (action === 'analyze-page') {
              Drupal.aiElnBridge.pageSyncEnabled = true;
              if (syncChip) syncChip.classList.add('is-active');
              Drupal.aiElnBridge.askAiWithContext(
                '請分析我目前開啟的 ELN 實驗內容，檢查是否有可以補充的實驗細節、潛在注意事項，並提供下一步建議。',
                '',
                true
              );
            } else if (action === 'insert-last') {
              Drupal.aiElnBridge.insertBubbleIntoEditor(null);
            } else if (action === 'reset-position') {
              resetWindowGeometry();
              if ($dropdownMenu) $dropdownMenu.classList.remove('active');
              showElnToast('✓ ' + Drupal.t('已重設 AI 視窗位置與大小'));
            }
          });
        });

        // Header Drag-to-Move in Floating Mode
        if ($header && chatBlock) {
          let isDraggingWindow = false;
          let dragStartX = 0;
          let dragStartY = 0;
          let initialLeft = 0;
          let initialTop = 0;

          $header.addEventListener('dblclick', (e) => {
            if (e.target.closest('button, .chat-dropdown')) return;
            if ($maximizeButton) $maximizeButton.click();
          });

          $header.addEventListener('pointerdown', (e) => {
            if (e.button !== 0) return;
            if (e.target.closest('button, .chat-dropdown')) return;
            if (document.body.classList.contains('ai-chatbot-docked')) return;

            if (document.body.classList.contains('ai-chatbot-maximized')) {
              document.body.classList.remove('ai-chatbot-maximized');
              updateModeUI();
            }

            isDraggingWindow = true;
            chatBlock.classList.add('is-dragging');
            const rect = chatBlock.getBoundingClientRect();
            dragStartX = e.clientX;
            dragStartY = e.clientY;
            initialLeft = rect.left;
            initialTop = rect.top;

            chatBlock.style.left = initialLeft + 'px';
            chatBlock.style.top = initialTop + 'px';
            chatBlock.style.right = 'auto';
            chatBlock.style.bottom = 'auto';

            $header.setPointerCapture(e.pointerId);
            e.preventDefault();
          });

          $header.addEventListener('pointermove', (e) => {
            if (!isDraggingWindow) return;
            const dx = e.clientX - dragStartX;
            const dy = e.clientY - dragStartY;
            const width = chatBlock.offsetWidth;
            const height = chatBlock.offsetHeight;

            const newLeft = Math.max(8, Math.min(window.innerWidth - width - 8, initialLeft + dx));
            const newTop = Math.max(8, Math.min(window.innerHeight - Math.min(height, 120), initialTop + dy));

            chatBlock.style.left = Math.round(newLeft) + 'px';
            chatBlock.style.top = Math.round(newTop) + 'px';
          });

          const stopDraggingWindow = (e) => {
            if (!isDraggingWindow) return;
            isDraggingWindow = false;
            chatBlock.classList.remove('is-dragging');
            try {
              $header.releasePointerCapture(e.pointerId);
            } catch (err) {}

            const rect = chatBlock.getBoundingClientRect();
            window.localStorage.setItem('Drupal.ai.floatingGeo', JSON.stringify({
              left: Math.round(rect.left),
              top: Math.round(rect.top),
              width: Math.round(rect.width),
              height: Math.round(rect.height)
            }));
          };

          $header.addEventListener('pointerup', stopDraggingWindow);
          $header.addEventListener('pointercancel', stopDraggingWindow);
        }

        // 8-Direction Resize Handles
        if (chatBlock) {
          const directions = ['n', 's', 'e', 'w', 'nw', 'ne', 'sw', 'se'];
          directions.forEach((dir) => {
            const handle = document.createElement('div');
            handle.className = `chatbot-resize-handle chatbot-resize-handle--${dir}`;
            handle.dataset.resizeDir = dir;
            $chatContainer.appendChild(handle);

            let isResizing = false;
            let startX = 0;
            let startY = 0;
            let startRect = null;

            handle.addEventListener('pointerdown', (e) => {
              if (e.button !== 0) return;
              isResizing = true;
              startX = e.clientX;
              startY = e.clientY;
              startRect = chatBlock.getBoundingClientRect();
              chatBlock.classList.add('is-resizing');
              handle.setPointerCapture(e.pointerId);
              e.preventDefault();
              e.stopPropagation();
            });

            handle.addEventListener('pointermove', (e) => {
              if (!isResizing || !startRect) return;
              const dx = e.clientX - startX;
              const dy = e.clientY - startY;

              // In docked mode (right side), only allow resizing width from west edge.
              if (document.body.classList.contains('ai-chatbot-docked')) {
                if (dir.includes('w')) {
                  const newWidth = Math.max(300, Math.min(820, startRect.width - dx));
                  document.documentElement.style.setProperty('--toolbar-chatbot-width', `${Math.round(newWidth)}px`);
                  window.localStorage.setItem('Drupal.ai.chatbotWidth', Math.round(newWidth));
                }
                return;
              }

              let newLeft = startRect.left;
              let newTop = startRect.top;
              let newWidth = startRect.width;
              let newHeight = startRect.height;

              if (dir.includes('e')) {
                newWidth = Math.max(320, Math.min(window.innerWidth - startRect.left - 8, startRect.width + dx));
              }
              if (dir.includes('s')) {
                newHeight = Math.max(380, Math.min(window.innerHeight - startRect.top - 8, startRect.height + dy));
              }
              if (dir.includes('w')) {
                const maxDelta = startRect.width - 320;
                const clampedDx = Math.max(-startRect.left + 8, Math.min(maxDelta, dx));
                newLeft = startRect.left + clampedDx;
                newWidth = startRect.width - clampedDx;
              }
              if (dir.includes('n')) {
                const maxDelta = startRect.height - 380;
                const clampedDy = Math.max(-startRect.top + 8, Math.min(maxDelta, dy));
                newTop = startRect.top + clampedDy;
                newHeight = startRect.height - clampedDy;
              }

              chatBlock.style.left = Math.round(newLeft) + 'px';
              chatBlock.style.top = Math.round(newTop) + 'px';
              chatBlock.style.right = 'auto';
              chatBlock.style.bottom = 'auto';
              chatBlock.style.width = Math.round(newWidth) + 'px';
              chatBlock.style.height = Math.round(newHeight) + 'px';
            });

            const stopResizing = (e) => {
              if (!isResizing) return;
              isResizing = false;
              chatBlock.classList.remove('is-resizing');
              try {
                handle.releasePointerCapture(e.pointerId);
              } catch (err) {}

              if (!document.body.classList.contains('ai-chatbot-docked')) {
                const rect = chatBlock.getBoundingClientRect();
                window.localStorage.setItem('Drupal.ai.floatingGeo', JSON.stringify({
                  left: Math.round(rect.left),
                  top: Math.round(rect.top),
                  width: Math.round(rect.width),
                  height: Math.round(rect.height)
                }));
              }
            };

            handle.addEventListener('pointerup', stopResizing);
            handle.addEventListener('pointercancel', stopResizing);
          });
        }

        // Restore saved docked width
        const savedWidth = window.localStorage.getItem('Drupal.ai.chatbotWidth');
        if (savedWidth) {
          document.documentElement.style.setProperty('--toolbar-chatbot-width', `${savedWidth}px`);
        }

        // Keep floating window inside viewport on browser resize
        window.addEventListener('resize', () => {
          if (!chatBlock || document.body.classList.contains('ai-chatbot-docked')) return;
          if (chatBlock.style.left && chatBlock.style.left !== 'auto') {
            const rect = chatBlock.getBoundingClientRect();
            const clampedLeft = Math.max(8, Math.min(window.innerWidth - rect.width - 8, rect.left));
            const clampedTop = Math.max(8, Math.min(window.innerHeight - 80, rect.top));
            chatBlock.style.left = Math.round(clampedLeft) + 'px';
            chatBlock.style.top = Math.round(clampedTop) + 'px';
          }
        });
      });
    }
  };

})(Drupal, once);
