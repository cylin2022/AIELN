/**
 * @file
 * Multi-tab inactivity detector and 60-second warning modal for AiELN.
 *
 * Automatically logs out idle sessions (default: 10 minutes) across all open
 * tabs while keeping active CKEditor / UI sessions alive via throttled pings.
 */
((Drupal, drupalSettings, once) => {
  'use strict';

  const STORAGE_KEY = 'Drupal.eln.lastActiveAt';
  const PING_INTERVAL_MS = 90000;

  Drupal.behaviors.elnIdleAutoLogout = {
    attach(context) {
      once('eln-idle-autologout', 'body', context).forEach(() => {
        const cfg = drupalSettings && drupalSettings.elnIdleLogout;
        if (!cfg || !cfg.timeoutSeconds || cfg.timeoutSeconds < 60) {
          return;
        }

        const timeoutMs = cfg.timeoutSeconds * 1000;
        const warningMs = Math.min(cfg.warningSeconds || 60, Math.floor(cfg.timeoutSeconds / 2)) * 1000;
        let lastActiveAt = Date.now();
        let lastPingAt = Date.now();
        let dirtySinceLastPing = false;
        let modalEl = null;
        let countdownSpan = null;
        let warningShown = false;
        let loggingOut = false;

        try {
          window.localStorage.setItem(STORAGE_KEY, String(lastActiveAt));
        } catch (e) {
          // Proceed even if storage is unavailable in private mode.
        }

        const recordActivity = (forceResetWarning) => {
          if (loggingOut) return;
          if (warningShown && !forceResetWarning) {
            return;
          }
          const now = Date.now();
          if (!forceResetWarning && now - lastActiveAt < 1500) {
            return;
          }
          lastActiveAt = now;
          dirtySinceLastPing = true;
          try {
            window.localStorage.setItem(STORAGE_KEY, String(now));
          } catch (e) {}

          if (warningShown && forceResetWarning) {
            hideWarningModal();
            sendKeepAlivePing();
          }
        };

        const sendKeepAlivePing = () => {
          if (loggingOut || !cfg.pingUrl || !cfg.csrfToken) return;
          lastPingAt = Date.now();
          dirtySinceLastPing = false;
          fetch(cfg.pingUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': cfg.csrfToken,
              'X-Requested-With': 'XMLHttpRequest'
            }
          }).then((resp) => {
            if (resp.status === 401) {
              triggerAutoLogout(true);
            }
          }).catch(() => {});
        };

        const triggerAutoLogout = (alreadyExpiredOnServer) => {
          if (loggingOut) return;
          loggingOut = true;
          hideWarningModal();
          const targetLogin = cfg.loginUrl || '/user/login?autologout=1';

          if (alreadyExpiredOnServer || !cfg.logoutUrl || !cfg.csrfToken) {
            window.location.replace(targetLogin);
            return;
          }

          fetch(cfg.logoutUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': cfg.csrfToken,
              'X-Requested-With': 'XMLHttpRequest'
            }
          }).then((r) => (r.ok ? r.json() : null))
            .then((data) => {
              window.location.replace((data && data.redirect) ? data.redirect : targetLogin);
            })
            .catch(() => {
              window.location.replace(targetLogin);
            });
        };

        const buildWarningModal = () => {
          if (modalEl) return modalEl;

          const backdrop = document.createElement('div');
          backdrop.className = 'eln-idle-modal-backdrop';
          backdrop.setAttribute('role', 'dialog');
          backdrop.setAttribute('aria-modal', 'true');
          backdrop.setAttribute('aria-labelledby', 'eln-idle-modal-title');

          const card = document.createElement('div');
          card.className = 'eln-idle-modal-card';

          const badge = document.createElement('div');
          badge.className = 'eln-idle-modal-badge';
          badge.setAttribute('aria-hidden', 'true');
          badge.textContent = '🔒';

          const title = document.createElement('h3');
          title.id = 'eln-idle-modal-title';
          title.className = 'eln-idle-modal-title';
          title.textContent = Drupal.t('Inactivity auto-logout warning');

          const desc = document.createElement('p');
          desc.className = 'eln-idle-modal-desc';
          desc.textContent = Drupal.t('No activity has been detected. To protect laboratory records, you will be logged out automatically in:');

          const timerBox = document.createElement('div');
          timerBox.className = 'eln-idle-modal-timer';
          countdownSpan = document.createElement('span');
          countdownSpan.className = 'eln-idle-modal-seconds';
          countdownSpan.textContent = '60';
          const unitSpan = document.createElement('span');
          unitSpan.className = 'eln-idle-modal-unit';
          unitSpan.textContent = ' ' + Drupal.t('seconds');
          timerBox.appendChild(countdownSpan);
          timerBox.appendChild(unitSpan);

          const actions = document.createElement('div');
          actions.className = 'eln-idle-modal-actions';

          const stayBtn = document.createElement('button');
          stayBtn.type = 'button';
          stayBtn.className = 'eln-idle-btn eln-idle-btn--primary';
          stayBtn.textContent = Drupal.t('Stay logged in');
          stayBtn.addEventListener('click', () => recordActivity(true));

          const logoutBtn = document.createElement('button');
          logoutBtn.type = 'button';
          logoutBtn.className = 'eln-idle-btn eln-idle-btn--ghost';
          logoutBtn.textContent = Drupal.t('Log out now');
          logoutBtn.addEventListener('click', () => triggerAutoLogout(false));

          actions.appendChild(logoutBtn);
          actions.appendChild(stayBtn);

          card.appendChild(badge);
          card.appendChild(title);
          card.appendChild(desc);
          card.appendChild(timerBox);
          card.appendChild(actions);
          backdrop.appendChild(card);
          document.body.appendChild(backdrop);

          modalEl = backdrop;
          return modalEl;
        };

        const showWarningModal = (remainingSec) => {
          const el = buildWarningModal();
          warningShown = true;
          if (countdownSpan) {
            countdownSpan.textContent = String(Math.max(0, remainingSec));
          }
          el.classList.add('is-open');
        };

        const hideWarningModal = () => {
          warningShown = false;
          if (modalEl) {
            modalEl.classList.remove('is-open');
          }
        };

        // Listen to user interactions on the page.
        ['mousedown', 'mousemove', 'keydown', 'wheel', 'touchstart', 'pointerdown'].forEach((evt) => {
          window.addEventListener(evt, () => recordActivity(false), { passive: true });
        });

        // Also hook CKEditor 5 instances so typing inside rich editors counts as activity.
        const boundEditors = new WeakSet();
        const bindCkEditors = () => {
          if (!Drupal.CKEditor5Instances) return;
          Drupal.CKEditor5Instances.forEach((editor) => {
            if (editor && editor.model && editor.model.document && !boundEditors.has(editor)) {
              boundEditors.add(editor);
              editor.model.document.on('change:data', () => recordActivity(false));
            }
          });
        };
        bindCkEditors();

        // Sync activity across multiple open tabs of the same browser.
        window.addEventListener('storage', (e) => {
          if (e.key === STORAGE_KEY && e.newValue) {
            const ts = parseInt(e.newValue, 10);
            if (!Number.isNaN(ts) && ts > lastActiveAt) {
              lastActiveAt = ts;
              if (warningShown && Date.now() - lastActiveAt < timeoutMs - warningMs) {
                hideWarningModal();
              }
            }
          }
        });

        // Check inactivity every 1 second.
        window.setInterval(() => {
          if (loggingOut) return;
          bindCkEditors();

          try {
            const sharedTs = parseInt(window.localStorage.getItem(STORAGE_KEY) || '0', 10);
            if (!Number.isNaN(sharedTs) && sharedTs > lastActiveAt) {
              lastActiveAt = sharedTs;
            }
          } catch (e) {}

          const now = Date.now();
          const idleMs = now - lastActiveAt;
          const remainingMs = timeoutMs - idleMs;

          if (remainingMs <= 0) {
            triggerAutoLogout(false);
            return;
          }

          if (remainingMs <= warningMs) {
            showWarningModal(Math.ceil(remainingMs / 1000));
          } else if (warningShown) {
            hideWarningModal();
          }

          if (dirtySinceLastPing && now - lastPingAt >= PING_INTERVAL_MS) {
            sendKeepAlivePing();
          }
        }, 1000);
      });
    }
  };

})(Drupal, drupalSettings, once);
