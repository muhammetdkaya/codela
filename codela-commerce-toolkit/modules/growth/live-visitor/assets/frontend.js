(function (window, document) {
  'use strict';

  var settings = window.CodelaLiveVisitor || {};
  var container;
  var intervalId;

  function visitorId() {
    var key = 'codela_live_visitor_id';
    try {
      var existing = window.localStorage ? window.localStorage.getItem(key) : '';
      if (existing && existing.length >= 12) return existing;
      var generated = window.crypto && window.crypto.getRandomValues
        ? Array.prototype.map.call(window.crypto.getRandomValues(new Uint8Array(16)), function (number) { return ('0' + number.toString(16)).slice(-2); }).join('')
        : String(Date.now()) + String(Math.random()).slice(2);
      if (window.localStorage) window.localStorage.setItem(key, generated);
      return generated;
    } catch (_error) {
      return String(Date.now()) + String(Math.random()).slice(2);
    }
  }

  function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function (character) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[character];
    });
  }

  function buildHtml(count) {
    var parts = String(settings.text || '').split('{n}');
    var text = escapeHtml(parts[0] || '') + '<strong>' + escapeHtml(count) + '</strong>' + escapeHtml(parts.slice(1).join('{n}') || '');
    // Single token-driven markup — the active design language (from the Conversion
    // Tools parent module) skins the dot, background, border and casing via CSS.
    return '<div class="cdl-lv cdl-ct-w"><span class="cdl-lv-dot" aria-hidden="true"></span><span class="cdl-lv-text">' + text + '</span></div>';
  }

  function show(count) {
    if (count < Number(settings.minDisplay || 2)) {
      container.hidden = true;
      return;
    }
    var firstDisplay = container.hidden;
    container.innerHTML = buildHtml(count);
    if (firstDisplay) {
      container.style.opacity = '0';
      container.hidden = false;
      window.setTimeout(function () { container.style.transition = 'opacity .4s'; container.style.opacity = '1'; }, 30);
    }
  }

  function ping() {
    if (document.hidden || !settings.pingUrl) return;
    window.fetch(settings.pingUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ visitor_id: visitorId() })
    }).then(function (response) { return response.json(); })
      .then(function (data) { if (data && typeof data.count === 'number') show(data.count); })
      .catch(function () {});
  }

  // Placement is chosen per widget in the settings. When the urgency badges land
  // right next to this counter, join their row so all pills wrap as one group
  // with a single gap; otherwise the counter stays where it was placed.
  function joinUrgencyRow() {
    var next = container.nextElementSibling;
    var prev = container.previousElementSibling;
    if (next && next.id === 'codela-urgency-badge') {
      next.insertBefore(container, next.firstChild);
    } else if (prev && prev.id === 'codela-urgency-badge') {
      prev.appendChild(container);
    }
  }

  function init() {
    container = document.getElementById('codela-live-visitor-container');
    if (!container) return;
    joinUrgencyRow();
    ping();
    intervalId = window.setInterval(function () {
      if (!document.body.contains(container)) {
        window.clearInterval(intervalId);
        return;
      }
      ping();
    }, 90000);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})(window, document);
