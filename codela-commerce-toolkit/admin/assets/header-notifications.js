(function ($) {
  'use strict';
  $(function () {
    if (window.codelaHeaderNotificationPoller || typeof codelaHeaderNotifications === 'undefined') return;
    var config = codelaHeaderNotifications;
    if (!config.ajaxUrl || !config.nonce || !document.querySelector('.cdl-header-notif__btn')) return;
    window.codelaHeaderNotificationPoller = true;
    var interval = 30000, timer = null, request = null, failures = 0, stopped = false;
    var nextAt = Date.now() + interval, latest = null;

    function render(data) {
      document.querySelectorAll('.cdl-header-notif__btn').forEach(function (button) {
        button.setAttribute('aria-label', data.label);
        var badge = button.querySelector('.cdl-iconbtn__badge');
        if (data.count === 0) {
          if (badge) badge.remove();
        } else {
          if (!badge) {
            badge = document.createElement('span');
            badge.setAttribute('aria-hidden', 'true');
            button.appendChild(badge);
          }
          badge.className = 'cdl-iconbtn__badge' + (data.count >= 100 ? ' cdl-iconbtn__badge--large' : data.count >= 10 ? ' cdl-iconbtn__badge--medium' : '');
          badge.textContent = String(data.count);
        }
        var label = button.querySelector('.cdl-sidebar-popup-action-label');
        if (label) label.textContent = data.label;
      });
    }

    function schedule() {
      window.clearTimeout(timer);
      timer = null;
      if (stopped || document.hidden || request) return;
      timer = window.setTimeout(poll, Math.max(0, nextAt - Date.now()));
    }

    function failed() {
      failures = Math.min(failures + 1, 4);
      nextAt = Date.now() + Math.min(300000, interval * Math.pow(2, failures));
    }

    function poll() {
      timer = null;
      if (stopped || document.hidden || request) return;
      if (!document.querySelector('.codela-wrap .cdl-header-notif__btn')) {
        nextAt = Date.now() + interval;
        schedule();
        return;
      }
      request = $.ajax({
        url: config.ajaxUrl, type: 'POST', dataType: 'json', timeout: 15000,
        data: { action: 'codela_header_notification_count', nonce: config.nonce }
      }).done(function (response) {
        var data = response && response.success && response.data;
        if (!data || !Number.isSafeInteger(data.count) || data.count < 0 || typeof data.label !== 'string') {
          failed();
          return;
        }
        failures = 0;
        nextAt = Date.now() + interval;
        latest = data;
        render(data);
      }).fail(function (xhr) {
        // Logged-out WordPress AJAX dispatch returns 400 / 0 for authenticated-only actions.
        if (xhr.status === 401 || xhr.status === 403 || (xhr.status === 400 && String(xhr.responseText).trim() === '0')) stopped = true;
        else failed();
      }).always(function () {
        request = null;
        schedule();
      });
    }

    document.addEventListener('visibilitychange', schedule);
    window.addEventListener('focus', schedule);
    window.addEventListener('pageshow', schedule);
    window.addEventListener('pagehide', function () { window.clearTimeout(timer); });
    $(document).on('codela:page-init.cdlHeaderNotifications', function () {
      if (latest) render(latest);
      schedule();
    });
    schedule();
  });
})(jQuery);
