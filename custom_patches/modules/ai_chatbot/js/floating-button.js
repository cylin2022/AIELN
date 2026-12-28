(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.aiChatbotFloatingButton = {
    attach: function (context) {
      // Attach to .ai-deepchat (not body) so Drupal BigPipe lazy-loaded blocks
      // still trigger creation of the floating button the moment .ai-deepchat arrives.
      once('ai-chatbot-floating-button', '.ai-deepchat', context).forEach(() => {
        if (document.querySelector('.ai-chatbot-floating-button')) {
          return;
        }
        const body = document.body;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'ai-chatbot-floating-button';
        if (window.drupalSettings && window.drupalSettings.ai_deepchat && window.drupalSettings.ai_deepchat.bot_image) {
          button.style.setProperty('--ai-bot-avatar', 'url("' + window.drupalSettings.ai_deepchat.bot_image + '")');
        }
        button.setAttribute('aria-label', Drupal.t('Open the Stella AI assistant'));
        button.setAttribute('title', Drupal.t('Stella ✨ — AiELN’s little alien lab assistant (click to chat, hold to drag)'));

        // Restore saved button position if dragged previously.
        try {
          const savedBtnPos = JSON.parse(window.localStorage.getItem('Drupal.ai.floatingBtnPos') || 'null');
          if (savedBtnPos && typeof savedBtnPos.right === 'number' && typeof savedBtnPos.bottom === 'number') {
            button.style.right = Math.max(12, Math.min(window.innerWidth - 70, savedBtnPos.right)) + 'px';
            button.style.bottom = Math.max(12, Math.min(window.innerHeight - 70, savedBtnPos.bottom)) + 'px';
          }
        } catch (e) {
          // Ignore storage parse error.
        }

        let isDragging = false;
        let hasMoved = false;
        let startX = 0;
        let startY = 0;
        let startRight = 24;
        let startBottom = 24;

        button.addEventListener('pointerdown', (e) => {
          if (e.button !== 0) return;
          isDragging = true;
          hasMoved = false;
          startX = e.clientX;
          startY = e.clientY;
          const rect = button.getBoundingClientRect();
          startRight = window.innerWidth - rect.right;
          startBottom = window.innerHeight - rect.bottom;
          button.setPointerCapture(e.pointerId);
        });

        button.addEventListener('pointermove', (e) => {
          if (!isDragging) return;
          const dx = e.clientX - startX;
          const dy = e.clientY - startY;
          if (Math.abs(dx) > 5 || Math.abs(dy) > 5) {
            hasMoved = true;
          }
          if (!hasMoved) return;

          const newRight = Math.max(12, Math.min(window.innerWidth - 70, startRight - dx));
          const newBottom = Math.max(12, Math.min(window.innerHeight - 70, startBottom - dy));
          button.style.right = newRight + 'px';
          button.style.bottom = newBottom + 'px';
        });

        button.addEventListener('pointerup', (e) => {
          if (!isDragging) return;
          isDragging = false;
          try {
            button.releasePointerCapture(e.pointerId);
          } catch (err) {}

          if (hasMoved) {
            const rect = button.getBoundingClientRect();
            window.localStorage.setItem('Drupal.ai.floatingBtnPos', JSON.stringify({
              right: Math.round(window.innerWidth - rect.right),
              bottom: Math.round(window.innerHeight - rect.bottom)
            }));
          }
        });

        button.addEventListener('click', function (e) {
          if (hasMoved) {
            e.preventDefault();
            e.stopPropagation();
            hasMoved = false;
            return;
          }
          if (window.Drupal.ginCoreNavigation) {
            window.Drupal.ginCoreNavigation.collapseToolbar();
          }
          document.body.classList.add('ai-chatbot-opened');
          window.localStorage.setItem('Drupal.ai.chatbotExpanded', 'true');
        });

        body.appendChild(button);

        // Restore chatbot state on page load
        if (window.localStorage.getItem('Drupal.ai.chatbotExpanded') === 'true') {
          document.body.classList.add('ai-chatbot-opened');
        }
      });
    }
  };

})(Drupal, once);
