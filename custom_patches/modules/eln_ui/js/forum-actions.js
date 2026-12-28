/** Decorate existing authorized links; do not create new actions or endpoints. */
((Drupal, once) => {
  'use strict';
  const icons = {
    create: '<path d="M12 5v14M5 12h14"/>',
    reply: '<path d="m9 5-6 6 6 6M3 11h11a7 7 0 0 1 7 7v2"/>',
    edit: '<path d="m16 3 5 5-12 12-6 1 1-6L16 3Zm-2 2 5 5"/>',
    delete: '<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>',
    view: '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    revisions: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>',
    share: '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4m0-11-6.8 4"/>',
    pdf: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M12 18v-6m-3 3 3 3 3-3"/>',
    print: '<path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>'
  };
  const stripLangPrefix = (p) => (p || '').replace(/^\/(?:ja|zh-hant|en)(?=\/|$)/, '') || '/';
  Drupal.behaviors.elnForumActions = {
    attach(context) {
      const topicsHeader = document.querySelector('.forums-card-view .forum-topics-header');
      const selector = '.tabs a, a.button-action, a[href*="/comment/reply/"], .comment a[href$="/edit"], .comment a[href$="/delete"], .comment__links a';
      once('eln-forum-action', selector, context).forEach((link) => {
        if (!link.closest('#sidebar-box-main')) return;
        const url = new URL(link.href);
        if (url.origin !== window.location.origin) return;
        const path = stripLangPrefix(url.pathname);
        let type;
        let name;
        if (/^\/node\/add\/forum$/.test(path)) {
          type = 'create'; name = Drupal.t('New post');
        }
        else if (/^\/comment\/reply\/node\//.test(path)) {
          type = 'reply'; name = link.closest('.comment') ? Drupal.t('Reply to comment') : Drupal.t('Reply to post');
        }
        else if (/^\/node\/\d+\/edit$/.test(path)) {
          type = 'edit'; name = Drupal.t('Edit');
        }
        else if (/^\/node\/\d+\/delete$/.test(path)) {
          type = 'delete'; name = Drupal.t('Delete');
        }
        else if (/^\/node\/\d+\/revisions$/.test(path)) {
          type = 'revisions'; name = Drupal.t('Version History');
        }
        else if (/^\/comment\/\d+\/edit$/.test(path)) {
          type = 'edit'; name = Drupal.t('Edit reply');
        }
        else if (/^\/comment\/\d+\/delete$/.test(path)) {
          type = 'delete'; name = Drupal.t('Delete reply');
        }
        else if (/^\/(node|comment)\/\d+$/.test(path) && link.closest('.tabs')) {
          type = 'view'; name = Drupal.t('View');
        }
        if (!type) return;
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('fill', 'none');
        icon.setAttribute('stroke', 'currentColor');
        icon.setAttribute('stroke-width', '1.8');
        icon.setAttribute('stroke-linecap', 'round');
        icon.setAttribute('stroke-linejoin', 'round');
        icon.setAttribute('aria-hidden', 'true');
        icon.setAttribute('focusable', 'false');
        icon.innerHTML = icons[type];
        const text = document.createElement('span');
        text.textContent = name;
        link.replaceChildren(icon, text);
        link.classList.add('eln-action', `eln-action--${type}`);
        link.setAttribute('aria-label', name);
        link.title = name;
        link.dataset.label = name;
        if (link.closest('.tabs') || link.closest('.comment, article.comment')) {
          link.classList.add('eln-action--icon-only');
          link.closest('ul')?.classList.add('eln-inline-action-icons');
        }
        if (type === 'create' && topicsHeader) {
          const oldItem = link.closest('li');
          const oldList = oldItem?.parentElement;
          link.classList.add('eln-action--icon-only');
          topicsHeader.append(link);
          oldItem?.remove();
          if (oldList && !oldList.children.length) oldList.remove();
        }
        link.closest('li')?.classList.add('eln-action-item');
      });

      // Ensure a tabs list exists on full post/album pages even when the viewer
      // does not have Edit/Delete permissions, so Reply / Share / PDF / Print always appear.
      if (
        document.querySelector('article.node--view-mode-full') &&
        !document.querySelector('#sidebar-box-main nav.tabs ul') &&
        !document.querySelector('#sidebar-box-main ul.eln-inline-action-icons')
      ) {
        const mainRegion = document.querySelector('#sidebar-box-main');
        if (mainRegion) {
          const fallbackNav = document.createElement('nav');
          fallbackNav.className = 'tabs';
          fallbackNav.hidden = true;
          fallbackNav.append(document.createElement('ul'));
          mainRegion.prepend(fallbackNav);
        }
      }

      // Simplify the local-tasks bar on full post/album pages:
      // 1) Remove the redundant "View" icon when already viewing the node.
      // 2) Move "Reply to post" into the same compact icon bar (if present).
      // 3) Append the "Share to Lab Members" icon button (if share box exists).
      once('eln-tabs-share', '#sidebar-box-main nav.tabs ul', context).forEach((tabsList) => {
        const isFullNode = Boolean(document.querySelector('article.node--view-mode-full'));
        if (isFullNode) {
          tabsList.querySelectorAll('a.eln-action--view').forEach((viewLink) => {
            viewLink.closest('li')?.remove();
          });
        }

        const replyLink = Array.from(
          document.querySelectorAll('article.node--view-mode-full a.eln-action--reply[href*="/comment/reply/node/"]')
        ).find((a) => !a.closest('.comment, article.comment'));
        if (replyLink) {
          const oldItem = replyLink.closest('li');
          const oldList = oldItem?.parentElement;
          replyLink.classList.add('eln-action--icon-only');
          replyLink.title = Drupal.t('Reply to post');
          replyLink.dataset.label = Drupal.t('Reply');
          const li = document.createElement('li');
          li.className = 'eln-action-item';
          li.append(replyLink);
          tabsList.prepend(li);
          oldItem?.remove();
          if (oldList && !oldList.children.length) oldList.remove();
        }
        else if (document.querySelector('article.node--type-forum.node--view-mode-full') && !tabsList.querySelector('a.eln-action--reply')) {
          // Ensure Reply icon always appears on forum posts even when Drupal hides comment-add link.
          const nidMatchForReply = stripLangPrefix(window.location.pathname).match(/^\/node\/(\d+)/);
          if (nidMatchForReply) {
            const inlineCommentForm = document.querySelector('form.comment-form, form.eln-forum-reply-form, #comment-form');
            const li = document.createElement('li');
            li.className = 'eln-action-item';
            const a = document.createElement('a');
            a.href = inlineCommentForm ? '#comment-form' : Drupal.url(`comment/reply/node/${nidMatchForReply[1]}/comment_forum`);
            a.className = 'eln-action eln-action--reply eln-action--icon-only';
            a.setAttribute('aria-label', Drupal.t('Reply to post'));
            a.title = Drupal.t('Reply to post');
            a.dataset.label = Drupal.t('Reply');
            const rIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            rIcon.setAttribute('viewBox', '0 0 24 24');
            rIcon.setAttribute('fill', 'none');
            rIcon.setAttribute('stroke', 'currentColor');
            rIcon.setAttribute('stroke-width', '1.8');
            rIcon.setAttribute('stroke-linecap', 'round');
            rIcon.setAttribute('stroke-linejoin', 'round');
            rIcon.setAttribute('aria-hidden', 'true');
            rIcon.innerHTML = icons.reply;
            const rSpan = document.createElement('span');
            rSpan.textContent = Drupal.t('Reply to post');
            a.append(rIcon, rSpan);
            if (inlineCommentForm) {
              a.addEventListener('click', (e) => {
                e.preventDefault();
                inlineCommentForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                inlineCommentForm.querySelector('textarea, [contenteditable="true"]')?.focus();
              });
            }
            li.append(a);
            tabsList.prepend(li);
          }
        }

        const shareBox = document.querySelector('.eln-share-node-box');
        if (shareBox) {
          const li = document.createElement('li');
          li.className = 'eln-action-item';
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'eln-action eln-action--share eln-action--icon-only';
          btn.setAttribute('aria-label', Drupal.t('Share to Lab Members'));
          btn.title = Drupal.t('Share to Lab Members');
          btn.dataset.label = Drupal.t('Share');
          const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
          icon.setAttribute('viewBox', '0 0 24 24');
          icon.setAttribute('fill', 'none');
          icon.setAttribute('stroke', 'currentColor');
          icon.setAttribute('stroke-width', '1.8');
          icon.setAttribute('stroke-linecap', 'round');
          icon.setAttribute('stroke-linejoin', 'round');
          icon.setAttribute('aria-hidden', 'true');
          icon.innerHTML = icons.share;
          const span = document.createElement('span');
          span.textContent = Drupal.t('Share');
          btn.append(icon, span);
          btn.addEventListener('click', () => {
            shareBox.open = true;
            shareBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
          });
          li.append(btn);
          tabsList.append(li);
        }

        // Append Version History (Revisions), Download PDF & Direct Print icon buttons on full post/album pages.
        if (isFullNode) {
          const nidMatch = stripLangPrefix(window.location.pathname).match(/^\/node\/(\d+)/);
          if (nidMatch && !tabsList.querySelector('a.eln-action--revisions')) {
            const revLi = document.createElement('li');
            revLi.className = 'eln-action-item';
            const revLink = document.createElement('a');
            revLink.href = Drupal.url(`node/${nidMatch[1]}/revisions`);
            revLink.className = 'eln-action eln-action--revisions eln-action--icon-only';
            revLink.setAttribute('aria-label', Drupal.t('Version History'));
            revLink.title = Drupal.t('Version History');
            revLink.dataset.label = Drupal.t('Version History');
            const revIcon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            revIcon.setAttribute('viewBox', '0 0 24 24');
            revIcon.setAttribute('fill', 'none');
            revIcon.setAttribute('stroke', 'currentColor');
            revIcon.setAttribute('stroke-width', '1.8');
            revIcon.setAttribute('stroke-linecap', 'round');
            revIcon.setAttribute('stroke-linejoin', 'round');
            revIcon.setAttribute('aria-hidden', 'true');
            revIcon.innerHTML = icons.revisions;
            const revSpan = document.createElement('span');
            revSpan.textContent = Drupal.t('Version History');
            revLink.append(revIcon, revSpan);
            revLi.append(revLink);
            tabsList.append(revLi);
          }

          const makeIconBtn = (type, label, onClick) => {
            const li = document.createElement('li');
            li.className = 'eln-action-item';
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `eln-action eln-action--${type} eln-action--icon-only`;
            btn.setAttribute('aria-label', label);
            btn.title = label;
            btn.dataset.label = label;
            const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            icon.setAttribute('viewBox', '0 0 24 24');
            icon.setAttribute('fill', 'none');
            icon.setAttribute('stroke', 'currentColor');
            icon.setAttribute('stroke-width', '1.8');
            icon.setAttribute('stroke-linecap', 'round');
            icon.setAttribute('stroke-linejoin', 'round');
            icon.setAttribute('aria-hidden', 'true');
            icon.innerHTML = icons[type];
            const span = document.createElement('span');
            span.textContent = label;
            btn.append(icon, span);
            btn.addEventListener('click', () => onClick(btn));
            li.append(btn);
            return li;
          };

          tabsList.append(makeIconBtn('pdf', Drupal.t('Download PDF'), (btn) => {
            const article = document.querySelector('article.node--view-mode-full');
            const content = article?.querySelector(':scope > .node__content');
            if (!content || typeof window.html2pdf !== 'function') {
              window.print();
              return;
            }
            const titleEl = document.querySelector('#page-title h1.page-title-text');
            const rawTitle = (titleEl?.textContent || document.title || 'AiELN-Post').trim();
            const safeFilename = rawTitle.replace(/[\\/:*?"<>|]+/g, '_').slice(0, 80) + '.pdf';
            const metaText = (document.querySelector('.eln-forum-post-information .node__meta, article .node__meta')?.textContent || '').replace(/\s+/g, ' ').trim();
            const crumbs = Array.from(document.querySelectorAll('#breadcrumb .breadcrumb-menu li'))
              .filter((li) => !li.hidden)
              .map((li) => li.textContent.trim())
              .filter(Boolean)
              .join(' / ');

            const wrapper = document.createElement('div');
            wrapper.style.cssText = 'font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Microsoft JhengHei","PingFang TC",sans-serif;color:#0f172a;background:#ffffff;padding:8px 4px;line-height:1.65;font-size:13.5px;';

            const headerDiv = document.createElement('div');
            headerDiv.style.cssText = 'border-bottom:2px solid #0d9488;padding-bottom:10px;margin-bottom:16px;';
            headerDiv.innerHTML = `
              <div style="font-size:11px;font-weight:700;letter-spacing:0.06em;color:#0d9488;text-transform:uppercase;margin-bottom:4px;">AiELN · Electronic Lab Notebook</div>
              <h1 style="margin:0 0 6px;font-size:20px;line-height:1.3;color:#0f172a;">${rawTitle.replace(/</g, '&lt;')}</h1>
              <div style="font-size:12px;color:#475569;">${[crumbs, metaText].filter(Boolean).join(' &nbsp;|&nbsp; ').replace(/</g, '&lt;')}</div>
            `;

            const bodyClone = content.cloneNode(true);
            bodyClone.querySelectorAll('.eln-share-node-form, .eln-share-node-box, .eln-album-quick-upload, .flag-bookmark, .links, form.comment-form, form.eln-forum-reply-form, [hidden]').forEach((el) => el.remove());

            wrapper.append(headerDiv, bodyClone);

            btn.disabled = true;
            btn.style.opacity = '0.55';
            window.html2pdf()
              .set({
                margin: [14, 14, 16, 14],
                filename: safeFilename,
                image: { type: 'jpeg', quality: 0.96 },
                html2canvas: { scale: 2, useCORS: true, logging: false },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
                pagebreak: { mode: ['avoid-all', 'css', 'legacy'] }
              })
              .from(wrapper)
              .save()
              .finally(() => {
                btn.disabled = false;
                btn.style.opacity = '';
              });
          }));

          tabsList.append(makeIconBtn('print', Drupal.t('Print'), () => {
            window.print();
          }));
        }
      });

      document.querySelectorAll('article.node--type-forum.node--view-mode-full:not(.eln-forum-post-enhanced)').forEach((article) => {
        const header = article.querySelector(':scope > .node__header');
        const content = article.querySelector(':scope > .node__content');
        if (!content) return;

        const forum = content.querySelector(':scope > .field--name-taxonomy-forums');
        const meta = header?.querySelector('.node__meta');
        const reply = Array.from(
          content.querySelectorAll('a.eln-action--reply[href*="/comment/reply/node/"]')
        ).find((a) => !a.closest('.comment, article.comment'));
        const bookmark = content.querySelector(':scope > .flag-bookmark, :scope > .field--name-flag-bookmark');
        if (!forum && !meta && !reply && !bookmark) return;

        const toolbar = document.createElement('div');
        toolbar.className = 'eln-forum-post-toolbar';
        const information = document.createElement('div');
        information.className = 'eln-forum-post-information';
        const actions = document.createElement('div');
        actions.className = 'eln-forum-post-actions';

        // The forum is already shown in the breadcrumb, so do not repeat it.
        if (forum) forum.hidden = true;
        if (meta) {
          const authorImgBox = meta.querySelector('.node__author-image');
          const authorImg = authorImgBox?.querySelector('img');
          if (authorImg && authorImg.getAttribute('src')) {
            // Keep ONLY the clean avatar image and strip stray compact-view links (e.g. "Block").
            const cleanImg = authorImg.cloneNode(true);
            cleanImg.removeAttribute('width');
            cleanImg.removeAttribute('height');
            authorImgBox.replaceChildren(cleanImg);
            authorImgBox.removeAttribute('hidden');
            authorImgBox.classList.add('eln-author-avatar');
          }
          else {
            if (authorImgBox) authorImgBox.setAttribute('hidden', '');
            const authorName = (meta.querySelector('.username')?.textContent || '').trim();
            if (authorName && !meta.querySelector('.eln-author-initial')) {
              const badge = document.createElement('span');
              badge.className = 'eln-author-initial';
              badge.setAttribute('aria-hidden', 'true');
              badge.textContent = authorName.charAt(0).toUpperCase();
              meta.prepend(badge);
            }
          }
          information.append(meta);
        }

        if (bookmark) {
          const bookmarkLink = bookmark.querySelector('a');
          if (bookmarkLink) {
            const name = bookmark.classList.contains('action-unflag') ? Drupal.t('Remove bookmark') : Drupal.t('Bookmark');
            const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            icon.setAttribute('viewBox', '0 0 24 24');
            icon.setAttribute('fill', 'none');
            icon.setAttribute('stroke', 'currentColor');
            icon.setAttribute('stroke-width', '1.8');
            icon.setAttribute('aria-hidden', 'true');
            icon.innerHTML = '<path d="M6 3h12v18l-6-4-6 4V3Z"/>';
            const label = document.createElement('span');
            label.className = 'visually-hidden';
            label.textContent = name;
            bookmarkLink.replaceChildren(icon, label);
            bookmarkLink.setAttribute('aria-label', name);
            bookmarkLink.title = name;
          }
          actions.append(bookmark);
        }

        // Merge the top circular icon bar (Reply, Edit, Delete, Version History, Share, PDF, Print)
        // directly into the right side of this single-row post header.
        const tabsNav = document.querySelector('#sidebar-box-main nav.tabs');
        const tabsUl = tabsNav?.querySelector('ul');
        const hasCircularReply = Boolean(tabsUl && tabsUl.querySelector('a.eln-action--reply'));

        if (reply) {
          const oldItem = reply.closest('li');
          const oldList = oldItem?.parentElement;
          if (hasCircularReply) {
            // Circular Reply icon already exists in tabsUl — remove duplicate button.
            reply.remove();
          }
          else {
            actions.append(reply);
          }
          oldItem?.remove();
          if (oldList && !oldList.children.length) oldList.remove();
        }

        if (tabsUl && tabsUl.children.length) {
          tabsUl.classList.add('eln-inline-action-icons');
          actions.append(tabsUl);
          const tabsBlock = tabsNav.closest('section, .block-local-tasks-block') || tabsNav;
          tabsBlock.hidden = true;
        }

        if (information.children.length) toolbar.append(information);
        if (actions.children.length) toolbar.append(actions);
        content.before(toolbar);
        article.classList.add('eln-forum-post-enhanced');

        if (header && !header.textContent.trim() && !header.querySelector('a, button, img, svg')) {
          header.hidden = true;
        }

        const normalize = (value) => value.replace(/\s+/g, ' ').trim();
        const pageTitle = document.querySelector('#page-title h1.page-title-text');
        const titleText = pageTitle ? normalize(pageTitle.textContent) : '';

        // The page title is already the document's H1. Stop the breadcrumb at
        // the forum and omit the duplicated current-page title.
        const currentCrumb = document.querySelector('.breadcrumb-menu > li:last-child');
        if (titleText && currentCrumb && normalize(currentCrumb.textContent) === titleText) {
          currentCrumb.hidden = true;
          currentCrumb.previousElementSibling?.querySelector(':scope > .breadcrumb-sep')?.setAttribute('hidden', '');
        }

        // Imported posts often repeat the node title as their first heading.
        // Preserve only a meaningful suffix such as a journal/source name.
        const body = content.querySelector(':scope > .field--name-body');
        const bodyHeading = body?.querySelector('h1, h2, h3');
        const bodyHeadingText = bodyHeading ? normalize(bodyHeading.textContent) : '';
        if (titleText && bodyHeadingText === titleText) {
          bodyHeading.remove();
        }
        else if (titleText && bodyHeadingText.startsWith(titleText)) {
          let suffix = bodyHeadingText.slice(titleText.length).trim();
          const parenthesized = suffix.match(/^\((.+)\)$/);
          if (parenthesized) suffix = parenthesized[1].trim();
          if (suffix) {
            bodyHeading.textContent = suffix;
            bodyHeading.classList.add('eln-forum-post-source');
          }
          else {
            bodyHeading.remove();
          }
        }
      });

      if (document.body.classList.contains('eln-forum-reply-page')) {
        const post = document.querySelector('article.node--type-forum.node--view-mode-full');
        if (post && !document.querySelector('.eln-reply-context')) {
          const currentCrumb = document.querySelector('.breadcrumb-menu > li:last-child');
          const contextCard = document.createElement('div');
          contextCard.className = 'eln-reply-context';
          const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
          icon.setAttribute('viewBox', '0 0 24 24');
          icon.setAttribute('fill', 'none');
          icon.setAttribute('stroke', 'currentColor');
          icon.setAttribute('stroke-width', '1.8');
          icon.setAttribute('aria-hidden', 'true');
          icon.innerHTML = '<path d="m9 5-6 6 6 6M3 11h11a7 7 0 0 1 7 7v2"/>';
          const text = document.createElement('span');
          const title = currentCrumb?.textContent.trim() || Drupal.t('Forum post');
          text.append(Drupal.t('Replying to'), ' ');
          const strong = document.createElement('strong');
          strong.textContent = title;
          text.append(strong);
          contextCard.append(icon, text);
          post.before(contextCard);
          post.hidden = true;
        }
      }

      document.querySelectorAll('form.eln-forum-reply-form:not(.eln-reply-form-enhanced)').forEach((form) => {
        const iconFor = (path) => {
          const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
          icon.setAttribute('viewBox', '0 0 24 24');
          icon.setAttribute('fill', 'none');
          icon.setAttribute('stroke', 'currentColor');
          icon.setAttribute('stroke-width', '1.8');
          icon.setAttribute('stroke-linecap', 'round');
          icon.setAttribute('stroke-linejoin', 'round');
          icon.setAttribute('aria-hidden', 'true');
          icon.innerHTML = path;
          return icon;
        };

        const subjectLabel = form.querySelector('.form-item-subject-0-value > label, label[for*="subject-0-value"]');
        const bodyLabel = form.querySelector('.field--name-comment-body label');
        if (subjectLabel) subjectLabel.prepend(iconFor('<path d="M4 5h16M4 12h10M4 19h7"/>'));
        if (bodyLabel) bodyLabel.prepend(iconFor('<path d="M21 11a8 8 0 0 1-8 8H7l-4 3V11a8 8 0 1 1 18 0Z"/><path d="M8 9h8M8 13h5"/>'));

        form.querySelectorAll('.field--name-comment-body :is(.filter-wrapper, .js-filter-wrapper)').forEach((wrapper) => {
          if (wrapper.closest('.eln-reply-format')) return;
          const details = document.createElement('details');
          details.className = 'eln-reply-format';
          const summary = document.createElement('summary');
          const select = wrapper.querySelector('select');
          const update = () => {
            const format = select?.options[select.selectedIndex]?.textContent.trim();
            summary.textContent = format ? Drupal.t('Text format: @format', { '@format': format }) : Drupal.t('Text format and help');
          };
          update();
          select?.addEventListener('change', update);
          wrapper.before(details);
          details.append(summary, wrapper);
        });

        const subject = form.querySelector('input[name^="subject"]');
        if (subject && !subject.placeholder) subject.placeholder = Drupal.t('Optional reply subject');
        form.classList.add('eln-reply-form-enhanced');
      });
    }
  };
})(Drupal, once);
