(function (Drupal, drupalSettings, once) {
  'use strict';

  const SVG_NS = 'http://www.w3.org/2000/svg';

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

  function svgIcon(paths, size) {
    const svg = document.createElementNS(SVG_NS, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', String(size || 16));
    svg.setAttribute('height', String(size || 16));
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    paths.forEach(function (def) {
      const p = document.createElementNS(SVG_NS, def.tag || 'path');
      Object.keys(def).forEach(function (k) {
        if (k !== 'tag') {
          p.setAttribute(k, def[k]);
        }
      });
      svg.appendChild(p);
    });
    return svg;
  }

  const ICONS = {
    inbox: [{ d: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z' }],
    plus: [{ d: 'M12 5v14M5 12h14' }],
    trash: [
      { d: 'M3 6h18' },
      { d: 'M8 6V4h8v2' },
      { d: 'M5 6l1 14h12l1-14' },
      { d: 'M10 10v6M14 10v6' }
    ],
    send: [{ d: 'm22 2-7 20-4-9-9-4Z' }, { d: 'M22 2 11 13' }],
    drop: [{ d: 'M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z' }]
  };

  function appendRichSegments(container, segments) {
    container.replaceChildren();
    if (!Array.isArray(segments) || segments.length === 0) {
      return;
    }
    segments.forEach(function (seg) {
      if (!seg || !seg.t) {
        return;
      }
      if (seg.t === 'br') {
        container.appendChild(document.createElement('br'));
      }
      else if (seg.t === 'strong') {
        container.appendChild(el('strong', '', seg.v || ''));
      }
      else if (seg.t === 'em') {
        container.appendChild(el('em', '', seg.v || ''));
      }
      else if (seg.t === 'link' && seg.href) {
        const a = el('a', 'eln-mc-msg-link', seg.v || seg.href);
        a.setAttribute('href', seg.href);
        if (/^https?:\/\//i.test(seg.href)) {
          a.setAttribute('rel', 'noopener noreferrer');
        }
        container.appendChild(a);
      }
      else {
        container.appendChild(document.createTextNode(seg.v || ''));
      }
    });
  }

  Drupal.behaviors.elnMessageCenter = {
    attach: function (context) {
      const cfg = (drupalSettings && drupalSettings.elnMessages) ? drupalSettings.elnMessages : null;
      if (!cfg || !cfg.urls) {
        return;
      }

      once('eln-mc-init', '#eln-mc-app', context).forEach(function (root) {
        const initialTid = parseInt(root.getAttribute('data-initial-thread') || '0', 10) || cfg.initialThreadId || 0;
        const state = {
          members: [],
          threads: [],
          activeThreadId: initialTid,
          activeThread: null,
          messages: [],
          filterText: '',
          confirmThreadDeleteId: 0,
          confirmChatDelete: false,
          confirmMsgDeleteId: 0,
          inlineWbMember: null,
          statusBanner: '',
          modalOpen: false,
          modalSelectedUids: new Set(),
          modalError: '',
          sending: false
        };

        let scrollSticky = true;
        let pollTimer = null;

        async function apiFetch(url, options) {
          const opts = Object.assign({ credentials: 'same-origin', headers: {} }, options || {});
          if (opts.method === 'POST') {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-Token'] = cfg.csrfToken;
          }
          const resp = await fetch(url, opts);
          if (resp.status === 401) {
            const data = await resp.json().catch(function () { return {}; });
            if (data.login_url) {
              window.location.replace(data.login_url);
            }
            throw new Error('session_expired');
          }
          const data = await resp.json().catch(function () { return {}; });
          if (!resp.ok) {
            throw new Error(data.error || ('HTTP ' + resp.status));
          }
          return data;
        }

        function setStatusBanner(msg) {
          state.statusBanner = msg;
          render();
          if (msg) {
            setTimeout(function () {
              if (state.statusBanner === msg) {
                state.statusBanner = '';
                render();
              }
            }, 3500);
          }
        }

        async function loadBootstrap(preferredTid) {
          const tid = preferredTid !== undefined ? preferredTid : state.activeThreadId;
          const sep = cfg.urls.bootstrap.indexOf('?') === -1 ? '?' : '&';
          const url = tid > 0 ? (cfg.urls.bootstrap + sep + 'thread_id=' + encodeURIComponent(String(tid))) : cfg.urls.bootstrap;
          const data = await apiFetch(url);
          state.members = data.members || [];
          state.threads = data.threads || [];
          state.activeThreadId = data.active_thread_id || 0;
          state.activeThread = data.active_thread || null;
          state.messages = data.messages || [];
          state.confirmThreadDeleteId = 0;
          state.confirmChatDelete = false;
          render(true);
        }

        async function selectThread(tid) {
          state.activeThreadId = tid;
          state.confirmChatDelete = false;
          state.confirmMsgDeleteId = 0;
          const data = await apiFetch(cfg.urls.threadBase + encodeURIComponent(String(tid)));
          state.activeThread = data.thread || null;
          state.messages = data.messages || [];
          state.threads.forEach(function (t) {
            if (t.id === tid) {
              t.unread = 0;
            }
          });
          render(true);
        }

        async function handleSendReply(body) {
          if (!body.trim() || !state.activeThreadId || state.sending) {
            return;
          }
          state.sending = true;
          try {
            const data = await apiFetch(cfg.urls.send, {
              method: 'POST',
              body: JSON.stringify({ thread_id: state.activeThreadId, body: body })
            });
            state.threads = data.threads || state.threads;
            state.messages = data.messages || state.messages;
            state.activeThread = state.threads.find(function (t) { return t.id === state.activeThreadId; }) || state.activeThread;
            render(true);
          }
          catch (err) {
            if (err.message !== 'session_expired') {
              setStatusBanner(err.message);
            }
          }
          finally {
            state.sending = false;
          }
        }

        async function handleDeleteMessage(msgId) {
          try {
            const data = await apiFetch(cfg.urls.deleteMessageBase + encodeURIComponent(String(msgId)) + '/delete', {
              method: 'POST',
              body: JSON.stringify({})
            });
            state.confirmMsgDeleteId = 0;
            state.threads = data.threads || [];
            if (data.messages && data.messages.length > 0) {
              state.messages = data.messages;
              state.activeThread = state.threads.find(function (t) { return t.id === state.activeThreadId; }) || state.activeThread;
            }
            else {
              await loadBootstrap(0);
              return;
            }
            render(false);
          }
          catch (err) {
            if (err.message !== 'session_expired') {
              setStatusBanner(err.message);
            }
          }
        }

        async function handleDeleteThread(tid) {
          try {
            const data = await apiFetch(cfg.urls.deleteThreadBase + encodeURIComponent(String(tid)) + '/delete', {
              method: 'POST',
              body: JSON.stringify({})
            });
            state.confirmThreadDeleteId = 0;
            state.confirmChatDelete = false;
            const nextTid = (data.threads && data.threads.length > 0) ? data.threads[0].id : 0;
            await loadBootstrap(nextTid);
          }
          catch (err) {
            if (err.message !== 'session_expired') {
              setStatusBanner(err.message);
            }
          }
        }

        async function handleTossWaterball(member, text) {
          if (!member || !text.trim()) {
            return;
          }
          try {
            await apiFetch(cfg.urls.waterballSend, {
              method: 'POST',
              body: JSON.stringify({ recipient_uid: member.uid, body: text.trim() })
            });
            state.inlineWbMember = null;
            await loadBootstrap(state.activeThreadId);
            setStatusBanner(Drupal.t('Waterball tossed to @name!', { '@name': member.name }));
          }
          catch (err) {
            if (err.message !== 'session_expired') {
              setStatusBanner(err.message);
            }
          }
        }

        function openThreadWithMember(member) {
          const existing = state.threads.find(function (t) {
            return t.members && t.members.length === 1 && t.members[0].uid === member.uid;
          });
          if (existing) {
            selectThread(existing.id);
          }
          else {
            state.modalSelectedUids = new Set([member.uid]);
            state.modalError = '';
            state.modalOpen = true;
            render(false);
          }
        }

        function render(scrollMessages) {
          const existingList = root.querySelector('.eln-mc-thread-list');
          const listScrollTop = existingList ? existingList.scrollTop : 0;
          const existingDraftEl = root.querySelector('.eln-mc-composer .eln-mc-textarea');
          const draftText = existingDraftEl ? existingDraftEl.value : '';
          const searchWasFocused = document.activeElement && document.activeElement.classList.contains('eln-mc-search-input');

          const shell = el('div', 'eln-mc-shell');

          // --- Left Pane: Sidebar ---
          const sidebar = el('aside', 'eln-mc-sidebar');
          const sideHead = el('div', 'eln-mc-sidebar-head');
          const titleGroup = el('div', 'eln-mc-head-title-group');
          titleGroup.appendChild(svgIcon(ICONS.inbox, 17));
          titleGroup.appendChild(el('h2', '', Drupal.t('Personal Messages')));
          titleGroup.appendChild(el('span', 'eln-mc-private-pill', Drupal.t('Private')));
          sideHead.appendChild(titleGroup);

          const newBtn = el('button', 'eln-mc-new-btn');
          newBtn.type = 'button';
          newBtn.appendChild(svgIcon(ICONS.plus, 14));
          newBtn.appendChild(el('span', '', Drupal.t('New')));
          newBtn.addEventListener('click', function () {
            state.modalSelectedUids = new Set();
            state.modalError = '';
            state.modalOpen = true;
            render(false);
          });
          sideHead.appendChild(newBtn);
          sidebar.appendChild(sideHead);

          // Search box
          const searchWrap = el('div', 'eln-mc-search-wrap');
          const searchInput = el('input', 'eln-mc-search-input');
          searchInput.type = 'search';
          searchInput.placeholder = Drupal.t('Filter conversations...');
          searchInput.value = state.filterText;
          searchInput.addEventListener('input', function () {
            state.filterText = searchInput.value;
            render(false);
          });
          searchWrap.appendChild(searchInput);
          sidebar.appendChild(searchWrap);

          // Thread list
          const threadList = el('div', 'eln-mc-thread-list');
          const needle = state.filterText.trim().toLowerCase();
          const filtered = state.threads.filter(function (t) {
            if (!needle) {
              return true;
            }
            return (t.title || '').toLowerCase().indexOf(needle) !== -1 ||
              (t.preview || '').toLowerCase().indexOf(needle) !== -1;
          });

          if (filtered.length === 0) {
            threadList.appendChild(el('div', 'eln-mc-loading', Drupal.t('No conversations yet.')));
          }
          else {
            filtered.forEach(function (t) {
              const item = el('div', 'eln-mc-thread-item' + (t.id === state.activeThreadId ? ' is-active' : ''));
              item.addEventListener('click', function (e) {
                if (e.target.closest('button')) {
                  return;
                }
                selectThread(t.id);
              });

              const row = el('div', 'eln-mc-thread-row');
              const av = el('div', 'eln-mc-avatar', (t.title || '?').slice(0, 1));
              if (t.any_online) {
                av.appendChild(el('span', 'eln-mc-online-dot'));
              }
              row.appendChild(av);

              const meta = el('div', 'eln-mc-thread-meta');
              const topRow = el('div', 'eln-mc-thread-top');
              topRow.appendChild(el('span', 'eln-mc-thread-name', t.title));
              topRow.appendChild(el('span', 'eln-mc-thread-time', t.time_label));
              meta.appendChild(topRow);

              const botRow = el('div', 'eln-mc-thread-bottom');
              botRow.appendChild(el('span', 'eln-mc-thread-preview', t.preview || '...'));
              if (t.unread > 0) {
                botRow.appendChild(el('span', 'eln-mc-unread-badge', String(t.unread)));
              }
              meta.appendChild(botRow);
              row.appendChild(meta);

              const delBtn = el('button', 'eln-mc-icon-del');
              delBtn.type = 'button';
              delBtn.title = Drupal.t('Delete conversation');
              delBtn.setAttribute('aria-label', Drupal.t('Delete conversation'));
              delBtn.appendChild(svgIcon(ICONS.trash, 13));
              delBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                state.confirmThreadDeleteId = (state.confirmThreadDeleteId === t.id) ? 0 : t.id;
                render(false);
              });
              row.appendChild(delBtn);
              item.appendChild(row);

              if (state.confirmThreadDeleteId === t.id) {
                const cBar = el('div', 'eln-mc-confirm-bar');
                cBar.appendChild(el('span', '', Drupal.t('Delete this thread?')));
                const cActs = el('div', 'eln-mc-confirm-actions');
                const yesBtn = el('button', 'eln-mc-mini-btn eln-mc-mini-btn--danger', Drupal.t('Delete'));
                yesBtn.type = 'button';
                yesBtn.addEventListener('click', function (e) {
                  e.stopPropagation();
                  handleDeleteThread(t.id);
                });
                const noBtn = el('button', 'eln-mc-mini-btn', Drupal.t('Cancel'));
                noBtn.type = 'button';
                noBtn.addEventListener('click', function (e) {
                  e.stopPropagation();
                  state.confirmThreadDeleteId = 0;
                  render(false);
                });
                cActs.appendChild(yesBtn);
                cActs.appendChild(noBtn);
                cBar.appendChild(cActs);
                item.appendChild(cBar);
              }

              threadList.appendChild(item);
            });
          }
          sidebar.appendChild(threadList);

          // Member Directory & Quick Waterball Strip
          const strip = el('div', 'eln-mc-members-strip');
          const stripHead = el('div', 'eln-mc-strip-title');
          stripHead.appendChild(el('span', '', '💧 ' + Drupal.t('Lab members · Instant waterball')));
          strip.appendChild(stripHead);

          const chips = el('div', 'eln-mc-members-chips');
          state.members.forEach(function (m) {
            const chip = el('div', 'eln-mc-member-chip' + (m.online ? ' is-online' : ''));
            chip.appendChild(el('span', 'eln-mc-member-status'));

            const nameBtn = el('button', 'eln-mc-member-name-btn', m.name);
            nameBtn.type = 'button';
            nameBtn.title = Drupal.t('Message @name', { '@name': m.name });
            nameBtn.addEventListener('click', function () {
              openThreadWithMember(m);
            });
            chip.appendChild(nameBtn);

            const wbBtn = el('button', 'eln-mc-wb-chip-btn', '💧');
            wbBtn.type = 'button';
            wbBtn.title = Drupal.t('Toss waterball to @name', { '@name': m.name });
            wbBtn.setAttribute('aria-label', Drupal.t('Toss waterball to @name', { '@name': m.name }));
            wbBtn.addEventListener('click', function () {
              state.inlineWbMember = m;
              render(false);
              const inp = root.querySelector('.eln-mc-inline-wb-input');
              if (inp) {
                inp.focus();
              }
            });
            chip.appendChild(wbBtn);
            chips.appendChild(chip);
          });
          strip.appendChild(chips);

          if (state.inlineWbMember) {
            const mTarget = state.inlineWbMember;
            const wbBox = el('form', 'eln-mc-inline-wb');
            const wbHead = el('div', 'eln-mc-inline-wb-head');
            wbHead.appendChild(el('span', '', '💧 ' + Drupal.t('To @name', { '@name': mTarget.name })));
            const closeWb = el('button', 'eln-mc-mini-btn', '×');
            closeWb.type = 'button';
            closeWb.addEventListener('click', function () {
              state.inlineWbMember = null;
              render(false);
            });
            wbHead.appendChild(closeWb);
            wbBox.appendChild(wbHead);

            const wbRow = el('div', 'eln-mc-inline-wb-row');
            const wbInp = el('input', 'eln-mc-inline-wb-input');
            wbInp.type = 'text';
            wbInp.maxLength = 300;
            wbInp.placeholder = Drupal.t('Quick waterball...');
            const wbSend = el('button', 'eln-mc-mini-btn eln-mc-mini-btn--wb', Drupal.t('Toss'));
            wbSend.type = 'submit';
            wbSend.style.background = '#0284c7';
            wbSend.style.color = '#fff';
            wbSend.style.borderColor = '#0284c7';
            wbRow.appendChild(wbInp);
            wbRow.appendChild(wbSend);
            wbBox.appendChild(wbRow);
            wbBox.addEventListener('submit', function (e) {
              e.preventDefault();
              handleTossWaterball(mTarget, wbInp.value);
            });
            strip.appendChild(wbBox);
          }

          if (state.statusBanner) {
            strip.appendChild(el('div', 'eln-mc-toast-note', state.statusBanner));
          }

          sidebar.appendChild(strip);
          shell.appendChild(sidebar);

          // --- Right Pane: Chat Conversation ---
          const chat = el('div', 'eln-mc-chat');
          if (!state.activeThread) {
            const emptyPane = el('div', 'eln-mc-empty-pane');
            emptyPane.appendChild(el('p', '', Drupal.t('Select a conversation on the left or start a new private message with a lab member.')));
            const startBtn = el('button', 'eln-mc-new-btn');
            startBtn.type = 'button';
            startBtn.appendChild(svgIcon(ICONS.plus, 14));
            startBtn.appendChild(el('span', '', Drupal.t('New Message')));
            startBtn.addEventListener('click', function () {
              state.modalSelectedUids = new Set();
              state.modalError = '';
              state.modalOpen = true;
              render(false);
            });
            emptyPane.appendChild(startBtn);
            chat.appendChild(emptyPane);
          }
          else {
            const active = state.activeThread;
            const chatHead = el('div', 'eln-mc-chat-head');
            const peer = el('div', 'eln-mc-chat-peer');
            peer.appendChild(el('span', 'eln-mc-chat-title', active.title));
            const statusTag = el('span', 'eln-mc-status-tag' + (active.any_online ? ' is-online' : ''),
              active.any_online ? Drupal.t('Online') : Drupal.t('Offline')
            );
            peer.appendChild(statusTag);
            chatHead.appendChild(peer);

            const acts = el('div', 'eln-mc-chat-actions');
            if (active.members && active.members.length === 1) {
              const targetMember = active.members[0];
              const quickWb = el('button', 'eln-mc-btn eln-mc-btn--wb');
              quickWb.type = 'button';
              quickWb.appendChild(svgIcon(ICONS.drop, 14));
              quickWb.appendChild(el('span', '', Drupal.t('Toss waterball')));
              quickWb.addEventListener('click', function () {
                state.inlineWbMember = targetMember;
                render(false);
                const inp = root.querySelector('.eln-mc-inline-wb-input');
                if (inp) {
                  inp.focus();
                }
              });
              acts.appendChild(quickWb);
            }

            const delThreadBtn = el('button', 'eln-mc-btn eln-mc-btn--danger');
            delThreadBtn.type = 'button';
            delThreadBtn.appendChild(svgIcon(ICONS.trash, 14));
            delThreadBtn.appendChild(el('span', '', Drupal.t('Delete thread')));
            delThreadBtn.addEventListener('click', function () {
              state.confirmChatDelete = !state.confirmChatDelete;
              render(false);
            });
            acts.appendChild(delThreadBtn);
            chatHead.appendChild(acts);
            chat.appendChild(chatHead);

            if (state.confirmChatDelete) {
              const cBanner = el('div', 'eln-mc-confirm-bar');
              cBanner.style.margin = '8px 16px 0';
              cBanner.appendChild(el('span', '', Drupal.t('Remove this entire conversation from your inbox?')));
              const cActs = el('div', 'eln-mc-confirm-actions');
              const yesBtn = el('button', 'eln-mc-mini-btn eln-mc-mini-btn--danger', Drupal.t('Confirm delete'));
              yesBtn.type = 'button';
              yesBtn.addEventListener('click', function () {
                handleDeleteThread(active.id);
              });
              const noBtn = el('button', 'eln-mc-mini-btn', Drupal.t('Cancel'));
              noBtn.type = 'button';
              noBtn.addEventListener('click', function () {
                state.confirmChatDelete = false;
                render(false);
              });
              cActs.appendChild(yesBtn);
              cActs.appendChild(noBtn);
              cBanner.appendChild(cActs);
              chat.appendChild(cBanner);
            }

            // Messages list
            const msgBox = el('div', 'eln-mc-messages');
            if (state.messages.length === 0) {
              msgBox.appendChild(el('div', 'eln-mc-loading', Drupal.t('No messages in this conversation yet.')));
            }
            else {
              state.messages.forEach(function (m) {
                const bubble = el('div', 'eln-mc-bubble' + (m.is_self ? ' is-self' : ''));
                const meta = el('div', 'eln-mc-bubble-meta');
                const leftMeta = el('span', '');
                leftMeta.appendChild(el('span', 'eln-mc-bubble-author', m.owner_name));
                leftMeta.appendChild(document.createTextNode(' · ' + m.time_label));
                meta.appendChild(leftMeta);

                if (m.can_delete) {
                  const delMsgBtn = el('button', 'eln-mc-icon-del');
                  delMsgBtn.type = 'button';
                  delMsgBtn.title = Drupal.t('Delete message');
                  delMsgBtn.setAttribute('aria-label', Drupal.t('Delete message'));
                  delMsgBtn.appendChild(svgIcon(ICONS.trash, 13));
                  delMsgBtn.addEventListener('click', function () {
                    state.confirmMsgDeleteId = (state.confirmMsgDeleteId === m.id) ? 0 : m.id;
                    render(false);
                  });
                  meta.appendChild(delMsgBtn);
                }
                bubble.appendChild(meta);

                const bodyEl = el('div', 'eln-mc-bubble-body');
                appendRichSegments(bodyEl, m.segments);
                bubble.appendChild(bodyEl);

                if (state.confirmMsgDeleteId === m.id) {
                  const mc = el('div', 'eln-mc-confirm-bar');
                  mc.appendChild(el('span', '', Drupal.t('Delete this message?')));
                  const ma = el('div', 'eln-mc-confirm-actions');
                  const yBtn = el('button', 'eln-mc-mini-btn eln-mc-mini-btn--danger', Drupal.t('Delete'));
                  yBtn.type = 'button';
                  yBtn.addEventListener('click', function () {
                    handleDeleteMessage(m.id);
                  });
                  const nBtn = el('button', 'eln-mc-mini-btn', Drupal.t('Cancel'));
                  nBtn.type = 'button';
                  nBtn.addEventListener('click', function () {
                    state.confirmMsgDeleteId = 0;
                    render(false);
                  });
                  ma.appendChild(yBtn);
                  ma.appendChild(nBtn);
                  mc.appendChild(ma);
                  bubble.appendChild(mc);
                }

                msgBox.appendChild(bubble);
              });
            }
            chat.appendChild(msgBox);

            // Composer
            const composer = el('form', 'eln-mc-composer');
            const textarea = el('textarea', 'eln-mc-textarea');
            textarea.rows = 2;
            textarea.placeholder = Drupal.t('Type a message (Enter to send, Shift+Enter for new line)...');
            textarea.value = draftText;
            textarea.addEventListener('keydown', function (e) {
              if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                const val = textarea.value;
                textarea.value = '';
                handleSendReply(val);
              }
            });

            const sendBtn = el('button', 'eln-mc-send-btn');
            sendBtn.type = 'submit';
            sendBtn.appendChild(svgIcon(ICONS.send, 15));
            sendBtn.appendChild(el('span', '', Drupal.t('Send')));

            composer.addEventListener('submit', function (e) {
              e.preventDefault();
              const val = textarea.value;
              textarea.value = '';
              handleSendReply(val);
            });
            composer.appendChild(textarea);
            composer.appendChild(sendBtn);
            chat.appendChild(composer);
          }
          shell.appendChild(chat);

          root.replaceChildren(shell);

          // Inline New Message Modal
          if (state.modalOpen) {
            const backdrop = el('div', 'eln-mc-modal-backdrop');
            backdrop.addEventListener('click', function (e) {
              if (e.target === backdrop) {
                state.modalOpen = false;
                render(false);
              }
            });
            const modal = el('div', 'eln-mc-modal');
            const mHead = el('div', 'eln-mc-modal-head');
            mHead.appendChild(el('span', '', Drupal.t('New Message')));
            const mClose = el('button', 'eln-mc-mini-btn', '×');
            mClose.type = 'button';
            mClose.addEventListener('click', function () {
              state.modalOpen = false;
              render(false);
            });
            mHead.appendChild(mClose);
            modal.appendChild(mHead);

            const mBody = el('div', 'eln-mc-modal-body');
            mBody.appendChild(el('div', 'eln-mc-strip-title', Drupal.t('Select recipients')));
            const mPills = el('div', 'eln-mc-modal-pills');
            state.members.forEach(function (m) {
              const checked = state.modalSelectedUids.has(m.uid);
              const pill = el('label', 'eln-mc-modal-pill' + (checked ? ' is-checked' : ''));
              const cb = el('input');
              cb.type = 'checkbox';
              cb.checked = checked;
              cb.addEventListener('change', function () {
                if (cb.checked) {
                  state.modalSelectedUids.add(m.uid);
                }
                else {
                  state.modalSelectedUids.delete(m.uid);
                }
                pill.classList.toggle('is-checked', cb.checked);
              });
              pill.appendChild(cb);
              pill.appendChild(el('span', '', m.name));
              mPills.appendChild(pill);
            });
            mBody.appendChild(mPills);

            const mTextarea = el('textarea', 'eln-mc-textarea');
            mTextarea.rows = 3;
            mTextarea.placeholder = Drupal.t('Write your message...');
            mBody.appendChild(mTextarea);

            if (state.modalError) {
              mBody.appendChild(el('div', 'eln-mc-modal-err', state.modalError));
            }
            modal.appendChild(mBody);

            const mFoot = el('div', 'eln-mc-modal-foot');
            const mCancel = el('button', 'eln-mc-btn', Drupal.t('Cancel'));
            mCancel.type = 'button';
            mCancel.addEventListener('click', function () {
              state.modalOpen = false;
              render(false);
            });
            const mSubmit = el('button', 'eln-mc-new-btn', Drupal.t('Send message'));
            mSubmit.type = 'button';
            mSubmit.addEventListener('click', async function () {
              const uids = Array.from(state.modalSelectedUids);
              const body = mTextarea.value.trim();
              if (uids.length === 0) {
                state.modalError = Drupal.t('Please select at least one recipient.');
                render(false);
                return;
              }
              if (!body) {
                state.modalError = Drupal.t('Message text cannot be empty.');
                render(false);
                return;
              }
              try {
                const data = await apiFetch(cfg.urls.send, {
                  method: 'POST',
                  body: JSON.stringify({ recipient_uids: uids, body: body })
                });
                state.modalOpen = false;
                state.threads = data.threads || [];
                state.activeThreadId = data.thread_id || 0;
                state.activeThread = state.threads.find(function (t) { return t.id === state.activeThreadId; }) || null;
                state.messages = data.messages || [];
                render(true);
              }
              catch (err) {
                state.modalError = err.message;
                render(false);
              }
            });
            mFoot.appendChild(mCancel);
            mFoot.appendChild(mSubmit);
            modal.appendChild(mFoot);
            backdrop.appendChild(modal);
            root.appendChild(backdrop);
          }

          const newList = root.querySelector('.eln-mc-thread-list');
          if (newList) {
            newList.scrollTop = listScrollTop;
          }
          if (searchWasFocused) {
            const newSearch = root.querySelector('.eln-mc-search-input');
            if (newSearch) {
              newSearch.focus();
              const len = newSearch.value.length;
              newSearch.setSelectionRange(len, len);
            }
          }
          const msgContainer = root.querySelector('.eln-mc-messages');
          if (msgContainer && (scrollMessages || scrollSticky)) {
            msgContainer.scrollTop = msgContainer.scrollHeight;
          }
        }

        window.addEventListener('eln-waterball-sync', function () {
          loadBootstrap(state.activeThreadId).catch(function () {});
        });

        loadBootstrap(initialTid).catch(function (err) {
          root.replaceChildren(el('div', 'eln-mc-loading', err.message));
        });

        pollTimer = setInterval(async function () {
          if (document.visibilityState !== 'visible' || state.modalOpen) {
            return;
          }
          try {
            const sep = cfg.urls.poll.indexOf('?') === -1 ? '?' : '&';
            const url = state.activeThreadId > 0
              ? (cfg.urls.poll + sep + 'thread_id=' + encodeURIComponent(String(state.activeThreadId)))
              : cfg.urls.poll;
            const data = await apiFetch(url);
            if (Array.isArray(data.threads)) {
              const oldSig = JSON.stringify(state.threads.map(function (t) { return [t.id, t.count, t.unread]; }));
              const newSig = JSON.stringify(data.threads.map(function (t) { return [t.id, t.count, t.unread]; }));
              if (oldSig !== newSig) {
                state.threads = data.threads;
                if (Array.isArray(data.active_messages)) {
                  state.messages = data.active_messages;
                }
                render(true);
              }
            }
          }
          catch (e) {
            if (e && e.message === 'session_expired' && pollTimer) {
              clearInterval(pollTimer);
            }
          }
        }, 8000);
      });
    }
  };
})(Drupal, drupalSettings, once);
