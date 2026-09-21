(function (window, document) {
  'use strict';

  document.addEventListener('click', function (event) {
    var target = event.target;
    if (!target || typeof target.closest !== 'function') return;

    var trigger = target.closest(
      '.cdl-ops__trigger, .cdl-order-action[data-cdl-action="helpdesk"]'
    );
    if (!trigger) return;

    var wrap = trigger.closest('.cdl-ops, .cdl-order-panel');
    var isOrderPanelTrigger = trigger.matches('.cdl-order-action[data-cdl-action="helpdesk"]');
    if (
      !wrap
      || (!isOrderPanelTrigger && wrap.getAttribute('data-cdl-section') !== 'helpdesk')
    ) return;

    var card = isOrderPanelTrigger
      ? wrap.querySelector('[data-cdl-modal="helpdesk"] [data-codela-ticket-read]')
      : wrap.querySelector('[data-codela-ticket-read]');
    if (!card || card.dataset.codelaReadSent) return;

    var settings = window.CodelaHelpdeskFrontend || {};
    if (!settings.ajaxUrl) return;

    card.dataset.codelaReadSent = '1';
    var data = new window.URLSearchParams();
    data.append('action', 'codela_helpdesk_mark_read');
    data.append('ticket_id', card.getAttribute('data-codela-ticket-read'));
    data.append('_wpnonce', card.getAttribute('data-codela-read-nonce'));

    window.fetch(settings.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: data.toString()
    }).then(function (response) {
      if (!response.ok) throw new Error('Unable to mark the ticket as read.');
      return response.json();
    }).then(function (payload) {
      if (!payload || payload.success !== true) {
        throw new Error('Unable to mark the ticket as read.');
      }
      card.classList.remove('has-unread');
      wrap.querySelectorAll('.cdl-unread-dot,.cdl-ops__unread-dot').forEach(function (dot) {
        dot.remove();
      });
      wrap.querySelectorAll('.cdl-ops__notification-icon.is-unread').forEach(function (icon) {
        icon.classList.remove('is-unread');
      });
    }).catch(function () {
      delete card.dataset.codelaReadSent;
    });
  });

  function initTicketForm() {
    var type = document.getElementById('codela_ticket_type');
    var subject = document.getElementById('codela_ticket_subject');
    var rmaFields = document.getElementById('codela_rma_fields');
    if (!type || !subject) return;

    var subjectMap = {};
    try {
      subjectMap = JSON.parse(type.getAttribute('data-subject-map') || '{}');
    } catch (_error) {
      subjectMap = {};
    }

    function fillSubjects() {
      var list = subjectMap[type.value] || {};
      var previous = subject.value;
      subject.innerHTML = '';
      Object.keys(list).forEach(function (key) {
        var option = document.createElement('option');
        option.value = key;
        option.textContent = list[key];
        subject.appendChild(option);
      });
      if (Object.prototype.hasOwnProperty.call(list, previous)) {
        subject.value = previous;
      }
    }

    function toggleRmaFields() {
      if (rmaFields) {
        rmaFields.style.display = type.value === 'return' || type.value === 'exchange' ? 'block' : 'none';
      }
    }

    type.addEventListener('change', function () {
      fillSubjects();
      toggleRmaFields();
    });
    fillSubjects();
    toggleRmaFields();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initTicketForm);
  } else {
    initTicketForm();
  }
})(window, document);
