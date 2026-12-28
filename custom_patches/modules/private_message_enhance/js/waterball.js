(function (Drupal, drupalSettings, once) {
  'use strict';

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) {
      node.className = className;
    }
    if (text !== undefined && text !== null) {
      node.textContent = String(text);
    }
    return node;
  }

  Drupal.behaviors.elnWaterball = {
    attach: function (context) {
      const cfg = (drupalSettings && drupalSettings.elnWaterball) ? drupalSettings.elnWaterball : null;
      if (!cfg || !cfg.pollUrl) {
        return;
      }

      once('eln-waterball-dock', 'body', context).forEach(function (bodyEl) {
        const state = {
          composerOpen: false,
          members: [],
          selectedUid: 0,
          statusText: '',
          waterballs: [],
          totalUnread: 0
        };

        let pollTimer = null;

        const dock = el('div', 'eln-wb-dock');
        const toastStack = el('div', 'eln-wb-toast-stack');
        const composerHost = el('div', '');
        const fab = el('button', 'eln-wb-fab');
        fab.type = 'button';
        fab.appendChild(el('span', '', '💧 ' + Drupal.t('Waterball')));
        const fabCount = el('span', 'eln-wb-fab-count');
        fabCount.hidden = true;
        fab.appendChild(fabCount);

        dock.appendChild(toastStack);
        dock.appendChild(composerHost);
        dock.appendChild(fab);
        bodyEl.appendChild(dock);

        function updateNavBadge() {
          document.querySelectorAll('#primary-menu a[href*="private-messages"]').forEach(function (link) {
            let badge = link.querySelector('.eln-wb-nav-badge');
            if (state.totalUnread > 0) {
              if (!badge) {
                badge = el('span', 'eln-wb-nav-badge');
                link.appendChild(badge);
              }
              badge.textContent = String(state.totalUnread);
            }
            else if (badge) {
              badge.remove();
            }
          });
          if (state.waterballs.length > 0) {
            fabCount.textContent = String(state.waterballs.length);
            fabCount.hidden = false;
          }
          else {
            fabCount.hidden = true;
          }
        }

        async function apiJson(url, options) {
          const opts = Object.assign({ credentials: 'same-origin', headers: {} }, options || {});
          if (opts.method === 'POST') {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = cfg.csrfToken;
          }
          const resp = await fetch(url, opts);
          if (resp.status === 401) {
            if (pollTimer) {
              clearInterval(pollTimer);
              pollTimer = null;
            }
            throw new Error('session_expired');
          }
          const data = await resp.json().catch(function () { return {}; });
          if (!resp.ok) {
            throw new Error(data.error || ('HTTP ' + resp.status));
          }
          return data;
        }

        async function dismissWaterball(id) {
          state.waterballs = state.waterballs.filter(function (w) { return w.id !== id; });
          renderToasts();
          updateNavBadge();
          await apiJson(cfg.dismissBase + encodeURIComponent(String(id)) + '/dismiss', {
            method: 'POST',
            body: JSON.stringify({})
          }).catch(function () {});
        }

        function renderToasts() {
          toastStack.replaceChildren();
          state.waterballs.forEach(function (wb) {
            const card = el('div', 'eln-wb-toast');
            card.setAttribute('role', 'status');

            const head = el('div', 'eln-wb-toast-head');
            const sender = el('span', 'eln-wb-toast-sender', '💧 ' + wb.sender_name);
            sender.appendChild(el('span', 'eln-wb-toast-time', wb.time_label));
            head.appendChild(sender);

            const closeBtn = el('button', 'eln-wb-toast-close', '×');
            closeBtn.type = 'button';
            closeBtn.title = Drupal.t('Dismiss');
            closeBtn.setAttribute('aria-label', Drupal.t('Dismiss'));
            closeBtn.addEventListener('click', function () {
              dismissWaterball(wb.id);
            });
            head.appendChild(closeBtn);
            card.appendChild(head);

            card.appendChild(el('div', 'eln-wb-toast-body', wb.body));

            const replyForm = el('form', 'eln-wb-toast-reply');
            const inp = el('input', 'eln-wb-toast-input');
            inp.type = 'text';
            inp.maxLength = 300;
            inp.placeholder = Drupal.t('Reply waterball...');
            const sendBtn = el('button', 'eln-wb-toast-send', Drupal.t('Toss back'));
            sendBtn.type = 'submit';
            replyForm.appendChild(inp);
            replyForm.appendChild(sendBtn);
            replyForm.addEventListener('submit', async function (e) {
              e.preventDefault();
              const text = inp.value.trim();
              if (!text) {
                return;
              }
              try {
                await apiJson(cfg.sendUrl, {
                  method: 'POST',
                  body: JSON.stringify({ recipient_uid: wb.sender_uid, body: text })
                });
                await dismissWaterball(wb.id);
                window.dispatchEvent(new CustomEvent('eln-waterball-sync'));
              }
              catch (err) {
                // Ignore if expired.
              }
            });
            card.appendChild(replyForm);
            toastStack.appendChild(card);
          });
        }

        function renderComposer() {
          composerHost.replaceChildren();
          if (!state.composerOpen) {
            return;
          }
          const panel = el('div', 'eln-wb-composer');
          const head = el('div', 'eln-wb-comp-head');
          head.appendChild(el('span', '', '💧 ' + Drupal.t('Toss Instant Waterball')));
          const right = el('div', '');
          right.style.display = 'inline-flex';
          right.style.alignItems = 'center';
          right.style.gap = '8px';
          const inboxLink = el('a', 'eln-wb-comp-link', Drupal.t('Inbox'));
          inboxLink.setAttribute('href', cfg.messagesUrl);
          const closeBtn = el('button', 'eln-wb-toast-close', '×');
          closeBtn.type = 'button';
          closeBtn.addEventListener('click', function () {
            state.composerOpen = false;
            renderComposer();
          });
          right.appendChild(inboxLink);
          right.appendChild(closeBtn);
          head.appendChild(right);
          panel.appendChild(head);

          const mList = el('div', 'eln-wb-member-list');
          if (state.members.length === 0) {
            mList.appendChild(el('span', 'eln-wb-toast-time', Drupal.t('Loading members...')));
          }
          else {
            state.members.forEach(function (m) {
              const btn = el('button', 'eln-wb-member-btn' + (state.selectedUid === m.uid ? ' is-selected' : ''));
              btn.type = 'button';
              btn.appendChild(el('span', 'eln-wb-dot' + (m.online ? ' is-online' : '')));
              btn.appendChild(el('span', '', m.name));
              btn.addEventListener('click', function () {
                state.selectedUid = m.uid;
                state.statusText = '';
                renderComposer();
              });
              mList.appendChild(btn);
            });
          }
          panel.appendChild(mList);

          const form = el('form', 'eln-wb-comp-form');
          const inp = el('input', 'eln-wb-toast-input');
          inp.type = 'text';
          inp.maxLength = 300;
          inp.placeholder = Drupal.t('Write a quick message...');
          const sendBtn = el('button', 'eln-wb-toast-send', Drupal.t('Toss'));
          sendBtn.type = 'submit';
          form.appendChild(inp);
          form.appendChild(sendBtn);
          form.addEventListener('submit', async function (e) {
            e.preventDefault();
            const text = inp.value.trim();
            if (!state.selectedUid) {
              state.statusText = Drupal.t('Please pick a member first.');
              renderComposer();
              return;
            }
            if (!text) {
              return;
            }
            try {
              await apiJson(cfg.sendUrl, {
                method: 'POST',
                body: JSON.stringify({ recipient_uid: state.selectedUid, body: text })
              });
              const target = state.members.find(function (m) { return m.uid === state.selectedUid; });
              state.statusText = Drupal.t('Waterball tossed to @name!', { '@name': target ? target.name : '' });
              inp.value = '';
              window.dispatchEvent(new CustomEvent('eln-waterball-sync'));
              renderComposer();
            }
            catch (err) {
              if (err.message !== 'session_expired') {
                state.statusText = err.message;
                renderComposer();
              }
            }
          });
          panel.appendChild(form);

          if (state.statusText) {
            panel.appendChild(el('div', 'eln-wb-comp-status', state.statusText));
          }

          composerHost.appendChild(panel);
        }

        fab.addEventListener('click', async function () {
          state.composerOpen = !state.composerOpen;
          state.statusText = '';
          renderComposer();
          if (state.composerOpen && state.members.length === 0) {
            try {
              const data = await apiJson(cfg.bootstrapUrl);
              state.members = data.members || [];
              if (state.members.length > 0 && state.selectedUid === 0) {
                state.selectedUid = state.members[0].uid;
              }
              renderComposer();
            }
            catch (e) {
              // Ignore load errors silently.
            }
          }
        });

        async function runPoll() {
          if (document.visibilityState !== 'visible') {
            return;
          }
          try {
            const data = await apiJson(cfg.pollUrl);
            state.totalUnread = data.total_unread || 0;
            const oldIds = state.waterballs.map(function (w) { return w.id; }).join(',');
            const newWbs = Array.isArray(data.waterballs) ? data.waterballs : [];
            const newIds = newWbs.map(function (w) { return w.id; }).join(',');
            state.waterballs = newWbs;
            if (oldIds !== newIds) {
              renderToasts();
            }
            updateNavBadge();
          }
          catch (e) {
            // Stop cleanly on session expiration.
          }
        }

        runPoll();
        pollTimer = setInterval(runPoll, 8000);
      });
    }
  };
})(Drupal, drupalSettings, once);
