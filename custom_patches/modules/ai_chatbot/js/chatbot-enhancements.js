/**
 * @file
 * Enhances 小星 (<deep-chat>) messages inside its Shadow DOM:
 * 1) Renders ```plotly JSON code blocks into interactive Plotly.js charts.
 * 2) Makes all lab post citations (/node/{nid}, /forum/{tid}) cleanly clickable.
 */
(function (Drupal, once) {
  'use strict';

  function injectShadowStyles(shadowRoot) {
    if (shadowRoot.querySelector('#eln-deepchat-enhance-style')) {
      return;
    }
    const style = document.createElement('style');
    style.id = 'eln-deepchat-enhance-style';
    style.textContent = `
      a[href^="/node/"],
      a[href^="/forum/"],
      a.eln-chat-post-link {
        color: #2dd4bf !important;
        text-decoration: underline !important;
        text-underline-offset: 2px;
        font-weight: 600 !important;
        cursor: pointer !important;
        padding: 1px 4px;
        border-radius: 4px;
        background: rgba(45, 212, 191, 0.12);
        transition: background 0.15s ease, color 0.15s ease;
      }
      a[href^="/node/"]:hover,
      a[href^="/forum/"]:hover,
      a.eln-chat-post-link:hover {
        color: #99f6e4 !important;
        background: rgba(45, 212, 191, 0.24);
      }
      .eln-plotly-wrap {
        position: relative;
        margin: 10px 0;
        padding: 10px 10px 6px;
        border-radius: 12px;
        background: #ffffff !important;
        border: 1px solid #cbd5e1;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.14);
        overflow: hidden;
        width: 100%;
        box-sizing: border-box;
      }
      .eln-plotly-chart {
        position: relative;
        width: 100%;
        min-height: 300px;
        background: #ffffff !important;
      }
      /* Plotly modebar CSS inside Shadow DOM (Plotly injects its own CSS into document.head) */
      .eln-plotly-wrap .modebar-container {
        position: absolute !important;
        top: 2px !important;
        right: 4px !important;
        z-index: 20 !important;
        width: auto !important;
      }
      .eln-plotly-wrap .modebar {
        display: flex !important;
        flex-direction: row !important;
        align-items: center !important;
        gap: 4px !important;
        background: rgba(255, 255, 255, 0.92) !important;
        border: 1px solid #e2e8f0 !important;
        border-radius: 8px !important;
        padding: 2px 6px !important;
      }
      .eln-plotly-wrap .modebar-group {
        display: inline-flex !important;
        flex-direction: row !important;
        align-items: center !important;
        gap: 2px !important;
        padding: 0 3px !important;
      }
      .eln-plotly-wrap .modebar-btn {
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
        width: 24px !important;
        height: 24px !important;
        padding: 2px !important;
        cursor: pointer !important;
        border-radius: 4px !important;
      }
      .eln-plotly-wrap .modebar-btn:hover {
        background: #f0fdfa !important;
      }
      .eln-plotly-wrap .modebar-btn svg {
        width: 15px !important;
        height: 15px !important;
      }
      .eln-plotly-wrap .modebar-btn path {
        fill: #475569 !important;
      }
      .eln-plotly-wrap .modebar-btn:hover path {
        fill: #0d9488 !important;
      }
      img.avatar,
      .avatar-container img {
        border-radius: 50% !important;
        object-fit: cover !important;
      }
    `;
    shadowRoot.appendChild(style);
  }

  function tryParsePlotlySpec(rawText) {
    if (!rawText) return null;
    const text = rawText.trim();
    if (!text.startsWith('{') || !text.endsWith('}')) {
      return null;
    }
    try {
      const parsed = JSON.parse(text);
      if (parsed && Array.isArray(parsed.data) && parsed.data.length > 0) {
        return parsed;
      }
    } catch (e) {
      return null;
    }
    return null;
  }

  function renderPlotlyBlocks(shadowRoot) {
    if (typeof window.Plotly === 'undefined') {
      return;
    }
    const codeBlocks = shadowRoot.querySelectorAll('pre > code:not([data-eln-plotly-done])');
    codeBlocks.forEach((codeEl) => {
      const isPlotlyLang = codeEl.classList.contains('language-plotly') || codeEl.classList.contains('plotly');
      const spec = tryParsePlotlySpec(codeEl.textContent);
      if (!spec && !isPlotlyLang) {
        return;
      }
      if (!spec) {
        return;
      }
      codeEl.setAttribute('data-eln-plotly-done', '1');
      const preEl = codeEl.parentElement;
      if (!preEl) return;

      const wrap = document.createElement('div');
      wrap.className = 'eln-plotly-wrap';
      const chartDiv = document.createElement('div');
      chartDiv.className = 'eln-plotly-chart';
      wrap.appendChild(chartDiv);

      preEl.replaceWith(wrap);

      const userLayout = (spec.layout && typeof spec.layout === 'object') ? spec.layout : {};
      const mergedLayout = Object.assign({}, userLayout, {
        paper_bgcolor: '#ffffff',
        plot_bgcolor: '#ffffff',
        font: Object.assign({ color: '#0f172a', size: 12, family: '-apple-system, BlinkMacSystemFont, "Segoe UI", "Microsoft JhengHei", sans-serif' }, userLayout.font || {}, { color: '#0f172a' }),
        margin: Object.assign({ t: 48, r: 20, b: 48, l: 54 }, userLayout.margin || {}),
        autosize: true,
        height: userLayout.height || 310,
        xaxis: Object.assign({ gridcolor: '#e2e8f0', linecolor: '#94a3b8', zerolinecolor: '#cbd5e1' }, userLayout.xaxis || {}),
        yaxis: Object.assign({ gridcolor: '#e2e8f0', linecolor: '#94a3b8', zerolinecolor: '#cbd5e1' }, userLayout.yaxis || {}),
      });

      try {
        window.Plotly.newPlot(chartDiv, spec.data, mergedLayout, {
          responsive: true,
          displaylogo: false,
          modeBarButtonsToRemove: ['lasso2d', 'select2d'],
        });
      } catch (err) {
        wrap.textContent = 'Chart render error: ' + err.message;
      }
    });
  }

  function enhancePostLinks(shadowRoot) {
    // 0. Unwrap any inline <code>[Title](/ja/node/123)</code> elements into real <a> links.
    shadowRoot.querySelectorAll('code:not(pre > code):not([data-eln-code-checked])').forEach((codeEl) => {
      codeEl.setAttribute('data-eln-code-checked', '1');
      const raw = (codeEl.textContent || '').trim();
      const mdLink = raw.match(/^\[([^\]]+)\]\((\/(?:(?:ja|zh-hant|en)\/)?(?:node|forum|taxonomy\/term)\/\d+[^\s)]*)\)$/i);
      if (mdLink) {
        const a = document.createElement('a');
        a.href = mdLink[2];
        a.textContent = mdLink[1];
        codeEl.replaceWith(a);
      }
    });

    // 1. Ensure existing links to /node/, /forum/, or /taxonomy/term/ (with optional lang prefix) navigate directly in current window
    shadowRoot.querySelectorAll('a[href]:not([data-eln-link-done])').forEach((a) => {
      const href = a.getAttribute('href') || '';
      const localMatch = href.match(/^(?:https?:\/\/[^/]+)?(\/(?:(?:ja|zh-hant|en)\/)?(?:node|forum|taxonomy\/term)\/\d+[^\s]*)$/i);
      if (localMatch) {
        a.setAttribute('href', localMatch[1]);
        a.removeAttribute('target');
        a.classList.add('eln-chat-post-link');
        a.title = Drupal.t('Open this lab post');
        a.addEventListener('click', (e) => {
          e.preventDefault();
          window.location.href = localMatch[1];
        });
      }
      a.setAttribute('data-eln-link-done', '1');
    });

    // 2. Auto-linkify plain text "/node/123" or "Entity ID: 123" inside assistant bubbles
    const bubbles = shadowRoot.querySelectorAll('.ai-message-text:not([data-eln-linkified]), .message-bubble:not([data-eln-linkified])');
    bubbles.forEach((bubble) => {
      // Only linkify text nodes outside of <a>, <pre>, <code>
      const walker = document.createTreeWalker(bubble, NodeFilter.SHOW_TEXT);
      const textNodes = [];
      let n;
      while ((n = walker.nextNode())) {
        if (!n.parentElement) continue;
        if (n.parentElement.closest('a, pre, code, .eln-plotly-wrap')) continue;
        if (/(?:\/node\/\d+|Entity\s*ID\s*[:：]\s*\d+)/i.test(n.nodeValue)) {
          textNodes.push(n);
        }
      }
      textNodes.forEach((textNode) => {
        const frag = document.createDocumentFragment();
        const parts = textNode.nodeValue.split(/(\/node\/\d+|Entity\s*ID\s*[:：]\s*\d+)/gi);
        parts.forEach((part) => {
          const mNode = part.match(/^\/node\/(\d+)$/i);
          const mEnt = part.match(/^Entity\s*ID\s*[:：]\s*(\d+)$/i);
          if (mNode || mEnt) {
            const nid = (mNode || mEnt)[1];
            const link = document.createElement('a');
            link.href = '/node/' + nid;
            link.className = 'eln-chat-post-link';
            link.textContent = mNode ? part : `Post #${nid} →`;
            link.title = Drupal.t('Open this lab post');
            link.addEventListener('click', (e) => {
              e.preventDefault();
              window.location.href = '/node/' + nid;
            });
            link.setAttribute('data-eln-link-done', '1');
            frag.appendChild(link);
          } else if (part) {
            frag.appendChild(document.createTextNode(part));
          }
        });
        textNode.parentNode.replaceChild(frag, textNode);
      });
    });
  }

  function attachToDeepChat(deepChatEl) {
    const startObserver = () => {
      const sr = deepChatEl.shadowRoot;
      if (!sr) {
        setTimeout(startObserver, 250);
        return;
      }
      injectShadowStyles(sr);
      renderPlotlyBlocks(sr);
      enhancePostLinks(sr);

      let scheduled = false;
      const observer = new MutationObserver(() => {
        if (scheduled) return;
        scheduled = true;
        requestAnimationFrame(() => {
          scheduled = false;
          renderPlotlyBlocks(sr);
          enhancePostLinks(sr);
        });
      });
      observer.observe(sr, { childList: true, subtree: true });
    };
    startObserver();
  }

  Drupal.behaviors.elnChatbotEnhancements = {
    attach: function (context) {
      once('eln-chatbot-enhancements', 'deep-chat', context).forEach((el) => {
        attachToDeepChat(el);
      });
    }
  };
})(Drupal, once);
