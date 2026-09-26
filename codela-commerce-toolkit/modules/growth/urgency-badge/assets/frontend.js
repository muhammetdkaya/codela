(function (window, document) {
  'use strict';

  var config = window.CodelaUrgencyBadge || {};
  var units = config.units || { d: 'd', h: 'h', m: 'm', s: 's' };

  function format(remaining) {
    var d = Math.floor(remaining / 86400); remaining -= d * 86400;
    var h = Math.floor(remaining / 3600); remaining -= h * 3600;
    var m = Math.floor(remaining / 60);
    var s = remaining - m * 60;
    // Digital clock (05:59:58); days, if any, keep their short unit (1d 05:59:58).
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    var clock = pad(h) + ':' + pad(m) + ':' + pad(s);
    return d > 0 ? d + units.d + ' ' + clock : clock;
  }

  function storageGet(key) {
    try { return window.localStorage ? parseInt(window.localStorage.getItem(key), 10) : 0; }
    catch (e) { return 0; }
  }

  function storageSet(key, value) {
    try { if (window.localStorage) window.localStorage.setItem(key, String(value)); }
    catch (e) { /* ignore */ }
  }

  function bind(node) {
    var fixed = parseInt(node.getAttribute('data-deadline'), 10) || 0;
    var evgHours = parseInt(node.getAttribute('data-evergreen-hours'), 10) || 0;
    var evgKey = 'codela_ub_evg:' + window.location.pathname;
    var deadline = fixed;

    if (!fixed && evgHours) {
      deadline = storageGet(evgKey);
      var now = Math.floor(Date.now() / 1000);
      if (!deadline || deadline <= now) {
        deadline = now + evgHours * 3600;
        storageSet(evgKey, deadline);
      }
    }
    if (!deadline) return;

    var tick = function () {
      var now = Math.floor(Date.now() / 1000);
      var remaining = deadline - now;
      if (remaining <= 0) {
        if (evgHours && !fixed) {
          deadline = now + evgHours * 3600; // evergreen loops per visitor
          storageSet(evgKey, deadline);
          node.textContent = format(evgHours * 3600);
          return;
        }
        node.textContent = format(0);
        window.clearInterval(node._cdlTimer);
        var item = node.closest ? node.closest('.cdl-ub-timer') : null;
        if (item) item.style.display = 'none';
        return;
      }
      node.textContent = format(remaining);
    };

    tick();
    node._cdlTimer = window.setInterval(function () {
      if (!document.body.contains(node)) {
        window.clearInterval(node._cdlTimer);
        return;
      }
      tick();
    }, 1000);
  }

  function init() {
    var nodes = document.querySelectorAll('.cdl-ub-countdown');
    for (var i = 0; i < nodes.length; i++) {
      bind(nodes[i]);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})(window, document);
