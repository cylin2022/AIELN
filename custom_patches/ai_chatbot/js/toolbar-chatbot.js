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
        bannerText.textContent = '📌 ' + Drupal.t('Selected text:') + ' "' + preview + '"';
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
     * Insert HTML or text (including rendered Plotly charts as PNG images)
     * from an AI response into the ELN CKEditor 5 or form field.
     */
    insertBubbleIntoEditor: async function (bubbleEl) {
      const targetBubble = bubbleEl || getLatestAiBubble();
      if (!targetBubble) {
        showElnToast(Drupal.t('No AI reply to insert yet'));
        return;
      }

      // If this bubble contains one or more rendered Plotly charts, rasterize each
      // to a permanent PNG image on Drupal so CKEditor 5 preserves the chart cleanly.
      const liveCharts = Array.from(targetBubble.querySelectorAll('.eln-plotly-chart'));
      const uploadedChartUrls = [];
      if (liveCharts.length > 0 && typeof window.Plotly !== 'undefined') {
        showElnToast('⏳ ' + Drupal.t('Converting the chart and inserting it into the editor...'));
        for (const chartDiv of liveCharts) {
          try {
            const dataUri = await window.Plotly.toImage(chartDiv, {
              format: 'png',
              width: 760,
              height: 420,
              scale: 2
            });
            const resp = await fetch('/api/eln/upload-chart-image', {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              credentials: 'same-origin',
              body: JSON.stringify({ image: dataUri })
            });
            if (resp.ok) {
              const json = await resp.json();
              uploadedChartUrls.push(json.url || dataUri);
            } else {
              uploadedChartUrls.push(dataUri);
            }
          } catch (err) {
            console.warn('Plotly toImage/upload failed:', err);
            uploadedChartUrls.push(null);
          }
        }
      }

      let { html, text } = extractCleanMessageFromBubble(targetBubble);
      if (uploadedChartUrls.length > 0) {
        const tmp = document.createElement('div');
        tmp.innerHTML = html || '';
        const wraps = tmp.querySelectorAll('.eln-plotly-wrap');
        wraps.forEach((wrap, idx) => {
          const url = uploadedChartUrls[idx];
          if (url) {
            const p = document.createElement('p');
            const img = document.createElement('img');
            img.src = url;
            img.alt = 'AiELN Plotly Chart';
            img.setAttribute('width', '560');
            p.appendChild(img);
            wrap.replaceWith(p);
          } else {
            wrap.remove();
          }
        });
        html = tmp.innerHTML;
      }

      if (!text && uploadedChartUrls.length === 0) {
        showElnToast(Drupal.t('No AI reply to insert yet'));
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
          showElnToast('✓ ' + Drupal.t('AI reply inserted into the ELN editor'));
          return;
        } catch (err) {
          console.warn('CKEditor 5 insert fallback:', err);
        }
      }

      // Fallback: check if there is a visible textarea in the main content region.
      const textarea = document.querySelector('#main-container textarea:not([style*="display: none"]), form.node-form textarea:not([style*="display: none"]), form.comment-form textarea:not([style*="display: none"])');
      if (textarea) {
        const start = textarea.selectionStart || textarea.value.length;
        const end = textarea.selectionEnd || textarea.value.length;
        const prefix = textarea.value.substring(0, start);
        const suffix = textarea.value.substring(end);
        textarea.value = prefix + (prefix && !prefix.endsWith('\n') ? '\n\n' : '') + text + suffix;
        textarea.focus();
        textarea.scrollIntoView({ behavior: 'smooth', block: 'center' });
        showElnToast('✓ ' + Drupal.t('AI reply inserted into the form field'));
        return;
      }

      // If not on an edit page, copy to clipboard and inform user.
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text);
      }
      showElnToast('📋 ' + Drupal.t('No editor is open on this page; the AI reply was copied to the clipboard'));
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
        label: '✨ ' + Drupal.t('Ask AI'),
        title: Drupal.t('Quote the selected text and ask the AI'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext('', selText, false);
          showElnToast('📌 ' + Drupal.t('Selected text quoted; type your question in the AI window'));
        }
      },
      {
        label: '📝 ' + Drupal.t('Summarise'),
        title: Drupal.t('Ask the AI to summarise the selected content'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext(
            Drupal.t('Summarise the key points of the following selected ELN content:') + '\n\n"' + selText.substring(0, 1500) + '"',
            selText,
            true
          );
        }
      },
      {
        label: '🔬 ' + Drupal.t('Explain / analyse'),
        title: Drupal.t('Ask the AI to explain or analyse the selection'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext(
            Drupal.t('Explain and analyse the following selected ELN experiment content or data in detail:') + '\n\n"' + selText.substring(0, 1500) + '"',
            selText,
            true
          );
        }
      },
      {
        label: '✍️ ' + Drupal.t('Polish / translate'),
        title: Drupal.t('Ask the AI to polish or translate this record'),
        handler: (selText) => {
          Drupal.aiElnBridge.askAiWithContext(
            Drupal.t('Polish the following ELN record text into professional academic writing, and suggest a translation where helpful:') + '\n\n"' + selText.substring(0, 1500) + '"',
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

        // Compute safe top clearance below Drupal / Gin fixed admin toolbars.
        const getTopSafeOffset = () => {
          let maxBottom = 0;
          document.querySelectorAll('#toolbar-bar, .gin-secondary-toolbar, #toolbar-administration .toolbar-bar').forEach((bar) => {
            const style = window.getComputedStyle(bar);
            if (style.display === 'none' || style.visibility === 'hidden') return;
            const r = bar.getBoundingClientRect();
            if (r.height > 0 && r.top <= 90 && r.bottom > maxBottom && r.bottom < 160) {
              maxBottom = r.bottom;
            }
          });
          const safe = maxBottom > 0 ? Math.round(maxBottom + 10) : 12;
          document.documentElement.style.setProperty('--ai-top-safe-offset', safe + 'px');
          return safe;
        };
        getTopSafeOffset();

        // Restore saved floating position & dimensions.
        const applySavedGeometry = () => {
          const minTop = getTopSafeOffset();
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
                const h = Math.max(380, Math.min(window.innerHeight - minTop - 16, savedGeo.height));
                chatBlock.style.height = h + 'px';
              }
              if (typeof savedGeo.left === 'number' && typeof savedGeo.top === 'number') {
                const rectW = chatBlock.offsetWidth || 420;
                const rectH = chatBlock.offsetHeight || 620;
                const clampedLeft = Math.max(10, Math.min(window.innerWidth - rectW - 10, savedGeo.left));
                const clampedTop = Math.max(minTop, Math.min(window.innerHeight - Math.min(rectH, 160) - 10, savedGeo.top));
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

        // Multi-conversation History & Memory Manager
        let threadsCsrf = (window.drupalSettings && window.drupalSettings.ai_deepchat && window.drupalSettings.ai_deepchat.threads_csrf) || '';
        const historyPanel = $chatContainer.querySelector('[data-eln-history-panel]');
        const historyList = $chatContainer.querySelector('[data-eln-history-list]');
        const historyNewBtn = $chatContainer.querySelector('[data-eln-history-new]');
        const historyCloseBtn = $chatContainer.querySelector('[data-eln-history-close]');
        const historyToggleBtn = $chatContainer.querySelector('[data-eln-action="toggle-history"]');

        const getApiUrl = (path) => (typeof Drupal.url === 'function') ? Drupal.url(path) : ('/' + path);

        const ensureThreadsCsrf = async () => {
          if (threadsCsrf) return threadsCsrf;
          const resp = await fetch(getApiUrl('api/eln/chat/threads'), { credentials: 'same-origin' });
          if (resp.ok) {
            const data = await resp.json();
            threadsCsrf = data.csrf_token || '';
          }
          return threadsCsrf;
        };

        const renderHistoryItems = (threads) => {
          if (!historyList) return;
          historyList.replaceChildren();
          if (!threads || threads.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'ai-eln-history-empty';
            empty.textContent = Drupal.t('No saved conversations yet.');
            historyList.appendChild(empty);
            return;
          }
          threads.forEach((t) => {
            const row = document.createElement('div');
            row.className = 'ai-eln-history-item' + (t.active ? ' is-active' : '');

            const selectBtn = document.createElement('button');
            selectBtn.type = 'button';
            selectBtn.className = 'ai-eln-history-select';

            const titleRow = document.createElement('div');
            titleRow.className = 'ai-eln-history-item-title';
            if (t.active) {
              const dot = document.createElement('span');
              dot.className = 'ai-eln-history-dot';
              titleRow.appendChild(dot);
            }
            const titleSpan = document.createElement('span');
            titleSpan.textContent = t.title || Drupal.t('New conversation');
            titleRow.appendChild(titleSpan);

            const metaRow = document.createElement('div');
            metaRow.className = 'ai-eln-history-item-meta';
            const countText = (t.message_count || 0) + ' ' + Drupal.t('messages');
            metaRow.textContent = t.updated_label ? (t.updated_label + ' · ' + countText) : countText;

            selectBtn.appendChild(titleRow);
            selectBtn.appendChild(metaRow);
            selectBtn.addEventListener('click', () => switchConversationThread(t.thread_id));

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'ai-eln-history-delete';
            delBtn.title = Drupal.t('Delete conversation');
            delBtn.setAttribute('aria-label', Drupal.t('Delete conversation'));
            delBtn.textContent = '🗑️';
            delBtn.addEventListener('click', (ev) => {
              ev.stopPropagation();
              deleteConversationThread(t.thread_id);
            });

            row.appendChild(selectBtn);
            row.appendChild(delBtn);
            historyList.appendChild(row);
          });
        };

        const loadConversationList = async () => {
          if (!historyList) return;
          try {
            const resp = await fetch(getApiUrl('api/eln/chat/threads'), { credentials: 'same-origin' });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            if (data.csrf_token) threadsCsrf = data.csrf_token;
            renderHistoryItems(data.threads || []);
          } catch (err) {
            historyList.replaceChildren();
            const errEl = document.createElement('div');
            errEl.className = 'ai-eln-history-empty';
            errEl.textContent = Drupal.t('Unable to load chat history.');
            historyList.appendChild(errEl);
          }
        };

        const startNewConversation = async () => {
          try {
            const token = await ensureThreadsCsrf();
            const resp = await fetch(getApiUrl('api/eln/chat/threads/new'), {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token }
            });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            if (typeof Drupal.switchDeepchatThread === 'function') {
              Drupal.switchDeepchatThread(data.thread_id, []);
            }
            if (historyPanel) {
              historyPanel.classList.add('hidden');
              if (historyToggleBtn) historyToggleBtn.classList.remove('is-active');
            }
            showElnToast('✨ ' + Drupal.t('Started a new conversation'));
          } catch (err) {
            showElnToast('⚠️ ' + Drupal.t('Could not start a new conversation'));
          }
        };

        const switchConversationThread = async (tid) => {
          try {
            const token = await ensureThreadsCsrf();
            const resp = await fetch(getApiUrl('api/eln/chat/threads/switch'), {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
              body: JSON.stringify({ thread_id: tid })
            });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            if (typeof Drupal.switchDeepchatThread === 'function') {
              Drupal.switchDeepchatThread(data.thread_id, data.messages || []);
            }
            if (historyPanel) {
              historyPanel.classList.add('hidden');
              if (historyToggleBtn) historyToggleBtn.classList.remove('is-active');
            }
          } catch (err) {
            showElnToast('⚠️ ' + Drupal.t('Could not open that conversation'));
          }
        };

        const deleteConversationThread = async (tid) => {
          try {
            const token = await ensureThreadsCsrf();
            const resp = await fetch(getApiUrl('api/eln/chat/threads/delete'), {
              method: 'POST',
              credentials: 'same-origin',
              headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
              body: JSON.stringify({ thread_id: tid })
            });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            if (data.switched && typeof Drupal.switchDeepchatThread === 'function') {
              Drupal.switchDeepchatThread(data.active_thread_id, data.messages || []);
            }
            await loadConversationList();
            showElnToast('🗑️ ' + Drupal.t('Conversation deleted'));
          } catch (err) {
            showElnToast('⚠️ ' + Drupal.t('Could not delete conversation'));
          }
        };

        if (historyNewBtn) {
          historyNewBtn.addEventListener('click', startNewConversation);
        }
        if (historyCloseBtn && historyPanel) {
          historyCloseBtn.addEventListener('click', () => {
            historyPanel.classList.add('hidden');
            if (historyToggleBtn) historyToggleBtn.classList.remove('is-active');
          });
        }

        $chatContainer.querySelectorAll('[data-eln-action]').forEach((btn) => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const action = btn.getAttribute('data-eln-action');
            if (action === 'new-chat') {
              startNewConversation();
              return;
            }
            if (action === 'toggle-history') {
              if (historyPanel) {
                const willOpen = historyPanel.classList.contains('hidden');
                historyPanel.classList.toggle('hidden', !willOpen);
                btn.classList.toggle('is-active', willOpen);
                if (willOpen) {
                  loadConversationList();
                }
              }
              return;
            }
            if (action === 'toggle-sync') {
              Drupal.aiElnBridge.pageSyncEnabled = !Drupal.aiElnBridge.pageSyncEnabled;
              window.localStorage.setItem('Drupal.ai.pageSync', Drupal.aiElnBridge.pageSyncEnabled ? 'true' : 'false');
              btn.classList.toggle('is-active', Drupal.aiElnBridge.pageSyncEnabled);
              showElnToast(
                Drupal.aiElnBridge.pageSyncEnabled
                  ? '🟢 ' + Drupal.t('“Link this page” is on; the AI will read the current page')
                  : '⚪ ' + Drupal.t('Page linking is off')
              );
            } else if (action === 'summarize-page') {
              Drupal.aiElnBridge.pageSyncEnabled = true;
              if (syncChip) syncChip.classList.add('is-active');
              Drupal.aiElnBridge.askAiWithContext(
                Drupal.t('Read the ELN page (or editor draft) I have open and give me a structured summary of the key points, key experimental conditions and conclusions.'),
                '',
                true
              );
            } else if (action === 'analyze-page') {
              Drupal.aiElnBridge.pageSyncEnabled = true;
              if (syncChip) syncChip.classList.add('is-active');
              Drupal.aiElnBridge.askAiWithContext(
                Drupal.t('Analyse the ELN experiment I have open: point out missing experimental details and potential issues, and suggest next steps.'),
                '',
                true
              );
            } else if (action === 'toggle-csv-sandbox') {
              const csvPanel = $chatContainer.querySelector('[data-eln-csv-panel]');
              if (csvPanel) {
                csvPanel.classList.toggle('hidden');
                btn.classList.toggle('is-active', !csvPanel.classList.contains('hidden'));
              }
            } else if (action === 'insert-last') {
              Drupal.aiElnBridge.insertBubbleIntoEditor(null);
            } else if (action === 'reset-position') {
              resetWindowGeometry();
              if ($dropdownMenu) $dropdownMenu.classList.remove('active');
              showElnToast('✓ ' + Drupal.t('AI window position and size reset'));
            }
          });
        });

        // CSV Local Docker Science Sandbox Panel
        const csvPanel = $chatContainer.querySelector('[data-eln-csv-panel]');
        if (csvPanel) {
          const csvFileInput = csvPanel.querySelector('[data-eln-csv-file]');
          const csvPromptInput = csvPanel.querySelector('[data-eln-csv-prompt]');
          const csvRunBtn = csvPanel.querySelector('[data-eln-csv-run]');
          const csvCloseBtn = csvPanel.querySelector('[data-eln-csv-close]');
          const csvStatus = csvPanel.querySelector('[data-eln-csv-status]');
          const csvChip = $chatContainer.querySelector('[data-eln-action="toggle-csv-sandbox"]');

          if (csvCloseBtn) {
            csvCloseBtn.addEventListener('click', () => {
              csvPanel.classList.add('hidden');
              if (csvChip) csvChip.classList.remove('is-active');
            });
          }

          if (csvRunBtn) {
            csvRunBtn.addEventListener('click', async () => {
              const file = csvFileInput?.files?.[0];
              if (!file) {
                showElnToast('⚠️ ' + Drupal.t('Choose a CSV or TSV file first'));
                return;
              }
              if (file.size > 5 * 1024 * 1024) {
                showElnToast('⚠️ ' + Drupal.t('The CSV file must be 5 MB or smaller'));
                return;
              }

              const promptText = (csvPromptInput?.value || '').trim();
              csvRunBtn.disabled = true;
              csvRunBtn.textContent = '⏳ ' + Drupal.t('Running...');
              if (csvStatus) {
                csvStatus.style.display = 'block';
                csvStatus.style.color = '#99f6e4';
                csvStatus.textContent = '🐳 ' + Drupal.t('Generating the analysis script and starting the isolated local Docker sandbox (Pandas / SciPy / Plotly)...');
              }

              try {
                const csvContent = await file.text();
                const deepChat = $chatContainer.querySelector('deep-chat');
                if (deepChat && typeof deepChat.addMessage === 'function') {
                  deepChat.addMessage({
                    role: 'user',
                    text: '📊 **' + Drupal.t('CSV sandbox analysis') + '**: `' + file.name + '`' + (promptText ? '\n' + promptText : '')
                  });
                }

                const resp = await fetch('/api/eln/sandbox/analyze', {
                  method: 'POST',
                  headers: { 'Content-Type': 'application/json' },
                  credentials: 'same-origin',
                  body: JSON.stringify({
                    filename: file.name,
                    csv_content: csvContent,
                    prompt: promptText
                  })
                });
                const json = await resp.json();

                if (!resp.ok || !json.ok) {
                  const errMsg = json.error || Drupal.t('Sandbox analysis failed');
                  if (csvStatus) {
                    csvStatus.style.color = '#fca5a5';
                    csvStatus.textContent = '❌ ' + errMsg;
                  }
                  if (deepChat && typeof deepChat.addMessage === 'function') {
                    let failMd = '❌ **' + Drupal.t('Sandbox analysis error') + '**:\n\n```text\n' + errMsg + '\n```';
                    if (json.python_code) {
                      failMd += '\n\n**' + Drupal.t('Generated Python script') + ':**\n```python\n' + json.python_code + '\n```';
                    }
                    deepChat.addMessage({ role: 'ai', text: failMd });
                  }
                  return;
                }

                // Compose rich Markdown response: stats + Plotly chart + reproducible Python code
                const sections = [];
                const modelBadge = json.model_used ? ' · ' + Drupal.t('Model') + ': ' + json.model_used : '';
                const engineNote = json.engine_used === 'remote' ? Drupal.t('Hybrid routing: code generated remotely, run in the offline local Docker sandbox') : '';
                sections.push('### 🐳 ' + Drupal.t('Local sandbox analysis report') + ': `' + json.filename + '` (' + Drupal.formatPlural(json.row_count, '1 row', '@count rows') + modelBadge + ' · ' + Drupal.t('@ms ms', {'@ms': json.elapsed_ms}) + ')' + (engineNote ? '\n*' + engineNote + '*' : ''));
                if (json.summary_stdout) {
                  sections.push(json.summary_stdout);
                }
                if (json.plotly_spec && Array.isArray(json.plotly_spec.data)) {
                  sections.push('```plotly\n' + JSON.stringify(json.plotly_spec) + '\n```');
                }
                if (json.python_code) {
                  sections.push('**🐍 ' + Drupal.t('Reproducible Python analysis script (Pandas / SciPy / Plotly)') + ':**\n```python\n' + json.python_code + '\n```');
                }
                sections.push('*🛡️ ' + Drupal.t('No raw data left this machine: the data were read and processed only inside the offline local Docker container (--network=none). Click “📥 Insert into editor” above to add the statistics, chart and code to your ELN note.') + '*');

                if (deepChat && typeof deepChat.addMessage === 'function') {
                  deepChat.addMessage({
                    role: 'ai',
                    text: sections.join('\n\n')
                  });
                }

                if (csvStatus) {
                  csvStatus.style.color = '#86efac';
                  csvStatus.textContent = '✅ ' + Drupal.t('Sandbox analysis finished (@ms ms); the container has been destroyed.', {'@ms': json.elapsed_ms});
                }
                csvPanel.classList.add('hidden');
                if (csvChip) csvChip.classList.remove('is-active');
                showElnToast('✅ ' + Drupal.t('CSV sandbox analysis and chart complete!'));
              } catch (err) {
                if (csvStatus) {
                  csvStatus.style.color = '#fca5a5';
                  csvStatus.textContent = '❌ ' + err.message;
                }
              } finally {
                csvRunBtn.disabled = false;
                csvRunBtn.textContent = '🚀 ' + Drupal.t('Run');
              }
            });
          }
        }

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

            const minTop = getTopSafeOffset();
            const newLeft = Math.max(8, Math.min(window.innerWidth - width - 8, initialLeft + dx));
            const newTop = Math.max(minTop, Math.min(window.innerHeight - Math.min(height, 120), initialTop + dy));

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
