/* Delivery Estimate — live countdown to the last order time.
 * The deadline is an absolute timestamp, so cached pages still count down
 * correctly. When it passes, the widget swaps to the after-cut-off state the
 * server embedded (data-after), without a reload. */
(function (window, document) {
  'use strict';
  var cfg = window.CodelaDeliveryEta || {};
  var hm = cfg.hm || '%1$d h %2$d min';
  var mm = cfg.m || '%d min';

  function label(seconds) {
    var minutes = Math.max(1, Math.ceil(seconds / 60));
    if (minutes >= 60) {
      return hm.replace('%1$d', Math.floor(minutes / 60)).replace('%2$d', minutes % 60);
    }
    return mm.replace('%d', minutes);
  }

  function tick() {
    var now = Math.floor(Date.now() / 1000);
    document.querySelectorAll('#codela-delivery-eta').forEach(function (box) {
      var timer = box.querySelector('.cdl-de-timer[data-deadline]');
      if (!timer) return;
      var left = parseInt(timer.getAttribute('data-deadline'), 10) - now;
      if (left > 0) {
        timer.textContent = label(left);
        return;
      }
      var mark = box.querySelector('.cdl-de-mark[data-after]');
      if (mark) {
        box.innerHTML = mark.getAttribute('data-after');
      } else {
        var suffix = box.querySelector('.cdl-de-left');
        if (suffix) suffix.remove(); else timer.remove();
      }
    });
  }

  function start() {
    tick();
    window.setInterval(tick, 20000);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})(window, document);
