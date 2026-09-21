(function (window) {
  'use strict';

  function parseJsonScript(id, fallback) {
    var el = document.getElementById(id);
    if (!el) {
      return fallback;
    }
    try {
      return JSON.parse(el.textContent || el.innerText || 'null') || fallback;
    } catch (error) {
      return fallback;
    }
  }

  function getCanvasI18n(key, fallback) {
    var settings = window.CodelaCommerceToolkitCanvas || {};
    var i18n = settings && settings.i18n ? settings.i18n : {};
    var value = i18n && Object.prototype.hasOwnProperty.call(i18n, key) ? i18n[key] : '';
    return typeof value === 'string' && value !== '' ? value : fallback;
  }

  function renderFallbackBoard(root, reason) {
    var settings = window.CodelaCommerceToolkitCanvas || {};
    var state = settings.state || parseJsonScript('cdl-canvas-state', { nodes: [], edges: [] });
    var seed = settings.seed || parseJsonScript('cdl-canvas-seed', { nodes: [], edges: [] });
    var source = state && Array.isArray(state.nodes) && state.nodes.length ? state : seed;
    var nodes = Array.isArray(source.nodes) ? source.nodes.slice() : [];
    var edges = Array.isArray(source.edges) ? source.edges.slice() : [];
    var groups = {};

    nodes.forEach(function (node) {
      var key = String(node.group_key || node.event || node.type || 'other');
      if (!groups[key]) {
        groups[key] = [];
      }
      groups[key].push(node);
    });

    var order = Object.keys(groups).sort();
    root.innerHTML = '';

    var shell = document.createElement('div');
    shell.className = 'cdl-rf-shell cdl-rf-shell--fallback';

    var head = document.createElement('div');
    head.className = 'cdl-rf-header';
    head.innerHTML = '<div class="cdl-rf-header__left"><span class="cdl-rf-header__brand">' + getCanvasI18n('canvasOverview', 'Canvas Overview') + '</span></div>' +
      '<div class="cdl-rf-header__centre"><span class="cdl-rf-layout-pill">' + getCanvasI18n('fallbackMode', 'Fallback mode') + '</span></div>' +
      '<div class="cdl-rf-header__right"><span class="cdl-rf-header__feedback cdl-rf-header__feedback--error">' + String(reason || getCanvasI18n('reactFlowUnavailable', 'React Flow unavailable')) + '</span></div>';
    shell.appendChild(head);

    var body = document.createElement('div');
    body.className = 'cdl-rf-fallback-board';

    if (!order.length) {
      var empty = document.createElement('div');
      empty.className = 'cdl-rf-fallback-empty';
      empty.textContent = getCanvasI18n('canvasDataEmpty', 'Canvas data unavailable.');
      body.appendChild(empty);
    } else {
      order.forEach(function (groupKey) {
        var col = document.createElement('section');
        col.className = 'cdl-rf-fallback-column';

        var title = document.createElement('div');
        title.className = 'cdl-rf-fallback-column__title';
        title.innerHTML = '<strong>' + groupKey + '</strong><span>' + String(groups[groupKey].length) + ' ' + getCanvasI18n('nodeCountSuffix', 'node') + '</span>';
        col.appendChild(title);

        groups[groupKey]
          .slice()
          .sort(function (a, b) {
            var aw = a.type === 'trigger' ? 0 : ((a.type === 'filter' || a.type === 'condition') ? 1 : 2);
            var bw = b.type === 'trigger' ? 0 : ((b.type === 'filter' || b.type === 'condition') ? 1 : 2);
            if (aw !== bw) return aw - bw;
            return String(a.label || a.type || '').localeCompare(String(b.label || b.type || ''));
          })
          .forEach(function (node) {
            var card = document.createElement('article');
            card.className = 'cdl-rf-fallback-card cdl-rf-fallback-card--' + String(node.type || 'node');
            var meta = [];
            if (node.event) meta.push(String(node.event));
            if (node.channel) meta.push(String(node.channel));
            if (node.kind) meta.push(String(node.kind));
            if (node.url) meta.push('webhook');
            card.innerHTML = '<div class="cdl-rf-fallback-card__type">' + String(node.type || 'node') + '</div>' +
              '<strong>' + String(node.label || node.type || getCanvasI18n('genericNodeLabel', 'Node')) + '</strong>' +
              '<div class="cdl-rf-fallback-card__meta">' + (meta.join(' - ') || '\u2014') + '</div>';
            col.appendChild(card);
          });

        body.appendChild(col);
      });
    }

    var foot = document.createElement('div');
    foot.className = 'cdl-rf-fallback-foot';
    foot.textContent = getCanvasI18n('nodesLabel', 'Nodes') + ': ' + String(nodes.length) + ' - ' + getCanvasI18n('edgesLabel', 'Edges') + ': ' + String(edges.length);

    shell.appendChild(body);
    shell.appendChild(foot);
    root.appendChild(shell);
  }


  function boot() {
    const root = document.getElementById('cdl-react-flow-app');
    if (!root) {
      return;
    }
// because this can unmount the old tree and cause the UI to disappear on click.
// because this can unmount the old tree and cause the UI to disappear on click.
    if (root.__cdlBooted) {
      return;
    }
    root.__cdlBooted = true;
    if (!window.wp || !window.wp.element || !window.ReactFlow || !window.CdlFlowReactAdapter || !window.CdlFlowReactNodes) {
      renderFallbackBoard(root, getCanvasI18n('reactFlowLoadFailed', 'React Flow could not be loaded.'));
      return;
    }

    const React = window.wp.element;
    const ReactDOM = window.ReactDOM || window.wp.element;
    const Adapter = window.CdlFlowReactAdapter;
    const Ajax = window.CdlFlowReactAjax;
    const ReactFlowLib = window.ReactFlow;

    const {
      ReactFlow,
      ReactFlowProvider,
      Background,
      ControlButton,
      Controls,
      MiniMap,
      addEdge,
      applyNodeChanges,
      applyEdgeChanges,
      useReactFlow,
      MarkerType,
    } = ReactFlowLib;

    function getEventOptions(context) {
      const options = [];
      (context.events || []).forEach(function (group) {
        (group.events || []).forEach(function (event) {
          options.push({
            value: String(event.key || ''),
            label: String(event.label || event.key || ''),
          });
        });
      });
      return options;
    }

    function getOrderStatusOptions(settings) {
      return Array.isArray(settings.orderStatuses)
        ? settings.orderStatuses.map(function (status) {
            return {
              value: String(status.value || ''),
              label: String(status.label || status.value || ''),
            };
          })
        : [];
    }

    function humanize(value) {
      return String(value || '')
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, function (char) {
          return char.toUpperCase();
        });
    }

    function getLogStatus(log) {
      var status = String((log && (log.status || log.type)) || 'failed').toLowerCase();
      if (status === 'error') return 'failed';
      if (status === 'success' || status === 'filtered' || status === 'failed') return status;
      return 'failed';
    }

    function getLogRecipient(log) {
      var value = String((log && (log.recipient_type || log.recipient)) || '').toLowerCase();
      if (value === 'admin' || value === 'customer') return value;
      var haystack = [
        log && log.action,
        log && log.label,
        log && log.node_label,
        log && log.channel,
      ].join(' ').toLowerCase();
      if (haystack.indexOf('admin') !== -1 || haystack.indexOf('yonetici') !== -1) return 'admin';
      if (/email|sms|whatsapp/.test(haystack)) return 'customer';
      return '';
    }

    function groupDeliveryLogs(logs) {
      var groups = {};
      (Array.isArray(logs) ? logs : []).forEach(function (log, index) {
        var key = [
          String((log && log.event) || ''),
          String((log && (log.order_number || log.order_id || log.cart_id)) || ''),
          String((log && log.sent_at) || '').slice(0, 16),
        ].join('|');
        if (!groups[key]) {
          groups[key] = {
            id: key || String(index),
            logs: [],
            success: 0,
            filtered: 0,
            failed: 0,
            recipients: {},
          };
        }
        var status = getLogStatus(log);
        groups[key].logs.push(log);
        groups[key][status] += 1;
        var recipient = getLogRecipient(log || {});
        if (recipient) groups[key].recipients[recipient] = true;
      });
      return Object.keys(groups).map(function (key) {
        var group = groups[key];
        var total = group.logs.length;
        var first = group.logs[0] || {};
        var statusClass = 'success';
        var label = getCanvasI18n('successfulLabel', 'Successful');
        if (group.failed === total) {
          statusClass = 'failed';
          label = getCanvasI18n('failedLabel', 'Failed');
        } else if (group.filtered === total) {
          statusClass = 'filtered';
          label = getCanvasI18n('filteredLabel', 'Filtered');
        } else if (group.failed > 0 || group.filtered > 0) {
          statusClass = group.failed > 0 ? 'failed' : 'filtered';
          label = String(group.success) + '/' + String(total) + ' ' + getCanvasI18n('successfulLowerLabel', 'successful');
        }
        return Object.assign(group, {
          first: first,
          total: total,
          statusClass: statusClass,
          statusLabel: label,
        });
      });
    }

    function getDeliveryLogTitle(log) {
      var channel = String((log && log.channel) || '').toLowerCase();
      var action = String((log && (log.action || log.node_label || log.label)) || '');
      if (action) return action;
      if (channel === 'email') return getCanvasI18n('channelEmail', 'Email');
      if (channel === 'sms') return getCanvasI18n('channelSms', 'SMS');
      if (channel === 'whatsapp') return getCanvasI18n('channelWhatsApp', 'WhatsApp');
      return getCanvasI18n('actionExecuted', 'Action Executed');
    }

    function renderRecipientPills(recipients) {
      var items = [];
      if (recipients && recipients.customer) items.push(['customer', getCanvasI18n('customerLabel', 'Customer')]);
      if (recipients && recipients.admin) items.push(['admin', getCanvasI18n('adminLabel', 'Admin')]);
      if (!items.length) return null;
      return React.createElement(
        'div',
        { className: 'cdl-rf-test__recipients' },
        items.map(function (item) {
          return React.createElement('span', { key: item[0], className: 'cdl-rf-test__recipient cdl-rf-test__recipient--' + item[0] }, item[1]);
        })
      );
    }



    function getAddPanelSearchBlob(item) {
      return [
        item.label || '',
        item.desc || '',
        item.groupTitle || '',
        item.searchTerms || '',
        item.metaType || '',
      ].join(' ').toLowerCase();
    }

    function renderHighlightedText(text, query) {
      var value = String(text || '');
      var q = String(query || '').trim();
      if (!q) return value;
      var lower = value.toLowerCase();
      var qLower = q.toLowerCase();
      var idx = lower.indexOf(qLower);
      if (idx === -1) return value;
      var start = value.slice(0, idx);
      var match = value.slice(idx, idx + q.length);
      var end = value.slice(idx + q.length);
      return [
        start,
        React.createElement('mark', { className: 'cdl-rf-add-item__mark', key: 'm' }, match),
        end
      ];
    }


    function renderAddPanelIcon(iconKey) {
      var key = String(iconKey || '').toLowerCase();
      function svg(pathD, opts) {
        var options = opts || {};
        return React.createElement(
          'svg',
          {
            width: 18,
            height: 18,
            viewBox: '0 0 24 24',
            fill: 'none',
            stroke: 'currentColor',
            strokeWidth: options.strokeWidth || 1.9,
            strokeLinecap: 'round',
            strokeLinejoin: 'round',
            'aria-hidden': 'true'
          },
          Array.isArray(pathD)
            ? pathD.map(function (d, idx) { return React.createElement('path', { key: idx, d: d }); })
            : React.createElement('path', { d: pathD })
        );
      }

      switch (key) {
        case 'trigger':
        case '\u26a1':
          return svg(['M12 3v4m0 10v4m9-9h-4M7 12H3m15.36 6.36-2.83-2.83M9.47 9.47 6.64 6.64m11.72 0-2.83 2.83M9.47 14.53l-2.83 2.83']);
        case 'filter':
        case '\u29f6':
          return svg('M4 5h16l-6 7v5l-4 2v-7L4 5z');
        case 'condition':
          return svg(['M12 3 21 12 12 21 3 12 12 3z','M8 12h8']);
        case 'email':
        case '\u2709':
          return svg(['M4 7h16v10H4z','M4 8l8 6 8-6']);
        case 'webhook':
        case '\u2197':
          return svg(['M8 16 16 8','M10 8h6v6']);
        case 'notification':
        case '\ud83d\udd14':
          return svg(['M15 17H9','M18 17H6','M7 17v-5a5 5 0 1 1 10 0v5','M10 20a2 2 0 0 0 4 0']);
        case 'state':
        case '\u25d0':
          return svg(['M12 3a9 9 0 1 0 0 18','M12 3a9 9 0 0 1 0 18']);
        case 'status':
        case '\u25ce':
          return svg(['M12 6a6 6 0 1 0 0 12a6 6 0 0 0 0-12','M12 10v4']);
        case 'ticket':
        case '\ud83c\udfab':
          return svg(['M4 9a2 2 0 0 0 0 6v1h16v-1a2 2 0 0 0 0-6V8H4v1','M12 8v8']);
        case 'meta':
        case '\ud83d\uddc2':
          return svg(['M4 7h6l2 2h8v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7z','M4 11h16']);
        case 'tracking':
        case '\ud83d\ude9a':
          return svg(['M3 8h11v7H3z','M14 10h3l3 3v2h-6z','M7 18a1.5 1.5 0 1 0 0 .01','M17 18a1.5 1.5 0 1 0 0 .01']);
        case 'field':
        case '\ud83e\udde9':
          return svg(['M9 4h3a2 2 0 0 1 2 2v1h1a2 2 0 1 1 0 4h-1v1a2 2 0 0 1-2 2H9v-2.2a1.8 1.8 0 1 0-4 0V14H4a2 2 0 0 1-2-2V9h2.2a1.8 1.8 0 1 0 0-4H2V4a2 2 0 0 1 2-2h1v1a1.8 1.8 0 1 0 4 0V4z']);
        case 'timing':
        case '\u23f1':
          return svg(['M12 8v5l3 2','M9 2h6','M12 5a8 8 0 1 0 8 8','M16 4l2 2']);
        case 'support':
          return svg(['M5 7h14v8H9l-4 3v-3H5z']);
        case 'checkout':
        case '\ud83d\uded2':
          return svg(['M4 6h2l2 9h9l2-6H7','M10 19a1 1 0 1 0 0 .01','M17 19a1 1 0 1 0 0 .01']);
        case 'play':
          return svg(['M8 6l10 6-10 6z']);
        case 'trash':
          return svg(['M4 7h16','M10 11v6','M14 11v6','M6 7l1 12h10l1-12','M9 7V5h6v2']);
        case 'edit':
        case 'pencil':
          return svg(['M12 20h9','M16.5 3.5a2.1 2.1 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z']);
        case 'add':
        case 'plus':
          return svg(['M12 5v14','M5 12h14']);
        case 'close':
          return svg(['M6 6l12 12','M18 6l-12 12']);
        case 'back':
          return svg(['M15 18l-6-6 6-6','M9 12h10']);
        case 'fit':
          return svg(['M12 5v14','M5 12h14','M8 8l-3 4 3 4','M16 8l3 4-3 4']);
        case 'fullscreen':
          return svg(['M9 4H4v5','M15 4h5v5','M20 15v5h-5','M4 15v5h5']);
        case 'commerce':
        case '\u25c7':
          return svg(['M12 3l8 9-8 9-8-9 8-9z']);
        case 'advanced':
        case '\u22ef':
          return svg(['M6 12h.01','M12 12h.01','M18 12h.01'], { strokeWidth: 2.6 });
        default:
          return React.createElement('span', { className: 'cdl-rf-add-item__icon-fallback', 'aria-hidden': 'true' }, iconKey || '\u2022');
      }
    }

    function guessCustomActionGroup(definition) {
      var raw = [definition.label || '', definition.description || '', definition.kind || '', definition.type || '']
        .join(' ')
        .toLowerCase();

      if (/meta|district|neighborhood|visibility|min display|recipient|personal id|tax/.test(raw)) {
        return { key: 'advanced', title: getCanvasI18n('groupAdvanced', 'Advanced Fields'), accent: 'cdl-add-item--muted', icon: 'advanced', advanced: true };
      }
      if (/wait|delay|reminder|review request|stock alert|delay alert/.test(raw)) {
        return { key: 'timing', title: getCanvasI18n('groupTiming', 'Timing & Follow-up'), accent: 'cdl-add-item--custom', icon: 'timing', advanced: false };
      }
      if (/ticket|reply|resolution|support|helpdesk/.test(raw)) {
        return { key: 'support', title: getCanvasI18n('groupSupport', 'Support'), accent: 'cdl-add-item--custom', icon: 'ticket', advanced: false };
      }
      if (/sms|whatsapp|email|notification|alert|tracking/.test(raw)) {
        return { key: 'notifications', title: getCanvasI18n('groupNotifications', 'Notifications'), accent: 'cdl-add-item--custom', icon: 'email', advanced: false };
      }
      if (/cart|checkout|gift wrap|installment|billing|shipping|address/.test(raw)) {
        return { key: 'checkout', title: getCanvasI18n('groupCheckout', 'Cart & Checkout'), accent: 'cdl-add-item--custom', icon: 'checkout', advanced: false };
      }
      if (/quote|fraud|eft|accounting|marketplace|sync|invoice/.test(raw)) {
        return { key: 'commerce', title: getCanvasI18n('groupCommerce', 'Operations'), accent: 'cdl-add-item--custom', icon: 'commerce', advanced: false };
      }
      if (/status|state|note|customer|order /.test(raw) || /order-|customer-/.test(raw)) {
        return { key: 'data', title: getCanvasI18n('groupData', 'Data & State'), accent: 'cdl-add-item--custom', icon: 'commerce', advanced: false };
      }
      return { key: 'advanced', title: getCanvasI18n('groupAdvanced', 'Advanced Fields'), accent: 'cdl-add-item--muted', icon: 'advanced', advanced: true };
    }

    function classifyActionFamily(item) {
      var raw = [item.label || '', item.desc || '', item.metaType || '', item.searchTerms || '']
        .join(' ')
        .toLowerCase();

      if (/meta/.test(raw)) {
        return { key: 'meta', title: getCanvasI18n('familyMeta', 'Meta Actions') };
      }
      if (/notification|alert|sms|whatsapp|email|review request|tracking/.test(raw)) {
        return { key: 'notify', title: getCanvasI18n('familyNotify', 'Messaging & Notifications') };
      }
      if (/status|state|consent|visibility|mode/.test(raw)) {
        return { key: 'state', title: getCanvasI18n('familyState', 'State & Visibility') };
      }
      if (/district|neighborhood|billing|shipping|personal id|tax|recipient|tracking info|quote total|min display/.test(raw)) {
        return { key: 'field', title: getCanvasI18n('familyField', 'Field Update') };
      }
      if (/ticket|reply|resolution|helpdesk/.test(raw)) {
        return { key: 'support', title: getCanvasI18n('familySupport', 'Support Actions') };
      }
      if (/marketplace|sync|invoice|accounting|eft|fraud|quote/.test(raw)) {
        return { key: 'ops', title: getCanvasI18n('familyOps', 'Operations & Commerce') };
      }
      if (/wait|delay|reminder|stock alert/.test(raw)) {
        return { key: 'timing', title: getCanvasI18n('familyTiming', 'Wait & Follow-up') };
      }
      if (/cart|checkout|gift wrap|installment/.test(raw)) {
        return { key: 'checkout', title: getCanvasI18n('groupCheckout', 'Cart & Checkout') };
      }
      return { key: 'other', title: getCanvasI18n('familyOther', 'Other Actions') };
    }
    function isOverflowAddItem(item) {
      var raw = [item.label || '', item.desc || '', item.metaType || '', item.searchTerms || '']
        .join(' ')
        .toLowerCase();

      return /billing district|billing neighborhood|shipping district|shipping neighborhood|checkout personal id|checkout company tax profile|invoice pdf link|email admin recipient|accounting export shipping row|live visitor minimum display count|live visitor mobile visibility|installment checkout visibility|installment product visibility/.test(raw);
    }

    function buildCustomAddItem(definition) {
      var bridgeGroup = String(definition && definition.group ? definition.group : '').trim();
      var group = bridgeGroup ? (function () {
        var titles = {
          core: getCanvasI18n('tabCore', 'Core'),
          notifications: getCanvasI18n('groupNotifications', 'Notifications'),
          integrations: getCanvasI18n('tabIntegrations', 'Integrations'),
          data: getCanvasI18n('groupData', 'Data & State'),
          checkout: getCanvasI18n('tabCheckout', 'Checkout'),
          commerce: getCanvasI18n('groupCommerce', 'Operations'),
          support: getCanvasI18n('groupSupport', 'Support'),
          timing: getCanvasI18n('groupTiming', 'Timing & Follow-up'),
          advanced: getCanvasI18n('groupAdvanced', 'Advanced Fields'),
        };
        var accents = { notifications: 'cdl-add-item--custom', data: 'cdl-add-item--custom', support: 'cdl-add-item--custom', timing: 'cdl-add-item--custom', advanced: 'cdl-add-item--muted', checkout: 'cdl-add-item--custom', commerce: 'cdl-add-item--custom' };
        var icons = { notifications: 'email', data: 'status', support: 'ticket', timing: 'timing', advanced: 'advanced', checkout: 'checkout', commerce: 'commerce' };
        return { key: bridgeGroup, title: titles[bridgeGroup] || bridgeGroup, accent: accents[bridgeGroup] || 'cdl-add-item--custom', icon: icons[bridgeGroup] || 'advanced', advanced: bridgeGroup === 'advanced' };
      })() : guessCustomActionGroup(definition || {});
      var item = {
        type: String(definition.type || ''),
        label: String(definition.label || definition.type || getCanvasI18n('customActionLabel', 'Custom Action')) ,
        desc: String(definition.description || getCanvasI18n('customActionDescription', 'Custom action')),
        icon: group.icon,
        accent: group.accent,
        groupKey: group.key,
        groupTitle: group.title,
        advanced: !!group.advanced,
        metaType: String(definition.type || ''),
        searchTerms: [definition.kind || '', definition.type || '', definition.event_prefix || ''].join(' '),
        requiresPro: !!definition.requires_pro,
        moduleSlug: String(definition.module || ''),
      };
      var family = classifyActionFamily(item);
      item.familyKey = family.key;
      item.familyTitle = family.title;
            item.isOverflow = isOverflowAddItem(item);
      return item;
    }

    function groupAddItems(items, options) {
      var includeOverflow = !!(options && options.includeOverflow);
      var order = ['core', 'notifications', 'integrations', 'data', 'checkout', 'commerce', 'support', 'timing', 'advanced'];
      var titles = {
        core: getCanvasI18n('tabCore', 'Core'),
        notifications: getCanvasI18n('groupNotifications', 'Notifications'),
        integrations: getCanvasI18n('tabIntegrations', 'Integrations'),
        data: getCanvasI18n('groupData', 'Data & State'),
        checkout: getCanvasI18n('tabCheckout', 'Checkout'),
        commerce: getCanvasI18n('groupCommerce', 'Operations'),
        support: getCanvasI18n('groupSupport', 'Support'),
        timing: getCanvasI18n('groupTiming', 'Timing & Follow-up'),
        advanced: getCanvasI18n('groupAdvanced', 'Advanced Fields'),
      };
      var groups = {};
      (items || []).forEach(function (item) {
        var key = String(item.groupKey || 'advanced');
        if (!groups[key]) {
          groups[key] = { key: key, title: titles[key] || item.groupTitle || humanize(key), items: [], advanced: key === 'advanced', families: {}, overflowItems: [] };
        }
        if (item.isOverflow && !includeOverflow) {
          groups[key].overflowItems.push(item);
          return;
        }
        groups[key].items.push(item);
        var familyKey = String(item.familyKey || 'other');
        if (!groups[key].families[familyKey]) {
          groups[key].families[familyKey] = { key: familyKey, title: item.familyTitle || humanize(familyKey), items: [] };
        }
        groups[key].families[familyKey].items.push(item);
      });
      return order
        .filter(function (key) { return groups[key] && groups[key].items.length; })
        .map(function (key) {
          var group = groups[key];
          var familyOrderMap = {
            notifications: ['notify'],
            data: ['state', 'status', 'meta', 'field', 'other'],
            checkout: ['checkout', 'field', 'other'],
            commerce: ['ops', 'status', 'field', 'other'],
            support: ['support', 'status', 'other'],
            timing: ['timing', 'notify', 'state', 'other'],
            advanced: ['field', 'other']
          };
          var familyOrder = familyOrderMap[group.key] || [];
          group.familyList = Object.keys(group.families)
            .sort(function (a, b) {
              var indexA = familyOrder.indexOf(a);
              var indexB = familyOrder.indexOf(b);
              if (indexA !== -1 || indexB !== -1) {
                if (indexA === -1) return 1;
                if (indexB === -1) return -1;
                return indexA - indexB;
              }
              return String(group.families[a].title).localeCompare(String(group.families[b].title));
            })
            .map(function (familyKey) { return group.families[familyKey]; });
          group.totalCount = group.items.length + group.overflowItems.length;
          return group;
        });
    }

    function isFalseLike(value) {
      return value === 0 || value === '0' || value === false || value === 'false';
    }


    function isNodeEnabledValue(node) {
      if (!node) return true;
      return !isFalseLike(node.enabled) && !isFalseLike(node.is_enabled);
    }

    function getNodeTypeLabel(node) {
      var type = String(node && node.type ? node.type : '');
      if (type === 'trigger') return getCanvasI18n('nodeTypeTrigger', 'Trigger');
      if (type === 'filter') return getCanvasI18n('nodeTypeFilter', 'Filter');
      if (type === 'condition') return getCanvasI18n('nodeTypeCondition', 'Condition');
      if (type === 'action_internal') return getCanvasI18n('nodeTypeInternalAction', 'Internal action');
      if (type === 'action_external') return getCanvasI18n('nodeTypeWebhook', 'Webhook');
      if (type === 'action_state_generic') return getCanvasI18n('nodeTypeModuleState', 'Module state');
      if (type === 'action_order_cart_status_generic') return getCanvasI18n('nodeTypeOrderCartStatus', 'Status update');
      if (type === 'action_ticket_status_generic') return getCanvasI18n('nodeTypeTicketStatus', 'Ticket status');
      return getCanvasI18n('nodeTypeCustomAction', 'Custom action');
    }

    function getInspectorStatusLabel(node) {
      return isNodeEnabledValue(node) ? getCanvasI18n('statusActive', 'Active') : getCanvasI18n('statusPassive', 'Passive');
    }


    function getNodeIssueText(backendNode, context) {
      if (!backendNode || !backendNode.type) return '';
      if (backendNode.type === 'trigger') {
        return backendNode.event ? '' : getCanvasI18n('issueTriggerEventMissing', 'Missing: event is not selected.');
      }
      if (backendNode.type === 'filter') {
        if (backendNode.kind === 'status_transition') {
          return (backendNode.from_status || backendNode.to_status) ? '' : getCanvasI18n('issueFilterStatusMissing', 'Missing: at least one status must be selected.');
        }
        if (!backendNode.field_path) return getCanvasI18n('issueFieldPathMissing', 'Missing: field path is not selected.');
        if (!backendNode.operator) return getCanvasI18n('issueOperatorMissing', 'Missing: comparison operator is not selected.');
        if (backendNode.comparison_value === '' || typeof backendNode.comparison_value === 'undefined') return getCanvasI18n('issueComparisonValueMissing', 'Missing: comparison value is not entered.');
        return '';
      }
      if (backendNode.type === 'condition') {
        var conditionOperator = String(backendNode.operator || '');
        if (!backendNode.field_path) return getCanvasI18n('issueFieldPathMissing', 'Missing: field path is not selected.');
        if (!backendNode.operator) return getCanvasI18n('issueOperatorMissing', 'Missing: comparison operator is not selected.');
        if (conditionOperator !== 'exists' && conditionOperator !== 'not_exists' && (backendNode.comparison_value === '' || typeof backendNode.comparison_value === 'undefined')) return getCanvasI18n('issueComparisonValueMissing', 'Missing: comparison value is not entered.');
        return '';
      }
      if (backendNode.type === 'action_internal') {
        var channel = String(backendNode.channel || '').toLowerCase();
        if (!channel) return getCanvasI18n('issueChannelMissing', 'Missing: delivery channel is not selected.');
        if (channel === 'email') {
          return (backendNode.subject || backendNode.message || backendNode.template_key) ? '' : getCanvasI18n('issueEmailContentMissing', 'Missing: define a subject, message, or template for email.');
        }
        return (backendNode.message || backendNode.template_key) ? '' : getCanvasI18n('issueMessageOrTemplateMissing', 'Missing: define a message or template.');
      }
      if (backendNode.type === 'action_external') {
        return backendNode.url ? '' : getCanvasI18n('issueWebhookUrlMissing', 'Missing: webhook URL is not entered.');
      }
      if (backendNode.type === 'action_state_generic') {
        if (!backendNode.state_variant && getStateActionOptions(context).length > 1) return getCanvasI18n('issueStateVariantMissing', 'Missing: module action flow is not selected.');
        if (!backendNode.target_state) return getCanvasI18n('issueTargetStateMissing', 'Missing: target state is not selected.');
        return '';
      }
      if (backendNode.type === 'action_meta_generic') {
        if (!backendNode.meta_key) return getCanvasI18n('issueMetaKeyMissing', 'Missing: meta key is not entered.');
        if (String(backendNode.meta_operation || 'set') !== 'remove' && (backendNode.meta_value === '' || typeof backendNode.meta_value === 'undefined')) return getCanvasI18n('issueMetaValueMissing', 'Missing: meta value is not entered.');
        return '';
      }
      if (backendNode.type === 'action_order_cart_status_generic' || backendNode.type === 'action_ticket_status_generic') {
        var issueStatusFamily = backendNode.type === 'action_ticket_status_generic' ? 'ticket' : 'order_cart';
        if (!backendNode.status_variant && getTargetStatusActionOptions(context, issueStatusFamily).length > 1) return getCanvasI18n('issueStatusVariantMissing', 'Missing: status flow is not selected.');
        if (!backendNode.target_status) return getCanvasI18n('issueTargetStatusMissing', 'Missing: target status is not selected.');
        return '';
      }
      if (backendNode.type === 'action_order_note') {
        return backendNode.note ? '' : getCanvasI18n('issueOrderNoteMissing', 'Missing: note text is not entered.');
      }
      if (backendNode.type === 'action_helpdesk_resolution_note') {
        return backendNode.resolution_note ? '' : getCanvasI18n('issueResolutionNoteMissing', 'Missing: resolution note is not entered.');
      }
      if (backendNode.type === 'action_helpdesk_admin_reply') {
        return backendNode.reply_message ? '' : getCanvasI18n('issueReplyMessageMissing', 'Missing: reply message is not entered.');
      }
      if (backendNode.type === 'action_finance_quote_total') {
        return (backendNode.target_total !== '' && backendNode.target_total !== undefined && backendNode.target_total !== null) ? '' : getCanvasI18n('issueQuoteTotalMissing', 'Missing: quote total is not entered.');
      }
      return '';
    }

    function renderInspectorIssue(React, backendNode, context) {
      var issueText = getNodeIssueText(backendNode, context);
      if (!issueText) return null;
      return React.createElement(
        'div',
        { className: 'cdl-rf-inspector__issue' },
        React.createElement('strong', null, getCanvasI18n('missingConfigurationTitle', 'Missing configuration')),
        React.createElement('span', null, issueText)
      );
    }

    function createInspectorSection(key, label, description) {
      return {
        key: key,
        type: 'section',
        label: String(label || '').replace(/^\s*\d+\.\s*/, ''),
        description: description || ''
      };
    }

    function getCategoryDescription(label) {
      var key = String(label || '').toLowerCase();
      if (key.indexOf('order') !== -1 || key.indexOf('sipari\u015f') !== -1) {
        return getCanvasI18n('categoryDescriptionOrder', 'Order events and the flows triggered by them.');
      }
      if (key.indexOf('customer') !== -1 || key.indexOf('m\u00fc\u015fteri') !== -1 || key.indexOf('user') !== -1) {
        return getCanvasI18n('categoryDescriptionCustomer', 'Flows that start with customer behavior.');
      }
      if (key.indexOf('payment') !== -1 || key.indexOf('\u00f6deme') !== -1) {
        return getCanvasI18n('categoryDescriptionPayment', 'Triggers and actions related to the payment flow.');
      }
      if (key.indexOf('stock') !== -1 || key.indexOf('envanter') !== -1) {
        return getCanvasI18n('categoryDescriptionStock', 'Flows triggered by stock and product status changes.');
      }
      return getCanvasI18n('categoryDescriptionDefault', 'This column contains flows that start from similar events.');
    }

    function humanizeEventKey(value) {
      return String(value || '')
        .replace(/[._-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/\b\w/g, function (char) { return char.toUpperCase(); });
    }

    function getCategoryDisplayLabel(categoryKey) {
      var raw = String(categoryKey || '').trim();
      var normalized = raw.toLowerCase().replace(/\s+/g, ' ');
      var map = {
        'pre-purchase': getCanvasI18n('categoryPrePurchase', 'Pre-purchase'),
        'pre purchase': getCanvasI18n('categoryPrePurchase', 'Pre-purchase'),
        'orders': getCanvasI18n('categoryOrders', 'Orders'),
        'delivery': getCanvasI18n('categoryDelivery', 'Shipping'),
        'post-purchase': getCanvasI18n('categoryPostPurchase', 'Post-purchase'),
        'post purchase': getCanvasI18n('categoryPostPurchase', 'Post-purchase'),
        'finance': getCanvasI18n('categoryFinance', 'Finans'),
        'support': getCanvasI18n('categorySupport', 'Support'),
        'risk & stock': getCanvasI18n('categoryRiskStock', 'Risk & Stok'),
        'risk and stock': getCanvasI18n('categoryRiskStock', 'Risk & Stok'),
        'risk-stock': getCanvasI18n('categoryRiskStock', 'Risk & Stok')
      };

      return map[normalized] || humanizeEventKey(raw);
    }

    function getEventLabelByKey(eventKey) {
      eventKey = String(eventKey || '');
      var canvasSettings = window.CodelaCommerceToolkitCanvas || {};
      var groups = canvasSettings.events || parseJsonScript('cdl-canvas-events', []);
      groups = Array.isArray(groups) ? groups : [];
      for (var groupIndex = 0; groupIndex < groups.length; groupIndex += 1) {
        var events = Array.isArray(groups[groupIndex].events) ? groups[groupIndex].events : [];
        for (var eventIndex = 0; eventIndex < events.length; eventIndex += 1) {
          var event = events[eventIndex] || {};
          if (String(event.key || event.value || event.event || '') === eventKey) {
            return String(event.label || event.title || eventKey);
          }
        }
      }
      return humanizeEventKey(eventKey);
    }

    function getFriendlyNodeTitle(backendNode) {
      if (!backendNode) return getCanvasI18n('genericNodeLabel', 'Node');
      if (backendNode.type === 'trigger') return getEventLabelByKey(backendNode.event || getCanvasI18n('genericTriggerLabel', 'trigger'));
      if (backendNode.label) return String(backendNode.label);
      if (backendNode.type === 'filter') {
        return backendNode.kind === 'status_transition' ? getCanvasI18n('friendlyStatusFilter', 'Status filter') : getCanvasI18n('friendlyConditionFilter', 'Condition filter');
      }
      if (backendNode.type === 'condition') {
        return getCanvasI18n('friendlyConditionBranch', 'If / else condition');
      }
      if (backendNode.type === 'action_internal') {
        var channel = String(backendNode.channel || '').toLowerCase();
        if (channel === 'email') return getCanvasI18n('friendlySendEmail', 'Send email');
        if (channel === 'sms') return getCanvasI18n('friendlySendSms', 'Send SMS');
        if (channel === 'whatsapp') return getCanvasI18n('friendlySendWhatsapp', 'Send WhatsApp');
        return getCanvasI18n('nodeTypeInternalAction', 'Internal action');
      }
      if (backendNode.type === 'action_external') return getCanvasI18n('friendlySendWebhook', 'Send webhook');
      if (backendNode.type === 'action_state_generic') {
        if (backendNode.state_variant) {
          return humanize(String(backendNode.state_variant || '').replace(/^action_/, ''));
        }
        return getCanvasI18n('friendlyChangeModuleState', 'Change module state');
      }
      if (backendNode.type === 'action_meta_generic') {
        var metaScope = String(backendNode.meta_scope || 'order').toLowerCase() === 'customer' ? getCanvasI18n('customerAccountLabel', 'Customer account') : getCanvasI18n('orderLabel', 'Order');
        return metaScope + ' ' + getCanvasI18n('friendlyUpdateMetaSuffix', 'meta update');
      }
      if (backendNode.type === 'action_order_cart_status_generic') {
        return backendNode.status_variant ? getCanvasI18n('friendlyChangeOrderCartStatus', 'Update status') : getCanvasI18n('friendlyChangeOrderCartStatus', 'Update status');
      }
      if (backendNode.type === 'action_ticket_status_generic') {
        return getCanvasI18n('friendlyChangeTicketStatus', 'Change ticket status');
      }
      return humanize(String(backendNode.type || 'node'));
    }



    function isStateActionDefinition(definition) {
      return !!(definition && Array.isArray(definition.fields) && definition.fields.some(function (field) {
        return field && field.key === 'target_state';
      }));
    }

    function isTargetStatusActionDefinition(definition) {
      return !!(definition && Array.isArray(definition.fields) && definition.fields.some(function (field) {
        return field && field.key === 'target_status';
      }));
    }

    function isTicketStatusActionType(type, context) {
      var definition = context && context.customActionsByType ? context.customActionsByType[type] : null;
      if (!isTargetStatusActionDefinition(definition)) {
        return false;
      }
      var raw = [type || '', definition.kind || '', definition.label || '', definition.description || '', definition.event_prefix || ''].join(' ').toLowerCase();
      return /helpdesk|ticket|support/.test(raw);
    }

    function getStateActionOption(type, context) {
      var definition = context && context.customActionsByType ? context.customActionsByType[type] : null;
      return {
        value: String(type || ''),
        label: String(definition && (definition.label || definition.type) || type || ''),
      };
    }

    function isPrimaryModuleStateActionType(type) {
      return [
        'action_cart_recovery_enabled_state',
        'action_payment_reminder_state',
        'action_finance_quote_catalog_mode',
        'action_checkout_gift_wrap_module_state',
        'action_finance_accounting_export_state',
        'action_marketplace_sync_state',
        'action_review_request_enabled_state',
        'action_stock_alert_state',
        'action_sms_customer_notifications',
        'action_whatsapp_customer_notifications'
      ].indexOf(String(type || '')) !== -1;
    }

    function getStateActionOptions(context) {
      return Object.keys(context && context.customActionsByType ? context.customActionsByType : {}).filter(function (type) {
        var definition = context.customActionsByType[type];
        return isStateActionDefinition(definition) &&
          isPrimaryModuleStateActionType(type) &&
          !(definition.requires_pro && !(context && context.settings && context.settings.isPro));
      }).sort(function (a, b) {
        var aLabel = getStateActionOption(a, context).label.toLowerCase();
        var bLabel = getStateActionOption(b, context).label.toLowerCase();
        return aLabel.localeCompare(bLabel, 'tr');
      }).map(function (type) {
        return getStateActionOption(type, context);
      });
    }

    function getStateActionDefinition(backendNode, context) {
      if (!backendNode || String(backendNode.type || '') !== 'action_state_generic') {
        return null;
      }
      return context && context.customActionsByType ? (context.customActionsByType[String(backendNode.state_variant || '')] || null) : null;
    }

    function getTargetStatusActionOptions(context, family) {
      var desiredFamily = String(family || 'order_cart');
      return Object.keys(context && context.customActionsByType ? context.customActionsByType : {}).filter(function (type) {
        var definition = context.customActionsByType[type];
        if (!isTargetStatusActionDefinition(definition)) {
          return false;
        }
        if (definition.requires_pro && !(context && context.settings && context.settings.isPro)) {
          return false;
        }
        return desiredFamily === 'ticket' ? isTicketStatusActionType(type, context) : !isTicketStatusActionType(type, context);
      }).sort(function (a, b) {
        var aLabel = getStateActionOption(a, context).label.toLowerCase();
        var bLabel = getStateActionOption(b, context).label.toLowerCase();
        return aLabel.localeCompare(bLabel, 'tr');
      }).map(function (type) {
        return getStateActionOption(type, context);
      });
    }

    function getTargetStatusActionDefinition(backendNode, context) {
      if (!backendNode) {
        return null;
      }
      var type = String(backendNode.type || '');
      if (type !== 'action_order_cart_status_generic' && type !== 'action_ticket_status_generic') {
        return null;
      }
      return context && context.customActionsByType ? (context.customActionsByType[String(backendNode.status_variant || '')] || null) : null;
    }

    function getGuidedFilterMode(backendNode) {
      return String(backendNode && backendNode.kind ? backendNode.kind : 'status_transition');
    }

    function isSummaryManagedNode(node) {
      var backendNode = node && node.data ? node.data.backendNode : null;
      if (!backendNode) return false;
      if (backendNode.system_managed) return true;
      if (String(backendNode.availability_source || '') === 'settings') return true;
      var source = String(backendNode.source || '').toLowerCase();
      return source && source !== 'canvas';
    }

    function buildCanvasSummary(nodesList) {
      var summary = { trigger: 0, filter: 0, action: 0, passive: 0, managed: 0 };
      (nodesList || []).forEach(function (node) {
        if (!node || !node.data || !node.data.backendNode) return;
        if (Adapter.isCanvasDecorationNode && Adapter.isCanvasDecorationNode(node)) return;
        var type = String(node.data.backendNode.type || '');
        if (type === 'trigger') summary.trigger += 1;
        else if (type === 'filter' || type === 'condition') summary.filter += 1;
        else summary.action += 1;
        if (!isNodeEnabledValue(node.data.backendNode)) summary.passive += 1;
        if (isSummaryManagedNode(node)) summary.managed += 1;
      });
      return summary;
    }

    function TokenAutocomplete(props) {
      var React = window.wp.element;
      var useState = React.useState;
      var useRef = React.useRef;
      var value = String(props.value || '');
      var pickerState = useState(false);
      var showPicker = pickerState[0];
      var setShowPicker = pickerState[1];
      var queryState = useState('');
      var pickerQuery = queryState[0];
      var setPickerQuery = queryState[1];
      var cursorState = useState(0);
      var cursorPos = cursorState[0];
      var setCursorPos = cursorState[1];
      var inputRef = useRef(null);
      var availableTokens = props.availableTokens || {};
      var filteredTokens = Object.keys(availableTokens).filter(function (key) {
        return key.toLowerCase().indexOf(String(pickerQuery || '').toLowerCase()) >= 0;
      }).slice(0, 12);

      function handleChange(event) {
        var nextValue = event.target.value;
        var nextCursor = event.target.selectionStart || 0;
        var before = nextValue.substring(0, nextCursor);
        var match = before.match(/\{\{([^}]*)$/);
        setCursorPos(nextCursor);
        if (match) {
          setShowPicker(true);
          setPickerQuery(match[1] || '');
        } else {
          setShowPicker(false);
          setPickerQuery('');
        }
        props.onChange(nextValue);
      }

      function insertToken(tokenName) {
        var input = inputRef.current;
        if (!input) {
          return;
        }
        var before = value.substring(0, cursorPos);
        var after = value.substring(cursorPos);
        var openIndex = before.lastIndexOf('{{');
        if (openIndex < 0) {
          openIndex = before.length;
        }
        var prefix = before.substring(0, openIndex);
        var nextValue = prefix + '{{' + tokenName + '}}' + after;
        var nextCursor = prefix.length + tokenName.length + 4;
        props.onChange(nextValue);
        setShowPicker(false);
        window.setTimeout(function () {
          if (!inputRef.current) {
            return;
          }
          inputRef.current.focus();
          inputRef.current.setSelectionRange(nextCursor, nextCursor);
        }, 0);
      }

      var sharedProps = {
        ref: inputRef,
        className: props.className || '',
        value: value,
        placeholder: props.placeholder || '',
        disabled: !!props.disabled,
        onChange: handleChange,
        onKeyDown: function (event) {
          if (event.key === 'Escape' && showPicker) {
            event.stopPropagation();
            setShowPicker(false);
          }
        },
        onBlur: function () {
          window.setTimeout(function () { setShowPicker(false); }, 150);
        },
      };

      return React.createElement(
        'div',
        { className: 'cdl-rf-token-input-wrap' },
        props.multiline
          ? React.createElement('textarea', Object.assign({}, sharedProps, { rows: props.rows || 4 }))
          : React.createElement('input', Object.assign({}, sharedProps, { type: props.type || 'text' })),
        showPicker
          ? React.createElement(
              'div',
              { className: 'cdl-rf-token-picker' },
              React.createElement('div', { className: 'cdl-rf-token-picker__header' }, getCanvasI18n('insertVariableLabel', 'Insert variable')),
              filteredTokens.length
                ? filteredTokens.map(function (tokenName) {
                    var meta = availableTokens[tokenName] || {};
                    return React.createElement(
                      'button',
                      {
                        key: tokenName,
                        type: 'button',
                        className: 'cdl-rf-token-picker__item',
                        onMouseDown: function (event) {
                          event.preventDefault();
                          insertToken(tokenName);
                        },
                      },
                      React.createElement('span', { className: 'cdl-rf-token-picker__name' }, tokenName),
                      meta.description ? React.createElement('span', { className: 'cdl-rf-token-picker__desc' }, meta.description) : null,
                      meta.example ? React.createElement('span', { className: 'cdl-rf-token-picker__example' }, 'e.g. ' + meta.example) : null
                    );
                  })
                : React.createElement('div', { className: 'cdl-rf-token-picker__empty' }, getCanvasI18n('noTokensAvailable', 'No variables available (connect a trigger first)'))
            )
          : null
      );
    }

    function Field(props) {
      const field = props.field;
      const value = typeof props.value === 'undefined' ? '' : props.value;
      const label = field.label || field.label_i18n_key || humanize(field.key);
      const cleanSectionLabel = typeof label === 'string' ? label.replace(/^\s*\d+\s*[.)-]?\s*/, '') : label;
      const description = field.description || '';
      const isFieldDisabled = !!field.disabled || !!props.disabled;
      const tooltipOpen = React.useState(false);
      const isTooltipOpen = tooltipOpen[0];
      const setTooltipOpen = tooltipOpen[1];
      const tooltipRef = React.useRef(null);

      React.useEffect(function () {
        if (!isTooltipOpen) {
          return undefined;
        }

        function handlePointerDown(event) {
          if (!tooltipRef.current || tooltipRef.current.contains(event.target)) {
            return;
          }
          setTooltipOpen(false);
        }

        document.addEventListener('mousedown', handlePointerDown);
        document.addEventListener('touchstart', handlePointerDown);
        return function () {
          document.removeEventListener('mousedown', handlePointerDown);
          document.removeEventListener('touchstart', handlePointerDown);
        };
      }, [isTooltipOpen]);

      function renderLabelRow() {
        return React.createElement(
          'div',
          { className: 'cdl-rf-inspector__label-row' },
          React.createElement('span', { className: 'cdl-rf-inspector__label' }, label),
          description
            ? React.createElement(
                'span',
                {
                  ref: tooltipRef,
                  className: 'cdl-rf-inspector__hint-trigger' + (isTooltipOpen ? ' is-open' : ''),
                  onClick: function (event) {
                    event.stopPropagation();
                    setTooltipOpen(function (current) { return !current; });
                  },
                  onMouseEnter: function () { setTooltipOpen(true); },
                  onMouseLeave: function () { setTooltipOpen(false); },
                },
                '?',
                isTooltipOpen
                  ? React.createElement(
                      'span',
                      { className: 'cdl-rf-inspector__tooltip' },
                      description
                    )
                  : null
              )
            : null
        );
      }

      if (field.type === 'section') {
        return React.createElement(
          'div',
          { className: 'cdl-rf-inspector__section' },
          React.createElement(
            'div',
            { className: 'cdl-rf-inspector__section-head' },
            typeof props.sectionIndex !== 'undefined'
              ? React.createElement(
                  'span',
                  { className: 'cdl-rf-inspector__section-badge' },
                  String(props.sectionIndex)
                )
              : null,
            React.createElement('div', { className: 'cdl-rf-inspector__section-title' }, cleanSectionLabel)
          ),
          description ? React.createElement('div', { className: 'cdl-rf-inspector__section-hint' }, description) : null
        );
      }

      const commonProps = {
        className: 'cdl-rf-inspector__control',
        value: field.type === 'checkbox' ? undefined : value,
        checked: field.type === 'checkbox' ? !!value : undefined,
        disabled: isFieldDisabled,
        onChange: function (event) {
          if (isFieldDisabled) return;
          const target = event.target;
          props.onChange(field.key, field.type === 'checkbox' ? (target.checked ? 1 : 0) : target.value);
        },
        placeholder: field.placeholder || field.placeholder_i18n_key || '',
        title: isFieldDisabled ? getCanvasI18n('fieldManagedTitle', 'This field is controlled by settings.') : undefined,
      };

      let control = null;

      if (field.type === 'textarea') {
        control = props.availableTokens
          ? React.createElement(TokenAutocomplete, {
              multiline: true,
              rows: field.rows || 4,
              className: commonProps.className,
              value: String(value || ''),
              onChange: function (nextValue) { props.onChange(field.key, nextValue); },
              availableTokens: props.availableTokens,
              placeholder: commonProps.placeholder,
              disabled: commonProps.disabled,
            })
          : React.createElement('textarea', Object.assign({}, commonProps, { rows: field.rows || 4 }));
      } else if (field.type === 'checkbox') {
        const isChecked = !!value;
        return React.createElement(
          'div',
          { className: 'cdl-rf-inspector__toggle-row' },
          renderLabelRow(),
          React.createElement(
            'button',
            {
              type: 'button',
              className: 'cdl-rf-toggle' + (isChecked ? ' is-on' : ''),
              role: 'switch',
              'aria-checked': isChecked ? 'true' : 'false',
              disabled: isFieldDisabled,
              title: isFieldDisabled ? getCanvasI18n('fieldManagedTitle', 'This field is controlled by settings.') : undefined,
              onClick: function () {
                if (!isFieldDisabled) {
                  props.onChange(field.key, isChecked ? 0 : 1);
                }
              },
            },
            React.createElement('span', { className: 'cdl-rf-toggle__thumb' })
          )
        );
      } else if (field.type === 'select' || field.type === 'order_status') {
        const options = Array.isArray(field.options) ? field.options : [];
        control = React.createElement(
          'select',
          commonProps,
          React.createElement('option', { value: '' }, getCanvasI18n('selectPlaceholder', '\u2014')),
          options.map(function (option) {
            return React.createElement(
              'option',
              { key: String(option.value), value: String(option.value) },
              String(option.label || option.value)
            );
          })
        );
      } else if (field.type === 'hidden') {
        control = React.createElement('input', { type: 'hidden', value: value, readOnly: true });
      } else if (field.type === 'number') {
        control = React.createElement('input', Object.assign({}, commonProps, { type: 'number', min: field.min, step: field.step || 1 }));
      } else {
        control = props.availableTokens
          ? React.createElement(TokenAutocomplete, {
              className: commonProps.className,
              type: 'text',
              value: String(value || ''),
              onChange: function (nextValue) { props.onChange(field.key, nextValue); },
              availableTokens: props.availableTokens,
              placeholder: commonProps.placeholder,
              disabled: commonProps.disabled,
            })
          : React.createElement('input', Object.assign({}, commonProps, { type: 'text' }));
      }

      return React.createElement(
        'label',
        { className: 'cdl-rf-inspector__field' },
        renderLabelRow(),
        control
      );
    }

    function App() {
      const context = React.useMemo(function () {
        return Adapter.createContext();
      }, []);

      const settings = context.settings || {};
      const NODE_W = 112;
      const NODE_H = 88;
      const FILTER_X = 320;
      const ACTION_X = 620;
      const GROUP_START_X = 120;
      const GROUP_GAP_Y = 72;
      const ROW_GAP_Y = 104;
      const ACTION_ROW_GAP_Y = 120;
      const GROUP_COLUMN_GAP_X = 1040;
      const CATEGORY_GROUP_ID_PREFIX = 'cdl-cat-group-';
      const CAT_INNER_LEFT = 40;
      const CAT_INNER_RIGHT = 40;
      const CAT_BOTTOM_PADDING = 20;
      const CAT_HEADER_H = 56;
      const CAT_HEADER_GAP = 8;
      const CAT_CONTENT_OFFSET_Y = CAT_HEADER_H + CAT_HEADER_GAP;
      const initial = React.useMemo(function () {
        return Adapter.backendToReactFlow(context.state, context);
      }, [context]);
      const initialEdges = React.useMemo(function () {
        return initial.edges.map(function (edge) {
          return Object.assign({}, edge, {
            markerEnd: { type: MarkerType.ArrowClosed },
            data: Object.assign({}, edge.data, { onDelete: handleDeleteEdge, onInsertNode: handleInsertNodeOnEdge }),
          });
        });
      }, [initial.edges]);
      const initialContentNodes = React.useMemo(function () {
        return getCanvasContentNodes(initial.nodes);
      }, [initial.nodes]);
      const [debugEntries, setDebugEntries] = React.useState([]);
      const [debugFilter, setDebugFilter] = React.useState('');
      const [debugSnapshots, setDebugSnapshots] = React.useState([]);
      const [trackedDebugNodeIds, setTrackedDebugNodeIds] = React.useState([]);
      const [debugView, setDebugView] = React.useState('diffs');
      const [isDebugPanelOpen, setIsDebugPanelOpen] = React.useState(true);
      const [isDebugPaused, setIsDebugPaused] = React.useState(false);
      const debugPausedRef = React.useRef(false);
      const debugLastSnapshotSignatureRef = React.useRef('');
      const debugPanelHost = React.useMemo(function () {
        if (typeof document === 'undefined' || !document.getElementById) {
          return null;
        }
        return document.getElementById('cdl-flow-debug-panel-root');
      }, []);
      const initialNodes = React.useMemo(function () {
        return computeFallbackLayout(initialContentNodes, initialEdges);
      }, [initialContentNodes, initialEdges]);

      const [nodes, setNodes] = React.useState(initialNodes);
      const [edges, setEdges] = React.useState(initialEdges);
      const latestNodesRef = React.useRef(initialNodes);
      const latestEdgesRef = React.useRef(initialEdges);
      const latestTrackedDebugNodeIdsRef = React.useRef([]);
      const [selectedNodeId, setSelectedNodeId] = React.useState('');
      const [selectedEdgeId, setSelectedEdgeId] = React.useState('');
      const [selectedGroupKey, setSelectedGroupKey] = React.useState('');
      const [saveState, setSaveState] = React.useState('idle');
      const [feedback, setFeedback] = React.useState('');
      const [isResettingCanvas, setIsResettingCanvas] = React.useState(false);
      const [testFeedback, setTestFeedback] = React.useState(null);
      const [viewMode, setViewMode] = React.useState('all');
      const isOverviewMode = viewMode !== 'focus';
      const [isFullscreen, setIsFullscreen] = React.useState(false);
      const [isInspectorOpen, setIsInspectorOpen] = React.useState(false);
      const [currentZoom, setCurrentZoom] = React.useState(1);
      const [pinnedInspectorNodeId, setPinnedInspectorNodeId] = React.useState('');
      const [isAddPanelOpen, setIsAddPanelOpen] = React.useState(false);
      const [isCategoryMenuOpen, setIsCategoryMenuOpen] = React.useState(false);
      const [addPanelQuery, setAddPanelQuery] = React.useState('');
      const [addPanelCategory, setAddPanelCategory] = React.useState('all');
      const [addPanelTargetGroupKey, setAddPanelTargetGroupKey] = React.useState('');
      const [pendingInsertEdgeId, setPendingInsertEdgeId] = React.useState('');
      const [collapsedAddGroups, setCollapsedAddGroups] = React.useState({ advanced: true });
      const [editingTitleNodeId, setEditingTitleNodeId] = React.useState('');
      const [editingTitleValue, setEditingTitleValue] = React.useState('');
      const shellRef = React.useRef(null);
      const canvasRef = React.useRef(null);
      const reactFlow = useReactFlow();
      const isDraggingNodeRef = React.useRef(false);
      const suppressAutoCenterUntilRef = React.useRef(0);
      const suppressFitViewUntilRef = React.useRef(0);
      const lastFocusIdRef = React.useRef('');
      const focusContextNodeIdRef = React.useRef('');
      const lastClickedNodeIdRef = React.useRef('');
      const inspectorOpenedAtRef = React.useRef(0);
      const initialAutoLayoutAppliedRef = React.useRef(false);
      const autosaveTimerRef = React.useRef(null);
      const autosaveEnabledRef = React.useRef(false);
      const stateRevisionRef = React.useRef(0);
      const latestPersistStartedRevisionRef = React.useRef(0);
      const latestAppliedPersistRevisionRef = React.useRef(0);
      const historyRef = React.useRef({ past: [], future: [] });
      const HISTORY_LIMIT = 50;
      const [historyVersion, setHistoryVersion] = React.useState(0);
      const isRestoringRef = React.useRef(false);
      React.useEffect(function () {
        latestNodesRef.current = nodes;
      }, [nodes]);

      React.useEffect(function () {
        latestEdgesRef.current = edges;
      }, [edges]);

      React.useEffect(function () {
        latestTrackedDebugNodeIdsRef.current = Array.isArray(trackedDebugNodeIds) ? trackedDebugNodeIds.slice() : [];
      }, [trackedDebugNodeIds]);

      React.useEffect(function () {
        if (!isOverviewMode) {
          return;
        }
        setIsAddPanelOpen(false);
        setIsInspectorOpen(false);
        setSelectedNodeId('');
        setSelectedEdgeId('');
        setPinnedInspectorNodeId('');
      }, [isOverviewMode]);

      React.useEffect(function () {
        if (!isCanvasDebugEnabled()) {
          return;
        }
        var decorationIds = {};
        (nodes || []).forEach(function (node) {
          if (isDecorationNode(node)) {
            decorationIds[String(node.id || '')] = true;
          }
        });
        debugLog('runtime_graph_snapshot', {
          nodeCount: (nodes || []).length,
          edgeCount: (edges || []).length,
          nodes: (nodes || []).map(function (node) {
            var absolute = getNodeAbsolutePosition(node, null);
            return {
              id: node.id,
              type: node.type,
              parentId: String(node.parentId || ''),
              hidden: !!node.hidden,
              position: node.position || null,
              absolute: absolute,
              width: Number(node.style && node.style.width ? node.style.width : 0),
              height: Number(node.style && node.style.height ? node.style.height : 0),
              backendGroupKey: node.data && node.data.backendNode ? String(node.data.backendNode.group_key || '') : '',
              sourcePosition: node.sourcePosition || '',
              targetPosition: node.targetPosition || '',
            };
          }),
          edges: (edges || []).map(function (edge) {
            return {
              id: edge.id,
              source: String(edge.source || ''),
              target: String(edge.target || ''),
              sourceMissing: !((nodes || []).some(function (node) { return String(node.id || '') === String(edge.source || ''); })),
              targetMissing: !((nodes || []).some(function (node) { return String(node.id || '') === String(edge.target || ''); })),
              sourceIsDecoration: !!decorationIds[String(edge.source || '')],
              targetIsDecoration: !!decorationIds[String(edge.target || '')],
              hidden: !!edge.hidden,
              sourceHandle: edge.sourceHandle || '',
              targetHandle: edge.targetHandle || '',
              type: edge.type || '',
            };
          }),
        });
      }, [nodes, edges, settings.canvasDebug]);

      function closeAddPanel() {
        setIsAddPanelOpen(false);
        setAddPanelQuery('');
        setAddPanelCategory('all');
        setPendingInsertEdgeId('');
      }

// When Add Panel opens, preselect the target group from context:
// 1) explicit group selection, 2) pinned/selected node group
      // group_key'i, 3) canvas'taki ilk grup, 4) context.events[0].key.
// User can still change it from the dropdown.
      React.useEffect(function () {
        if (!isAddPanelOpen) return;
        var resolvedKey = '';
// 1) Prefer an explicitly selected group first
        if (selectedGroupKey) {
          resolvedKey = String(selectedGroupKey);
        }
        var contextNode = null;
        if (!resolvedKey && pinnedInspectorNodeId) {
          contextNode = nodes.find(function (n) { return n.id === pinnedInspectorNodeId; }) || null;
        }
        if (!resolvedKey && !contextNode && selectedNodeId) {
          contextNode = nodes.find(function (n) { return n.id === selectedNodeId; }) || null;
        }
        if (!resolvedKey && contextNode) {
          var back = getBackendNodeFromCanvasNode(contextNode);
          if (back && back.group_key) resolvedKey = String(back.group_key);
        }
        if (!resolvedKey) {
// Find the first group_key used on canvas
          var existingKeys = {};
          (nodes || []).forEach(function (n) {
            var b = getBackendNodeFromCanvasNode(n);
            if (b && b.group_key) existingKeys[String(b.group_key)] = true;
          });
          var firstExisting = Object.keys(existingKeys);
          if (firstExisting.length) resolvedKey = firstExisting[0];
        }
        if (!resolvedKey && context && Array.isArray(context.events) && context.events.length) {
          resolvedKey = String(context.events[0].key || '');
        }
        setAddPanelTargetGroupKey(resolvedKey);
// Note: this runs once when Add Panel opens; reopening the panel recalculates context.
// Context is evaluated again on each open.
      }, [isAddPanelOpen, selectedGroupKey, pinnedInspectorNodeId, selectedNodeId, nodes, context]);

      React.useEffect(function () {
        function handleKeyDown(e) {
          var tag = String(e.target && e.target.tagName ? e.target.tagName : '').toUpperCase();
          if (tag === 'INPUT' || tag === 'TEXTAREA' || (e.target && e.target.isContentEditable)) {
            if (e.key === 'Escape' && isAddPanelOpen) {
              closeAddPanel();
            }
            return;
          }
          var cmd = !!(e.ctrlKey || e.metaKey);
          if (cmd && e.key === 'z' && !e.shiftKey) {
            e.preventDefault();
            undo();
            return;
          }
          if (cmd && ((e.key === 'z' && e.shiftKey) || e.key === 'y')) {
            e.preventDefault();
            redo();
            return;
          }
          if (e.key !== 'Escape') {
            return;
          }
          if (isAddPanelOpen) {
            closeAddPanel();
            return;
          }
          if (isInspectorOpen) {
            closeInspector();
          }
        }
        window.addEventListener('keydown', handleKeyDown);
        return function () {
          window.removeEventListener('keydown', handleKeyDown);
        };
      }, [isAddPanelOpen, isInspectorOpen, nodes, edges, historyVersion, selectedNodeId, pinnedInspectorNodeId]);

      function isCanvasDebugEnabled() {
        return true;
      }

      function isCanvasDebugConsoleEnabled() {
        var globalFlag = typeof window !== 'undefined' ? window.CdlCanvasDebugConsole : false;
        return !!(globalFlag || settings.canvasDebugConsole);
      }

      function safeDebugStringify(value) {
        try {
          return JSON.stringify(value, null, 2);
        } catch (_error) {
          try {
            return String(value);
          } catch (_error2) {
            return '[unserializable debug payload]';
          }
        }
      }

      function getSnapshotNodeSummary(nodesList) {
        var list = Array.isArray(nodesList) ? nodesList : [];
        return list.map(function (node) {
          var absolute = getNodeAbsolutePosition(node, null);
          return {
            id: String(node && node.id ? node.id : ''),
            type: String(node && node.type ? node.type : ''),
            parentId: String(node && node.parentId ? node.parentId : ''),
            hidden: !!(node && node.hidden),
            position: node && node.position ? {
              x: Math.round(Number(node.position.x || 0)),
              y: Math.round(Number(node.position.y || 0)),
            } : { x: 0, y: 0 },
            absolute: {
              x: Math.round(Number(absolute.x || 0)),
              y: Math.round(Number(absolute.y || 0)),
            },
            backendType: node && node.data && node.data.backendNode ? String(node.data.backendNode.type || '') : '',
            backendGroupKey: node && node.data && node.data.backendNode ? String(node.data.backendNode.group_key || '') : '',
          };
        });
      }

      function getSnapshotEdgeSummary(edgesList) {
        var list = Array.isArray(edgesList) ? edgesList : [];
        return list.map(function (edge) {
          return {
            id: String(edge && edge.id ? edge.id : ''),
            source: String(edge && edge.source ? edge.source : ''),
            target: String(edge && edge.target ? edge.target : ''),
            hidden: !!(edge && edge.hidden),
            type: String(edge && edge.type ? edge.type : ''),
          };
        });
      }

      function getSnapshotLayerPresence(meta, trackedNodeIds, nodeIds) {
        var trackedIds = Array.isArray(trackedNodeIds) ? trackedNodeIds.map(function (id) { return String(id || ''); }).filter(Boolean) : [];
        var baseLayerIds = Array.isArray(nodeIds) ? nodeIds : [];
        var rawLayerSets = meta && meta.layerSets && typeof meta.layerSets === 'object' ? meta.layerSets : {};
        var normalizedLayerSets = Object.assign({
          snapshotNodes: baseLayerIds,
        }, rawLayerSets);
        var layerNames = Object.keys(normalizedLayerSets);
        var layerPresence = {};
        trackedIds.forEach(function (trackedId) {
          var nodePresence = {};
          layerNames.forEach(function (layerName) {
            var ids = Array.isArray(normalizedLayerSets[layerName]) ? normalizedLayerSets[layerName].map(function (id) { return String(id || ''); }) : [];
            nodePresence[layerName] = ids.indexOf(trackedId) !== -1;
          });
          layerPresence[trackedId] = nodePresence;
        });
        return {
          layerNames: layerNames,
          nodePresence: layerPresence,
        };
      }

      function buildDebugSnapshot(label, nodesList, edgesList, meta) {
        var snapshotMeta = meta || {};
        var nodeSummary = getSnapshotNodeSummary(nodesList);
        var edgeSummary = getSnapshotEdgeSummary(edgesList);
        var nodeIds = nodeSummary.map(function (item) { return item.id; });
        var edgeIds = edgeSummary.map(function (item) { return item.id; });
        var hiddenNodeIds = nodeSummary.filter(function (item) { return item.hidden; }).map(function (item) { return item.id; });
        var groupNodeIds = nodeSummary.filter(function (item) { return item.type === 'group'; }).map(function (item) { return item.id; });
        var parentMap = {};
        var positionMap = {};
        nodeSummary.forEach(function (item) {
          parentMap[item.id] = item.parentId;
          positionMap[item.id] = item.absolute.x + ',' + item.absolute.y;
        });
        var trackedIds = Array.isArray(snapshotMeta.trackedNodeIds) ? snapshotMeta.trackedNodeIds : [];
        var layerPresence = getSnapshotLayerPresence(snapshotMeta, trackedIds, nodeIds);
        return {
          id: 'snap_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
          time: new Date().toLocaleTimeString(),
          label: String(label || 'snapshot'),
          meta: snapshotMeta,
          nodeCount: nodeSummary.length,
          edgeCount: edgeSummary.length,
          groupCount: groupNodeIds.length,
          hiddenNodeCount: hiddenNodeIds.length,
          nodeIds: nodeIds,
          edgeIds: edgeIds,
          hiddenNodeIds: hiddenNodeIds,
          nodeSummary: nodeSummary,
          edgeSummary: edgeSummary,
          parentMap: parentMap,
          positionMap: positionMap,
          trackedLayerNames: layerPresence.layerNames,
          trackedLayerPresence: layerPresence.nodePresence,
          payloadText: safeDebugStringify({
            label: String(label || 'snapshot'),
            meta: snapshotMeta,
            nodeCount: nodeSummary.length,
            edgeCount: edgeSummary.length,
            groupCount: groupNodeIds.length,
            hiddenNodeCount: hiddenNodeIds.length,
            nodeIds: nodeIds,
            edgeIds: edgeIds,
            trackedLayerNames: layerPresence.layerNames,
            trackedLayerPresence: layerPresence.nodePresence,
          }),
        };
      }


      function trackDebugNodeIds(nodeIds) {
        var ids = Array.isArray(nodeIds) ? nodeIds.map(function (id) { return String(id || ''); }).filter(Boolean) : [];
        if (!ids.length) {
          return;
        }
        setTrackedDebugNodeIds(function (prev) {
          var lookup = {};
          (prev || []).forEach(function (id) { lookup[String(id || '')] = true; });
          ids.forEach(function (id) { lookup[id] = true; });
          return Object.keys(lookup);
        });
      }


      function getGroupChildDebugSummary(groupId, nodeList) {
        var targetGroupId = String(groupId || '');
        var list = Array.isArray(nodeList) ? nodeList : [];
        var lookup = {};
        list.forEach(function (node) {
          lookup[String(node && node.id ? node.id : '')] = node;
        });
        return list.filter(function (node) {
          return String(node && node.parentId ? node.parentId : '') === targetGroupId;
        }).map(function (node) {
          var absolute = getNodeAbsolutePosition(node, lookup);
          return {
            id: String(node && node.id ? node.id : ''),
            type: String(node && node.type ? node.type : ''),
            parentId: String(node && node.parentId ? node.parentId : ''),
            relative: node && node.position ? {
              x: Math.round(Number(node.position.x || 0)),
              y: Math.round(Number(node.position.y || 0)),
            } : { x: 0, y: 0 },
            absolute: {
              x: Math.round(Number(absolute.x || 0)),
              y: Math.round(Number(absolute.y || 0)),
            },
            backendX: Math.round(Number(node && node.data && node.data.backendNode ? node.data.backendNode.x || 0 : 0)),
            backendY: Math.round(Number(node && node.data && node.data.backendNode ? node.data.backendNode.y || 0 : 0)),
          };
        });
      }

      function buildGroupDebugSnapshot(groupNode, nodeList) {
        if (!groupNode) {
          return null;
        }
        var absolute = getNodeAbsolutePosition(groupNode, null);
        return {
          groupId: String(groupNode.id || ''),
          categoryKey: String(groupNode.data && groupNode.data.categoryKey ? groupNode.data.categoryKey : ''),
          position: groupNode.position ? {
            x: Math.round(Number(groupNode.position.x || 0)),
            y: Math.round(Number(groupNode.position.y || 0)),
          } : { x: 0, y: 0 },
          absolute: {
            x: Math.round(Number(absolute.x || 0)),
            y: Math.round(Number(absolute.y || 0)),
          },
          childCount: getGroupChildDebugSummary(groupNode.id, nodeList).length,
          children: getGroupChildDebugSummary(groupNode.id, nodeList),
        };
      }

      function buildTrackedNodeTimeline(trackedIds, snapshots) {
        var ids = Array.isArray(trackedIds) ? trackedIds.map(function (id) { return String(id || ''); }).filter(Boolean) : [];
        var list = Array.isArray(snapshots) ? snapshots : [];
        return ids.map(function (trackedId) {
          var timeline = list.map(function (snapshot) {
            var summaryList = Array.isArray(snapshot && snapshot.nodeSummary) ? snapshot.nodeSummary : [];
            var summary = summaryList.find(function (item) { return String(item && item.id ? item.id : '') === trackedId; }) || null;
            var layerPresence = snapshot && snapshot.trackedLayerPresence && snapshot.trackedLayerPresence[trackedId]
              ? snapshot.trackedLayerPresence[trackedId]
              : {};
            return {
              snapshotId: snapshot.id,
              label: snapshot.label,
              time: snapshot.time,
              present: !!summary,
              parentId: summary ? String(summary.parentId || '') : '',
              hidden: summary ? !!summary.hidden : false,
              absolute: summary && summary.absolute ? summary.absolute : null,
              backendType: summary ? String(summary.backendType || '') : '',
              backendGroupKey: summary ? String(summary.backendGroupKey || '') : '',
              layerPresence: layerPresence,
              layerNames: Array.isArray(snapshot && snapshot.trackedLayerNames) ? snapshot.trackedLayerNames : [],
            };
          });
          var firstPresent = timeline.find(function (item) { return item.present; }) || null;
          var lastPresent = null;
          var missingTransitions = [];
          timeline.forEach(function (item, idx) {
            if (item.present) {
              lastPresent = item;
              return;
            }
            if (idx > 0 && timeline[idx - 1] && timeline[idx - 1].present) {
              missingTransitions.push({
                missingAt: item.label,
                missingTime: item.time,
                afterLabel: timeline[idx - 1].label,
                afterTime: timeline[idx - 1].time,
              });
            }
          });
          return {
            id: trackedId,
            firstPresentLabel: firstPresent ? firstPresent.label : '',
            lastPresentLabel: lastPresent ? lastPresent.label : '',
            isPresentInLatest: !!(timeline.length && timeline[timeline.length - 1].present),
            timeline: timeline,
            missingTransitions: missingTransitions,
            payloadText: safeDebugStringify({
              nodeId: trackedId,
              firstPresentLabel: firstPresent ? firstPresent.label : '',
              lastPresentLabel: lastPresent ? lastPresent.label : '',
              isPresentInLatest: !!(timeline.length && timeline[timeline.length - 1].present),
              missingTransitions: missingTransitions,
              timeline: timeline.map(function (item) {
                return {
                  label: item.label,
                  time: item.time,
                  present: item.present,
                  parentId: item.parentId,
                  hidden: item.hidden,
                  layerPresence: item.layerPresence,
                };
              }),
            }),
          };
        });
      }

      function computeDebugSnapshotDiff(previousSnapshot, nextSnapshot) {
        if (!previousSnapshot || !nextSnapshot) {
          return null;
        }
        var previousNodeIds = new Set(previousSnapshot.nodeIds || []);
        var nextNodeIds = new Set(nextSnapshot.nodeIds || []);
        var previousEdgeIds = new Set(previousSnapshot.edgeIds || []);
        var nextEdgeIds = new Set(nextSnapshot.edgeIds || []);
        var addedNodes = (nextSnapshot.nodeIds || []).filter(function (id) { return !previousNodeIds.has(id); });
        var removedNodes = (previousSnapshot.nodeIds || []).filter(function (id) { return !nextNodeIds.has(id); });
        var addedEdges = (nextSnapshot.edgeIds || []).filter(function (id) { return !previousEdgeIds.has(id); });
        var removedEdges = (previousSnapshot.edgeIds || []).filter(function (id) { return !nextEdgeIds.has(id); });
        var parentChanged = [];
        var movedNodes = [];
        var hiddenChanged = [];
        (nextSnapshot.nodeIds || []).forEach(function (id) {
          if (!previousNodeIds.has(id)) return;
          var prevParent = String(previousSnapshot.parentMap && previousSnapshot.parentMap[id] ? previousSnapshot.parentMap[id] : '');
          var nextParent = String(nextSnapshot.parentMap && nextSnapshot.parentMap[id] ? nextSnapshot.parentMap[id] : '');
          if (prevParent !== nextParent) {
            parentChanged.push({ id: id, from: prevParent, to: nextParent });
          }
          var prevPosition = String(previousSnapshot.positionMap && previousSnapshot.positionMap[id] ? previousSnapshot.positionMap[id] : '');
          var nextPosition = String(nextSnapshot.positionMap && nextSnapshot.positionMap[id] ? nextSnapshot.positionMap[id] : '');
          if (prevPosition !== nextPosition) {
            movedNodes.push({ id: id, from: prevPosition, to: nextPosition });
          }
          var previousHidden = (previousSnapshot.hiddenNodeIds || []).indexOf(id) !== -1;
          var nextHidden = (nextSnapshot.hiddenNodeIds || []).indexOf(id) !== -1;
          if (previousHidden !== nextHidden) {
            hiddenChanged.push({ id: id, from: previousHidden, to: nextHidden });
          }
        });
        return {
          id: 'diff_' + previousSnapshot.id + '_' + nextSnapshot.id,
          fromId: previousSnapshot.id,
          toId: nextSnapshot.id,
          fromLabel: previousSnapshot.label,
          toLabel: nextSnapshot.label,
          fromTime: previousSnapshot.time,
          toTime: nextSnapshot.time,
          nodeCountDelta: Number(nextSnapshot.nodeCount || 0) - Number(previousSnapshot.nodeCount || 0),
          edgeCountDelta: Number(nextSnapshot.edgeCount || 0) - Number(previousSnapshot.edgeCount || 0),
          addedNodes: addedNodes,
          removedNodes: removedNodes,
          addedEdges: addedEdges,
          removedEdges: removedEdges,
          parentChanged: parentChanged,
          movedNodes: movedNodes,
          hiddenChanged: hiddenChanged,
          hasChanges: !!(addedNodes.length || removedNodes.length || addedEdges.length || removedEdges.length || parentChanged.length || movedNodes.length || hiddenChanged.length),
        };
      }

      function recordDebugSnapshot(label, nodesList, edgesList, meta) {
        if (!isCanvasDebugEnabled()) {
          return null;
        }
        var snapshot = buildDebugSnapshot(label, nodesList, edgesList, meta || {});
        var signature = [
          snapshot.label,
          snapshot.nodeCount,
          snapshot.edgeCount,
          (snapshot.nodeIds || []).join(','),
          (snapshot.edgeIds || []).join(','),
          safeDebugStringify(snapshot.meta || {}),
        ].join('|');
        if (debugLastSnapshotSignatureRef.current === signature) {
          return snapshot;
        }
        debugLastSnapshotSignatureRef.current = signature;
        if (meta && Array.isArray(meta.trackedNodeIds) && meta.trackedNodeIds.length) {
          trackDebugNodeIds(meta.trackedNodeIds);
        }
        setDebugSnapshots(function (prev) {
          var next = prev.concat([snapshot]);
          if (next.length > 40) {
            next = next.slice(next.length - 40);
          }
          return next;
        });
        return snapshot;
      }

      function downloadDebugJson(filename, payload) {
        var blob = null;
        try {
          blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
          var url = window.URL.createObjectURL(blob);
          var link = document.createElement('a');
          link.href = url;
          link.download = filename;
          document.body.appendChild(link);
          link.click();
          document.body.removeChild(link);
          window.setTimeout(function () {
            window.URL.revokeObjectURL(url);
          }, 500);
        } catch (_error) {}
      }

      function buildAllDebugExportPayload() {
        var exportTrackedNodeIds = Array.isArray(latestTrackedDebugNodeIdsRef.current)
          ? latestTrackedDebugNodeIdsRef.current
          : (Array.isArray(trackedDebugNodeIds) ? trackedDebugNodeIds : []);
        return {
          exportedAt: new Date().toISOString(),
          view: 'all',
          entries: debugEntries,
          snapshots: debugSnapshots,
          trackedNodeIds: exportTrackedNodeIds,
          trackedTimeline: buildTrackedNodeTimeline(exportTrackedNodeIds, debugSnapshots),
          diffs: debugSnapshots.map(function (snapshot, idx) {
            if (idx === 0) return null;
            return computeDebugSnapshotDiff(debugSnapshots[idx - 1], snapshot);
          }).filter(Boolean),
        };
      }

      function buildDebugViewExportPayload(viewKey) {
        var filterNeedle = String(debugFilter || '').trim().toLowerCase();
        var matchesFilter = function (entry) {
          if (!filterNeedle) return true;
          return String(entry.type || '').toLowerCase().indexOf(filterNeedle) !== -1;
        };
        var allPayload = buildAllDebugExportPayload();
        if (viewKey === 'live') {
          return {
            exportedAt: new Date().toISOString(),
            view: viewKey,
            filter: debugFilter,
            entries: debugEntries.filter(matchesFilter),
          };
        }
        if (viewKey === 'drag') {
          return {
            exportedAt: new Date().toISOString(),
            view: viewKey,
            filter: debugFilter,
            entries: debugEntries.filter(function (entry) {
              return isDragDebugEvent(entry.type) && matchesFilter(entry);
            }),
          };
        }
        if (viewKey === 'snapshots') {
          return {
            exportedAt: new Date().toISOString(),
            view: viewKey,
            filter: debugFilter,
            snapshots: debugSnapshots.filter(function (snapshot) {
              if (!filterNeedle) return true;
              return String(snapshot.label || '').toLowerCase().indexOf(filterNeedle) !== -1;
            }),
          };
        }
        if (viewKey === 'diffs') {
          return {
            exportedAt: new Date().toISOString(),
            view: viewKey,
            filter: debugFilter,
            diffs: allPayload.diffs.filter(function (diff) {
              if (!filterNeedle) return true;
              return String(diff.fromLabel || '').toLowerCase().indexOf(filterNeedle) !== -1 || String(diff.toLabel || '').toLowerCase().indexOf(filterNeedle) !== -1;
            }),
          };
        }
        if (viewKey === 'tracked') {
          var timelines = buildTrackedNodeTimeline(trackedDebugNodeIds, debugSnapshots);
          return {
            exportedAt: new Date().toISOString(),
            view: viewKey,
            filter: debugFilter,
            trackedNodeIds: trackedDebugNodeIds,
            trackedTimeline: timelines.filter(function (item) {
              if (!filterNeedle) return true;
              return String(item.id || '').toLowerCase().indexOf(filterNeedle) !== -1;
            }),
          };
        }
        return allPayload;
      }

      function exportDebugSession() {
        downloadDebugJson('codela-flowboard-debug-session-' + Date.now() + '.json', buildAllDebugExportPayload());
      }

      function exportDebugCurrentView() {
        downloadDebugJson('codela-flowboard-debug-' + String(debugView || 'view') + '-' + Date.now() + '.json', buildDebugViewExportPayload(debugView));
      }


      function getDebugViewLabel(viewKey) {
        const labels = {
          diffs: 'Farklar',
        snapshots: 'Anl\u0131k Durum',
        live: 'Canl\u0131 Ak\u0131\u015f',
          tracked: 'Takipli Node',
        drag: 'Focus Ge\u00e7i\u015fleri',
        };
        return labels[viewKey] || String(viewKey || 'Debug');
      }

      function getDebugViewHelp(viewKey) {
        if (viewKey === 'diffs') return 'En \u00f6nemli de\u011fi\u015fiklikler burada. Kaybolan, eklenen ve yer de\u011fi\u015ftiren node/edge farklar\u0131n\u0131 h\u0131zl\u0131ca g\u00f6r.';
        if (viewKey === 'tracked') return "Belirli node'un hangi a\u015famada g\u00f6r\u00fcn\u00fcp kayboldu\u011funu izlemek i\u00e7in kullan.";
        if (viewKey === 'snapshots') return 'Kritik anlar\u0131n \u00f6zet g\u00f6r\u00fcnt\u00fcs\u00fc. Say\u0131lar ve tam payload birlikte tutulur.';
        if (viewKey === 'drag') return 'Focus ge\u00e7i\u015fi ve kategori se\u00e7imi ak\u0131\u015f\u0131 burada izlenir.';
        return 'Canl\u0131 event ak\u0131\u015f\u0131. Uzun JSON altta, k\u0131sa insan okunur \u00f6zet \u00fcstte g\u00f6sterilir.';
      }

      function isDragDebugEvent(type) {
        type = String(type || '');
        return type.indexOf('group_focus') === 0 || type.indexOf('category_focus') === 0;
      }

      function getDebugEntryTone(type) {
        type = String(type || '');
        if (type.indexOf('after_save') !== -1 || type.indexOf('save') !== -1) return 'accent';
        if (isDragDebugEvent(type)) return 'success';
        if (type.indexOf('runtime_') === 0 || type.indexOf('flow_groups_built') === 0) return 'neutral';
        return 'neutral';
      }

      function getDebugEntrySummary(type, payload) {
        payload = payload || {};
        type = String(type || '');
        if (type === 'flow_groups_built') {
          return [
            'Node: ' + String(payload.nodeCount || 0),
            'Edge: ' + String(payload.edgeCount || 0),
            'Group: ' + String(Array.isArray(payload.groups) ? payload.groups.length : 0)
          ];
        }
        if (type === 'runtime_graph_snapshot') {
          return [
            'Node: ' + String(payload.nodeCount || 0),
            'Edge: ' + String(payload.edgeCount || 0)
          ];
        }
        return [];
      }

      function appendDebugEntry(type, payload) {
        if (debugPausedRef.current) {
          return;
        }
        setDebugEntries(function (prev) {
          var next = prev.concat([{
            id: 'dbg_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
            time: new Date().toLocaleTimeString(),
            type: String(type || 'event'),
            payload: payload || null,
            payloadText: safeDebugStringify(payload || null),
            summaryItems: getDebugEntrySummary(type, payload),
            tone: getDebugEntryTone(type),
          }]);
          if (next.length > 250) {
            next = next.slice(next.length - 250);
          }
          return next;
        });
      }

      function debugLog(type, payload) {
        if (!isCanvasDebugEnabled()) {
          return;
        }
        appendDebugEntry(type, payload);
        if (!isCanvasDebugConsoleEnabled()) {
          return;
        }
        try {
          window.console.groupCollapsed('[CdlCanvas]', type);
          window.console.log(payload);
          window.console.groupEnd();
        } catch (_error) {}
      }

      React.useEffect(function () {
        debugPausedRef.current = !!isDebugPaused;
      }, [isDebugPaused]);

      React.useEffect(function () {
        appendDebugEntry('debug_auto_enabled', {
          message: 'Canvas debug panel attached',
        });
        if (isCanvasDebugConsoleEnabled()) {
          try {
            window.console.info('[CdlCanvas] debug_auto_enabled');
          } catch (_error) {}
        }
      }, []);

      React.useEffect(function () {
        if (!nodes.length && !edges.length) {
          return;
        }
        recordDebugSnapshot('initial_snapshot', nodes, edges, {
          source: 'auto',
          reason: 'page_open',
          layerSets: {
            runtimeNodes: (nodes || []).map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
            contentNodes: getCanvasContentNodes(nodes).map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
          },
        });
      }, []);

      function getNodeProtectionData(node) {
        if (!node) {
          return {};
        }
        if (node.data && node.data.backendNode) {
          return node.data.backendNode;
        }
        if (node.data) {
          return node.data;
        }
        return node;
      }


function getBackendNodeFromCanvasNode(node) {
  if (!node) {
    return null;
  }
  if (node.data && node.data.backendNode) {
    return node.data.backendNode;
  }
  return node;
}

function isEditableCanvasNode(node) {
  if (!node) {
    return false;
  }
  if (String(node.id || '').indexOf('cdl-cat-') === 0) {
    return false;
  }
  if (node.type === 'cdlCategoryGroup' || node.type === 'group') {
    return false;
  }
  if (node.type === 'cdlCategoryLabel') {
    return false;
  }
  if (node.data && node.data.isDecoration) {
    return false;
  }
  if (node.data && !node.data.backendNode && String(node.id || '').indexOf('cdl-cat-') === 0) {
    return false;
  }
  return true;
}

function isCategoryGroupNode(node) {
  return !!(node && (node.type === 'cdlCategoryGroup' || node.type === 'group') && node.data && node.data.isDecoration);
}

function isDecorationNode(node) {
  if (!node) {
    return false;
  }
  if (String(node.id || '').indexOf('cdl-cat-') === 0) {
    return true;
  }
  if (node.type === 'cdlCategoryLabel' || isCategoryGroupNode(node)) {
    return true;
  }
  return !!(node.data && node.data.isDecoration);
}

function getCanvasContentNodes(nodesList) {
  return (nodesList || []).filter(function (node) {
    return !isDecorationNode(node);
  });
}

function getEventGroupKeyFromContext(eventKey, context) {
  var targetEventKey = String(eventKey || '');
  var groups = context && Array.isArray(context.events) ? context.events : [];
  for (var i = 0; i < groups.length; i += 1) {
    var group = groups[i];
    var events = group && Array.isArray(group.events) ? group.events : [];
    for (var j = 0; j < events.length; j += 1) {
      var event = events[j];
      if (String(event && event.key ? event.key : '') === targetEventKey) {
        return String(group && group.key ? group.key : '');
      }
    }
  }
  return '';
}

function isProtectedNode(node) {
  var rawNode = getBackendNodeFromCanvasNode(node);
  var data = node && node.data ? node.data : {};
  // Settings-managed nodes remain controlled by the system even when enabled.
  // Because connection logic belongs to the backend, they cannot be edited from canvas.
  if (isSystemManagedNode(node)) return true;
  return !!(
    (rawNode && (rawNode.locked || isFalseLike(rawNode.enabled) || isFalseLike(rawNode.is_enabled))) ||
    data.isProtected ||
    data.locked ||
    isFalseLike(data.enabled) ||
    isFalseLike(data.is_enabled)
  );
}

function buildSeedLookup() {
  var seedState = context && context.seed ? context.seed : { nodes: [], edges: [] };
  var seedNodes = Array.isArray(seedState.nodes) ? seedState.nodes : [];
  var seedEdges = Array.isArray(seedState.edges) ? seedState.edges : [];
  var nodeById = {};
  var parentById = {};
  var triggerEvents = {};
  var filterSignatures = {};

  seedNodes.forEach(function (seedNode) {
    if (!seedNode || !seedNode.id) return;
    nodeById[String(seedNode.id)] = seedNode;
    if (String(seedNode.type || '') === 'trigger' && seedNode.event) {
      triggerEvents[String(seedNode.event)] = true;
    }
  });

  seedEdges.forEach(function (edge) {
    if (!edge || !edge.from || !edge.to) return;
    parentById[String(edge.to)] = String(edge.from);
  });

  seedNodes.forEach(function (seedNode) {
    if (!seedNode || String(seedNode.type || '') !== 'filter') return;
    var parentId = parentById[String(seedNode.id)] || '';
    var parentNode = parentId ? nodeById[parentId] : null;
    var eventKey = parentNode && String(parentNode.type || '') === 'trigger' ? String(parentNode.event || '') : '';
    if (!eventKey) return;
    var sig = [
      eventKey,
      String(seedNode.from_status || ''),
      String(seedNode.to_status || '')
    ].join('|');
    filterSignatures[sig] = true;
  });

  return {
    triggerEvents: triggerEvents,
    filterSignatures: filterSignatures,
  };
}

const seedLookup = React.useMemo(function () {
  return buildSeedLookup();
}, [context.seed]);

// Declared here -- before getNodeEventFromFlow and isSystemManagedNode -- to avoid
// a Temporal Dead Zone ReferenceError. Both functions reference flowGroups in
// their bodies and are called as early as inspectorIsSettingsManaged (~line 1396),
// which is before the original declaration site at ~line 2092.
const flowGroups = React.useMemo(function () {
  return buildFlowGroups(nodes, edges);
}, [nodes, edges]);

function getNodeEventFromFlow(node) {
  var backendNode = getBackendNodeFromCanvasNode(node);
  if (!backendNode) return '';
  if (String(backendNode.type || '') === 'trigger') {
    return String(backendNode.event || '');
  }
  var triggerId = flowGroups && flowGroups.primaryTriggerMap ? flowGroups.primaryTriggerMap[String(node && node.id || '')] : '';
  if (!triggerId) return '';
  var triggerNode = (nodes || []).find(function (item) { return String(item.id || '') === String(triggerId); }) || null;
  var triggerBackendNode = getBackendNodeFromCanvasNode(triggerNode);
  return triggerBackendNode ? String(triggerBackendNode.event || '') : '';
}

// Determine whether a node is settings-managed. Backend now sends
// availability_source/system_managed fields as well;
// for old state payloads we still apply the backward-compatible source !== 'canvas' rule.
function isSystemManagedNode(node) {
  var bn = getBackendNodeFromCanvasNode(node);
  if (!bn) return false;
  var type = String(bn.type || '').toLowerCase();
  var src = String(bn.source || '').toLowerCase();
  var avs = String(bn.availability_source || '').toLowerCase();
  // Canvas-created nodes are never treated as readonly just because they share the same event.
  if (src === 'canvas' || avs === 'canvas') return false;
  if (bn.system_managed) return true;
  if (avs === 'settings') return true;
  if (type === 'trigger' && /^trigger_/.test(String(bn.id || (node && node.id) || '')) && src !== 'canvas' && avs !== 'canvas') return true;
  // Final seed-based safeguard: even when old saved states miss source/system_managed,
  // trigger/filter definitions coming from seed stay readonly in the canvas inspector.
  if (type === 'trigger') {
    var triggerEvent = String(bn.event || getNodeEventFromFlow(node) || '');
    if (triggerEvent && seedLookup.triggerEvents[triggerEvent]) {
      return true;
    }
  }
  if (type === 'filter') {
    var filterEvent = String(getNodeEventFromFlow(node) || '');
    var filterSig = [filterEvent, String(bn.from_status || ''), String(bn.to_status || '')].join('|');
    if (filterEvent && seedLookup.filterSignatures[filterSig]) {
      return true;
    }
  }
  // Backward compatibility: settings/seed/native trigger-filter-action nodes stay readonly on canvas.
  if ((type === 'trigger' || type === 'filter' || type === 'action_internal') && src !== '' && src !== 'canvas') {
    return true;
  }
  return false;
}

// Settings-managed disabled node: system-managed AND enabled === 0
function isSettingsDisabledNode(node) {
  var bn = getBackendNodeFromCanvasNode(node);
  if (!bn) return false;
  if (bn.locked_by_settings) return true;
  return isSystemManagedNode(node) && (isFalseLike(bn.enabled) || isFalseLike(bn.is_enabled));
}

function isSeedTriggerNode(node) {
  var bn = getBackendNodeFromCanvasNode(node);
  if (!bn) return false;
  var src = String(bn.source || '').toLowerCase();
  var avs = String(bn.availability_source || '').toLowerCase();
  return String(bn.type || '') === 'trigger' && /^trigger_/.test(String(bn.id || (node && node.id) || '')) && src !== 'canvas' && avs !== 'canvas';
}

function canDeleteNode(node) {
  if (!node) return false;
  if (isSystemManagedNode(node)) return false;
  if (isSeedTriggerNode(node)) return false;
  var bn = getBackendNodeFromCanvasNode(node);
  if (bn && bn.locked) return false;
  return true;
}

      function isProtectedEdge(edge, currentNodes) {
        if (!edge) {
          return false;
        }
        var edgeData = edge.data || {};
        if (edgeData.targetLocked || edgeData.targetProtected || edgeData.targetDisabled || edgeData.protected) {
          return true;
        }
        var targetId = edge && edge.target ? String(edge.target) : '';
        if (!targetId) {
          return false;
        }
        var targetNode = (currentNodes || nodes).find(function (node) { return String(node.id) === targetId; }) || null;
        return isProtectedNode(targetNode);
      }

      function findInspectorNode() {
  var byLastClicked = lastClickedNodeIdRef.current
    ? nodes.find(function (node) {
        return node.id === lastClickedNodeIdRef.current && isEditableCanvasNode(node);
      }) || null
    : null;
  if (byLastClicked) {
    return byLastClicked;
  }
  if (selectedNode && isEditableCanvasNode(selectedNode)) {
    return selectedNode;
  }
  if (selectedNodeId) {
    var selected = nodes.find(function (node) {
      return node.id === selectedNodeId && isEditableCanvasNode(node);
    }) || null;
    if (selected) {
      return selected;
    }
  }
  return nodes.find(function (node) { return isEditableCanvasNode(node); }) || null;
}

      function handleDeleteEdge(edgeId) {
        if (isOverviewMode) {
          debugLog('edge_delete_blocked', { edgeId: edgeId, reason: 'overview_read_only' });
          return;
        }
        setEdges(function (currentEdges) {
          var protectedEdge = currentEdges.find(function (edge) { return edge.id === edgeId; }) || null;
          if (protectedEdge && isProtectedEdge(protectedEdge, nodes)) {
            debugLog('edge_delete_blocked', {
              edgeId: edgeId,
              targetId: protectedEdge ? protectedEdge.target : '',
              reason: 'protected_target',
            });
            return currentEdges;
          }
          pushHistorySnapshot(createHistorySnapshot());
          debugLog('edge_deleted', { edgeId: edgeId });
          var nextEdges = currentEdges.filter(function (edge) {
            return edge.id !== edgeId;
          });
          setNodes(function (currentNodes) {
            return composeCanvasNodes(currentNodes, nextEdges);
          });
          markDirty('Edge removed');
          return nextEdges;
        });
      }

      function handleInsertNodeOnEdge(edgeId) {
        if (isOverviewMode) {
          debugLog('edge_insert_blocked', { edgeId: edgeId, reason: 'overview_read_only' });
          return;
        }
        setPendingInsertEdgeId(String(edgeId || ''));
        setIsAddPanelOpen(true);
        setAddPanelQuery('');
        setAddPanelCategory('all');
      }

      const eventOptions = React.useMemo(function () {
        return getEventOptions(context);
      }, [context]);

      const orderStatusOptions = React.useMemo(function () {
        return getOrderStatusOptions(settings);
      }, [settings]);

      const customActionOptions = React.useMemo(function () {
        return (context.customActions || []).filter(function (definition) {
          var type = String(definition && definition.type ? definition.type : '');
          return type !== 'action_wait' && type !== 'action_order_meta' && type !== 'action_order_meta_delete' && type !== 'action_customer_meta' && type !== 'action_customer_meta_delete' && type !== 'action_cargo_tracking_update' && type !== 'action_cargo_tracking_clear' && type !== 'action_payment_reminder_send_now' && type !== 'action_cart_recovery_send_now' && type !== 'action_finance_official_invoice_email_send_now' && type !== 'action_fraud_notify_admin_now' && type !== 'action_email_send_order_summary_now' && type !== 'action_sms_send_order_notification_now' && type !== 'action_whatsapp_send_order_notification_now' && type !== 'action_review_request_send_now' && type !== 'action_cargo_tracking_notify_now' && type !== 'action_delay_alert_send_now' && type !== 'action_stock_alert_send_now' && type !== 'action_kvkk_order_communication_preferences' && type !== 'action_kvkk_order_consent' && !isStateActionDefinition(definition) && !isTargetStatusActionDefinition(definition);
        }).map(function (definition) {
          return {
            value: String(definition.type),
            label: String(definition.label || definition.type),
            description: String(definition.description || ''),
            kind: String(definition.kind || ''),
            type: String(definition.type || ''),
            event_prefix: String(definition.event_prefix || ''),
            group: String(definition.group || ''),
          };
        });
      }, [context]);

      const recommendedAddPanelTypes = React.useMemo(function () {
        return [
          'trigger',
          'filter',
          'condition',
          'action_internal',
          'action_external',
          'action_state_generic',
          'action_order_cart_status_generic',
          'action_ticket_status_generic',
          'action_meta_generic',
          'action_wait',
        ];
      }, []);

      const addPanelItems = React.useMemo(function () {
        var baseItems = [
          {
            type: 'trigger',
            label: getCanvasI18n('addItemTriggerLabel', 'Trigger'),
            desc: getCanvasI18n('addItemTriggerDesc', 'Start the flow when an event occurs'),
            icon: 'trigger',
            accent: 'cdl-add-item--trigger',
            groupKey: 'core',
            groupTitle: getCanvasI18n('tabCore', 'Core'),
            searchTerms: 'event start workflow trigger',
          },
          {
            type: 'filter',
            label: getCanvasI18n('addItemFilterLabel', 'Filter'),
            desc: getCanvasI18n('addItemFilterDesc', 'Add a condition and decision step to the flow'),
            icon: 'filter',
            accent: 'cdl-add-item--filter',
            groupKey: 'core',
            groupTitle: getCanvasI18n('tabCore', 'Core'),
            searchTerms: 'condition rule logic compare',
          },
          {
            type: 'condition',
            label: getCanvasI18n('addItemConditionLabel', 'Condition'),
            desc: getCanvasI18n('addItemConditionDesc', 'Branch the flow into true or false paths'),
            icon: 'condition',
            accent: 'cdl-add-item--condition',
            groupKey: 'core',
            groupTitle: getCanvasI18n('tabCore', 'Core'),
            searchTerms: 'if else branch true false condition compare',
          },
          {
            type: 'action_internal',
            label: getCanvasI18n('addItemInternalNotificationLabel', 'Internal notification'),
            desc: getCanvasI18n('addItemInternalNotificationDesc', 'Send email, SMS, or WhatsApp'),
            icon: 'email',
            accent: 'cdl-add-item--internal',
            groupKey: 'notifications',
            groupTitle: getCanvasI18n('groupNotifications', 'Notifications'),
            searchTerms: 'email sms whatsapp notification message',
          },
          {
            type: 'action_external',
            label: getCanvasI18n('nodeTypeWebhook', 'Webhook'),
            desc: getCanvasI18n('addItemWebhookDesc', 'POST data to an external URL'),
            icon: 'webhook',
            accent: 'cdl-add-item--external',
            groupKey: 'integrations',
            groupTitle: getCanvasI18n('tabIntegrations', 'Integrations'),
            searchTerms: 'webhook api post url integration',
          },
          {
            type: 'action_state_generic',
            label: getCanvasI18n('friendlyChangeModuleState', 'Change module state'),
            desc: getCanvasI18n('addItemModuleStateDesc', 'Update a module state from one place'),
            icon: 'state',
            accent: 'cdl-add-item--custom',
            groupKey: 'data',
            groupTitle: getCanvasI18n('groupData', 'Data & State'),
            searchTerms: 'state status active paused pending notified consent visibility mode module',
            familyKey: 'state',
            familyTitle: getCanvasI18n('familyState', 'State & Visibility'),
            
          },
          {
            type: 'action_order_cart_status_generic',
            label: getCanvasI18n('friendlyChangeOrderCartStatus', 'Update status'),
            desc: getCanvasI18n('addItemOrderCartStatusDesc', 'Update the status of orders, carts, and related records'),
            icon: 'status',
            accent: 'cdl-add-item--custom',
            groupKey: 'data',
            groupTitle: getCanvasI18n('groupData', 'Data & State'),
            searchTerms: 'order cart status fraud eft quote commerce status target status',
            familyKey: 'status',
            familyTitle: getCanvasI18n('familyOrderCartStatus', 'Status Actions'),
            
          },
          {
            type: 'action_ticket_status_generic',
            label: getCanvasI18n('friendlyChangeTicketStatus', 'Change ticket status'),
            desc: getCanvasI18n('addItemTicketStatusDesc', 'Update support ticket status from one place'),
            icon: 'ticket',
            accent: 'cdl-add-item--custom',
            groupKey: 'support',
            groupTitle: getCanvasI18n('groupSupport', 'Support'),
            searchTerms: 'ticket support helpdesk status target status',
            familyKey: 'support',
            familyTitle: getCanvasI18n('familySupport', 'Support Actions'),
            
          },
          {
            type: 'action_meta_generic',
            label: getCanvasI18n('addItemMetaUpdateLabel', 'Update meta'),
            desc: getCanvasI18n('addItemMetaUpdateDesc', 'Write, update, or remove order or customer meta'),
            icon: 'meta',
            accent: 'cdl-add-item--custom',
            groupKey: 'data',
            groupTitle: getCanvasI18n('groupData', 'Data & State'),
            searchTerms: 'meta order customer set remove update delete',
            familyKey: 'meta',
            familyTitle: getCanvasI18n('familyMeta', 'Meta Actions'),
            
          },
          {
            type: 'action_wait',
            label: getCanvasI18n('addItemWaitLabel', 'Wait'),
            desc: getCanvasI18n('addItemWaitDesc', 'Pause the flow and continue after a set delay'),
            icon: 'timing',
            accent: 'cdl-add-item--custom',
            groupKey: 'timing',
            groupTitle: getCanvasI18n('groupTiming', 'Timing & Follow-up'),
            searchTerms: 'wait delay pause minutes flow timing',
            familyKey: 'timing',
            familyTitle: getCanvasI18n('familyTiming', 'Wait & Follow-up'),
          },
        ];
        return baseItems.concat(customActionOptions.map(buildCustomAddItem));
      }, [customActionOptions]);

      const addPanelGroups = React.useMemo(function () {
        var query = String(addPanelQuery || '').trim().toLowerCase();
        var filteredItems = !query
          ? addPanelItems
          : addPanelItems.filter(function (item) {
              return getAddPanelSearchBlob(item).indexOf(query) !== -1;
            });
        return groupAddItems(filteredItems, { includeOverflow: !!query });
      }, [addPanelItems, addPanelQuery]);

      const selectedNode = React.useMemo(function () {
        return nodes.find(function (node) {
          return node.id === selectedNodeId;
        }) || null;
      }, [nodes, selectedNodeId]);

      // pinnedInspectorNodeId wins; blank-canvas clicks or edge selection should not clear content
      const inspectorNode = React.useMemo(function () {
        if (pinnedInspectorNodeId) {
          var found = nodes.find(function (n) { return n.id === pinnedInspectorNodeId; });
          if (found) return found;
        }
        return selectedNode;
      }, [pinnedInspectorNodeId, nodes, selectedNode]);


      const inspectorBackendNode = inspectorNode && inspectorNode.data
        ? (inspectorNode.data.backendNode || {})
        : null;
      const inspectorIsSettingsManaged = inspectorNode ? isSystemManagedNode(inspectorNode) : false;
      const inspectorIsEnabled = inspectorBackendNode
        ? (!isFalseLike(inspectorBackendNode.enabled) && !isFalseLike(inspectorBackendNode.is_enabled))
        : false;
      var inspectorIdentityIcon = inspectorBackendNode && inspectorBackendNode.type === 'trigger'
        ? 'trigger'
        : inspectorBackendNode && inspectorBackendNode.type === 'filter'
          ? 'filter'
          : inspectorBackendNode && inspectorBackendNode.type === 'condition'
            ? 'condition'
          : inspectorBackendNode && String(inspectorBackendNode.channel || '').toLowerCase() === 'email'
            ? 'email'
            : inspectorBackendNode && String(inspectorBackendNode.channel || '').toLowerCase() === 'sms'
              ? 'notification'
              : inspectorBackendNode && String(inspectorBackendNode.channel || '').toLowerCase() === 'whatsapp'
                ? 'notification'
                : inspectorBackendNode && inspectorBackendNode.type === 'action_external'
                  ? 'webhook'
                  : inspectorBackendNode && inspectorBackendNode.type === 'action_meta_generic'
                      ? 'meta'
                      : 'status';

      function startInspectorHeadTitleEdit() {
        if (!inspectorNode || !inspectorBackendNode) return;
        setEditingTitleNodeId(inspectorNode.id);
        setEditingTitleValue(String(inspectorBackendNode.label || ''));
      }

      function commitInspectorHeadTitleEdit() {
        if (!inspectorNode || !inspectorBackendNode) return;
        var nextLabel = String(editingTitleValue || '').trim();
        updateNodeData(inspectorNode.id, Object.assign({}, inspectorBackendNode, { label: nextLabel }));
        setEditingTitleNodeId('');
      }

      function cancelInspectorHeadTitleEdit() {
        setEditingTitleNodeId('');
        setEditingTitleValue(String((inspectorBackendNode && inspectorBackendNode.label) || ''));
      }

      // Stable ref - if callbacks change, nodeTypes still should not be recreated or unmounted
      var _nodeCallbacksRef = React.useRef({});

      const openNodeDetails = React.useCallback(function (nodeId) {
        if (isOverviewMode) {
          return;
        }
        var targetNode = nodes.find(function (node) { return node.id === nodeId; }) || null;
        if (!targetNode || !isEditableCanvasNode(targetNode)) {
          return;
        }
        lastClickedNodeIdRef.current = targetNode.id;
        setSelectedNodeId(targetNode.id);
        setPinnedInspectorNodeId(targetNode.id);
        setSelectedEdgeId('');
        setIsInspectorOpen(true);
      }, [nodes, isOverviewMode]);

      const selectNodeById = React.useCallback(function (nodeId) {
        if (isOverviewMode) {
          return;
        }
        var targetNode = nodes.find(function (node) { return node.id === nodeId; }) || null;
        if (!targetNode || !isEditableCanvasNode(targetNode)) {
          return;
        }
        lastClickedNodeIdRef.current = targetNode.id;
        setSelectedNodeId(targetNode.id);
        setPinnedInspectorNodeId(targetNode.id);
        setSelectedEdgeId('');
      }, [nodes, isOverviewMode]);

      const openAddPanelForNode = React.useCallback(function (nodeId) {
        if (isOverviewMode) {
          return;
        }
        var targetNode = nodes.find(function (node) { return node.id === nodeId; }) || null;
        if (!targetNode || !isEditableCanvasNode(targetNode)) {
          return;
        }
        lastClickedNodeIdRef.current = targetNode.id;
        setSelectedNodeId(targetNode.id);
        setPinnedInspectorNodeId(targetNode.id);
        setSelectedEdgeId('');
        setIsAddPanelOpen(true);
        setAddPanelQuery('');
        setAddPanelCategory('all');
      }, [nodes, isOverviewMode]);

      const focusNodeById = React.useCallback(function (nodeId, zoomHint) {
        var targetNode = nodes.find(function (node) { return node.id === nodeId; }) || null;
        if (!targetNode || !isEditableCanvasNode(targetNode)) {
          return;
        }
        if (isOverviewMode) {
          var categoryKey = getNodeCategoryKey(targetNode, nodes, flowGroups);
          if (categoryKey) {
            focusCategoryKey(categoryKey, targetNode.id);
          }
          return;
        }
        lastClickedNodeIdRef.current = targetNode.id;
        setSelectedNodeId(targetNode.id);
        setPinnedInspectorNodeId(targetNode.id);
        setSelectedEdgeId('');
        focusNodeInViewport(targetNode, typeof zoomHint === 'number' ? zoomHint : 1.35);
      }, [nodes, flowGroups, isOverviewMode]);

      // Keep the ref synchronized on every render; nodeTypes read from ref instead of closure
      _nodeCallbacksRef.current = {
        openNodeDetails: openNodeDetails,
        openAddPanelForNode: openAddPanelForNode,
        selectNodeById: selectNodeById,
        focusNodeById: focusNodeById,
      };

      // Empty deps: nodeTypes must never be recreated, so selection and double-click keep working
      const nodeTypes = React.useMemo(function () {
        var ref = _nodeCallbacksRef;
        return {
          codelaNode: function WrappedCodelaNode(props) {
            var data = Object.assign({}, props.data || {}, {
              onQuickDetails: function (id) { var fn = ref.current.openNodeDetails; fn && fn(id); },
              onQuickAdd: function (id) { var fn = ref.current.openAddPanelForNode; fn && fn(id); },
              onActivate: function (id) { var fn = ref.current.selectNodeById; fn && fn(id); },
              onFocusNode: function (id, zoom) { var fn = ref.current.focusNodeById; fn && fn(id, zoom); },
            });
            return window.CdlFlowReactNodes.nodeTypes.codelaNode(Object.assign({}, props, { data: data }));
          },
          cdlCategoryGroup: function CategoryGroupNode(props) {
            return window.CdlFlowReactNodes.nodeTypes.cdlCategoryGroup(props);
          },
          group: function GroupNode(props) {
            return window.CdlFlowReactNodes.nodeTypes.group(props);
          },
          cdlCategoryLabel: window.CdlFlowReactNodes.nodeTypes.cdlCategoryLabel,
        };
      }, []);

      const edgeTypes = React.useMemo(function () {
        return window.CdlFlowReactNodes.edgeTypes;
      }, []);

      React.useEffect(function () {
        setEdges(function (currentEdges) {
          return currentEdges.map(function (edge) {
            var targetNode = nodes.find(function (n) { return n.id === edge.target; }) || null;
            var protEdge = isProtectedEdge(edge, nodes);
            return Object.assign({}, edge, {
              type: 'codelaEdge',
              markerEnd: { type: MarkerType.ArrowClosed },
              deletable: !protEdge,
              data: Object.assign({}, edge.data, {
                onDelete: handleDeleteEdge,
                onInsertNode: handleInsertNodeOnEdge,
                targetLocked: protEdge,
                targetProtected: protEdge,
                targetDisabled: protEdge,
                lockedBySettings: isSettingsDisabledNode(targetNode),
                systemManaged: isSystemManagedNode(targetNode),
              }),
            });
          });
        });
      }, []);

      function markDirty(message) {
        stateRevisionRef.current += 1;
        var scheduledRevision = stateRevisionRef.current;
        setSaveState('dirty');
        setFeedback(message || getCanvasI18n('unsavedChanges', 'Unsaved changes'));
        if (autosaveEnabledRef.current) {
          if (autosaveTimerRef.current) {
            clearTimeout(autosaveTimerRef.current);
            autosaveTimerRef.current = null;
          }
          autosaveTimerRef.current = window.setTimeout(function () {
            autosaveTimerRef.current = null;
            if (isDraggingNodeRef.current) return;
              persist({ requestedRevision: scheduledRevision }).catch(function () { /* user can save manually */ });
          }, 3000);
        }
      }

      function cancelPendingAutosave() {
        if (autosaveTimerRef.current) {
          clearTimeout(autosaveTimerRef.current);
          autosaveTimerRef.current = null;
        }
      }

      function syncLatestRuntimeRefs(nextNodes, nextEdges) {
        if (Array.isArray(nextNodes)) {
          latestNodesRef.current = nextNodes;
        }
        if (Array.isArray(nextEdges)) {
          latestEdgesRef.current = nextEdges;
        }
      }

      function createRuntimeEdge(sourceId, targetId, sourceHandle, branchLabel) {
        return {
          id: Adapter.createEdgeId(sourceId, targetId, sourceHandle || ''),
          type: 'codelaEdge',
          source: String(sourceId),
          target: String(targetId),
          sourceHandle: sourceHandle || undefined,
          markerEnd: { type: MarkerType.ArrowClosed },
          deletable: true,
          selectable: true,
          data: { onDelete: handleDeleteEdge, onInsertNode: handleInsertNodeOnEdge, sourceHandle: sourceHandle || '', branchLabel: branchLabel || '' },
        };
      }

      function repairEdgesAfterNodeRemoval(currentEdges, removedNodeIds) {
        var removedLookup = {};
        (removedNodeIds || []).forEach(function (nodeId) {
          if (nodeId) removedLookup[String(nodeId)] = true;
        });
        var removedKeys = Object.keys(removedLookup);
        if (!removedKeys.length) {
          return Array.isArray(currentEdges) ? currentEdges : [];
        }

        var edgesList = Array.isArray(currentEdges) ? currentEdges : [];
        var removedAdjacency = {};
        var externalEntryEdges = [];
        var nextEdges = [];
        var existingLookup = {};

        edgesList.forEach(function (edge) {
          if (!edge) return;
          var source = String(edge.source || '');
          var target = String(edge.target || '');
          var sourceRemoved = !!removedLookup[source];
          var targetRemoved = !!removedLookup[target];
          if (sourceRemoved) {
            if (!removedAdjacency[source]) removedAdjacency[source] = [];
            removedAdjacency[source].push(target);
          }
          if (!sourceRemoved && targetRemoved) {
            externalEntryEdges.push({ source: source, removedTarget: target, sourceHandle: edge.sourceHandle || '', branchLabel: edge.data && edge.data.branchLabel ? edge.data.branchLabel : '' });
          }
          if (!sourceRemoved && !targetRemoved) {
            var keptKey = source + '->' + target;
            existingLookup[keptKey] = true;
            nextEdges.push(edge);
          }
        });

        function collectExternalTargets(startRemovedId, visited) {
          var start = String(startRemovedId || '');
          if (!start || visited[start]) return [];
          visited[start] = true;
          var targets = [];
          (removedAdjacency[start] || []).forEach(function (nextId) {
            var next = String(nextId || '');
            if (!next) return;
            if (!removedLookup[next]) {
              targets.push(next);
              return;
            }
            collectExternalTargets(next, visited).forEach(function (target) {
              targets.push(target);
            });
          });
          return targets;
        }

        externalEntryEdges.forEach(function (entry) {
          collectExternalTargets(entry.removedTarget, {}).forEach(function (target) {
            if (!entry.source || !target || entry.source === target) return;
            var bridgeKey = entry.source + '->' + target;
            if (existingLookup[bridgeKey]) return;
            existingLookup[bridgeKey] = true;
            nextEdges.push(createRuntimeEdge(entry.source, target, entry.sourceHandle, entry.branchLabel));
          });
        });

        return nextEdges;
      }

      function createHistorySnapshot() {
        var persistableNodes = getCanvasContentNodes(syncManualPositions(nodes));
        var backendState = Adapter.reactFlowToBackend(persistableNodes, edges || [], context);
        backendState = backendState && typeof backendState === 'object' ? backendState : { nodes: [], edges: [] };
        return JSON.parse(JSON.stringify(backendState));
      }

      function pushHistorySnapshot(beforeSnapshot) {
        if (isRestoringRef.current || !beforeSnapshot) {
          return;
        }
        var history = historyRef.current;
        history.past.push(beforeSnapshot);
        if (history.past.length > HISTORY_LIMIT) {
          history.past.shift();
        }
        history.future = [];
        setHistoryVersion(function (version) { return version + 1; });
      }

      function canUndo() {
        return historyRef.current.past.length > 0;
      }

      function canRedo() {
        return historyRef.current.future.length > 0;
      }

      function restoreHistorySnapshot(snapshot) {
        if (!snapshot) {
          return;
        }
        var restoredReact = Adapter.backendToReactFlow({
          nodes: Array.isArray(snapshot.nodes) ? snapshot.nodes : [],
          edges: Array.isArray(snapshot.edges) ? snapshot.edges : [],
        }, context);
        var restoredEdges = restoredReact.edges.map(function (edge) {
          return Object.assign({}, edge, {
            type: 'codelaEdge',
            markerEnd: { type: MarkerType.ArrowClosed },
            data: Object.assign({}, edge.data, {
              onDelete: handleDeleteEdge,
              onInsertNode: handleInsertNodeOnEdge,
            }),
          });
        });
        var restoredContentNodes = getCanvasContentNodes(restoredReact.nodes);
        var restoredNodes = composeCanvasNodes(restoredContentNodes, restoredEdges);
        latestNodesRef.current = restoredNodes;
        latestEdgesRef.current = restoredEdges;
        setNodes(restoredNodes);
        setEdges(restoredEdges);
        setSelectedNodeId('');
        setSelectedEdgeId('');
        setPinnedInspectorNodeId('');
        setSelectedGroupKey('');
      }

      function undo() {
        var history = historyRef.current;
        if (!history.past.length) {
          return;
        }
        var current = createHistorySnapshot();
        var previous = history.past.pop();
        history.future.unshift(current);
        if (history.future.length > HISTORY_LIMIT) {
          history.future.pop();
        }
        isRestoringRef.current = true;
        try {
          restoreHistorySnapshot(previous);
        } finally {
          isRestoringRef.current = false;
        }
        setHistoryVersion(function (version) { return version + 1; });
        markDirty('Undo');
        setFeedback(getCanvasI18n('undoApplied', 'Undone'));
      }

      function redo() {
        var history = historyRef.current;
        if (!history.future.length) {
          return;
        }
        var current = createHistorySnapshot();
        var next = history.future.shift();
        history.past.push(current);
        if (history.past.length > HISTORY_LIMIT) {
          history.past.shift();
        }
        isRestoringRef.current = true;
        try {
          restoreHistorySnapshot(next);
        } finally {
          isRestoringRef.current = false;
        }
        setHistoryVersion(function (version) { return version + 1; });
        markDirty('Redo');
        setFeedback(getCanvasI18n('redoApplied', 'Redone'));
      }

      React.useEffect(function () {
        return function () {
          if (autosaveTimerRef.current) {
            clearTimeout(autosaveTimerRef.current);
            autosaveTimerRef.current = null;
          }
        };
      }, []);

      function focusNodeInViewport(node, zoomHint) {
        if (!reactFlow || !node) {
          return;
        }
        var liveNode = typeof reactFlow.getNode === 'function'
          ? reactFlow.getNode(node.id)
          : null;
        var targetNode = liveNode || node;
        var currentZoom = reactFlow.getZoom ? Number(reactFlow.getZoom() || 0.8) : 0.8;
        var maxZoom = 1.35;
        var requestedZoom = typeof zoomHint === 'number' ? Number(zoomHint) : (currentZoom + 0.2);
        var targetZoom = Math.min(maxZoom, Math.max(currentZoom + 0.18, requestedZoom));
        var width = Number((targetNode.measured && targetNode.measured.width) || (targetNode.width) || 112);
        var height = Number((targetNode.measured && targetNode.measured.height) || (targetNode.height) || 88);
        var absolute = getNodeAbsolutePosition(targetNode, (function () {
          var lookup = {};
          (nodes || []).forEach(function (item) {
            lookup[String(item.id || '')] = item;
          });
          if (targetNode && targetNode.id) {
            lookup[String(targetNode.id)] = targetNode;
          }
          return lookup;
        })());
        var centerX = Number(absolute.x || 0) + (width / 2);
        var centerY = Number(absolute.y || 0) + (height / 2);
        suppressFitViewUntilRef.current = Date.now() + 900;
        window.setTimeout(function () {
          if (typeof reactFlow.setCenter === 'function') {
            reactFlow.setCenter(centerX, centerY, { zoom: targetZoom, duration: 260 });
            return;
          }
          if (typeof reactFlow.zoomTo === 'function') {
            reactFlow.zoomTo(targetZoom, { duration: 260 });
          }
        }, 40);
      }

      function getViewportBoundsForNodes(nodesList) {
        var list = (nodesList || []).filter(Boolean);
        if (!list.length) {
          return null;
        }
        var lookup = {};
        (nodes || []).forEach(function (item) {
          lookup[String(item.id || '')] = item;
        });
        list.forEach(function (item) {
          if (item && item.id) {
            lookup[String(item.id)] = item;
          }
        });
        var minX = Infinity;
        var minY = Infinity;
        var maxX = -Infinity;
        var maxY = -Infinity;
        list.forEach(function (item) {
          var absolute = getNodeAbsolutePosition(item, lookup);
          var width = Number((item.measured && item.measured.width) || item.width || (item.style && item.style.width) || NODE_W);
          var height = Number((item.measured && item.measured.height) || item.height || (item.style && item.style.height) || NODE_H);
          minX = Math.min(minX, Number(absolute.x || 0));
          minY = Math.min(minY, Number(absolute.y || 0));
          maxX = Math.max(maxX, Number(absolute.x || 0) + width);
          maxY = Math.max(maxY, Number(absolute.y || 0) + height);
        });
        if (!isFinite(minX) || !isFinite(minY) || !isFinite(maxX) || !isFinite(maxY)) {
          return null;
        }
        return {
          minX: minX,
          minY: minY,
          maxX: maxX,
          maxY: maxY,
          width: Math.max(1, maxX - minX),
          height: Math.max(1, maxY - minY),
        };
      }

      function fitNodesInViewport(nodesList, options) {
        if (!reactFlow) {
          return false;
        }
        var list = (nodesList || []).filter(Boolean);
        if (!list.length) {
          return false;
        }
        var canvasEl = canvasRef.current || shellRef.current;
        var rect = canvasEl && typeof canvasEl.getBoundingClientRect === 'function'
          ? canvasEl.getBoundingClientRect()
          : null;
        var bounds = getViewportBoundsForNodes(list);
        if (!rect || !bounds || !rect.width || !rect.height) {
          return false;
        }
        var resolvedOptions = options && typeof options === 'object' ? options : {};
        var padding = typeof resolvedOptions.padding === 'number'
          ? Number(resolvedOptions.padding)
          : (list.length <= 3 ? 120 : 160);
        var minZoom = typeof resolvedOptions.minZoom === 'number' ? Number(resolvedOptions.minZoom) : 0.45;
        var maxZoom = typeof resolvedOptions.maxZoom === 'number' ? Number(resolvedOptions.maxZoom) : 1.1;
        var width = Math.max(220, bounds.width + (padding * 2));
        var height = Math.max(180, bounds.height + (padding * 2));
        var zoom = Math.max(minZoom, Math.min(maxZoom, Math.min(rect.width / width, rect.height / height)));
        var fittedWidth = width * zoom;
        var fittedHeight = height * zoom;
        var viewport = {
          zoom: zoom,
          x: ((rect.width - fittedWidth) / 2) - ((bounds.minX - padding) * zoom),
          y: ((rect.height - fittedHeight) / 2) - ((bounds.minY - padding) * zoom),
        };
        suppressFitViewUntilRef.current = Date.now() + 900;
        window.setTimeout(function () {
          if (typeof reactFlow.setViewport === 'function') {
            reactFlow.setViewport(viewport, { duration: 260 });
            return;
          }
          if (typeof reactFlow.setCenter === 'function') {
            reactFlow.setCenter(bounds.minX + (bounds.width / 2), bounds.minY + (bounds.height / 2), {
              zoom: zoom,
              duration: 260,
            });
          }
        }, 40);
        return true;
      }

      function toggleFullscreen() {
        var shell = shellRef.current;
        if (!shell || !document.fullscreenEnabled) {
          return;
        }
        if (document.fullscreenElement === shell) {
          document.exitFullscreen();
          return;
        }
        if (typeof shell.requestFullscreen === 'function') {
          shell.requestFullscreen();
        }
      }

      function updateNodeData(nodeId, patch) {
        pushHistorySnapshot(createHistorySnapshot());
        setNodes(function (currentNodes) {
          var updatedNodes = currentNodes.map(function (node) {
            if (node.id !== nodeId) {
              return node;
            }
            const backendNode = Object.assign({}, node.data.backendNode, patch);
            const refreshedNode = Adapter.refreshNodePresentation(
              Object.assign({}, node, {
                data: Object.assign({}, node.data, { backendNode: backendNode }),
              }),
              context
            );
            return Object.assign({}, refreshedNode, { selected: true });
          });
          return composeCanvasNodes(updatedNodes, edges);
        });
        markDirty('Canvas changed');
      }

// Placement helpers
// Find existing nodes with the same group_key and return min/max X and Y when present
      function findGroupPlacementReference(groupKey, contentNodesList) {
        var key = String(groupKey || '');
        if (!key) return null;
        var lookup = {};
        (contentNodesList || []).forEach(function (n) {
          lookup[String(n && n.id ? n.id : '')] = n;
        });
        var minX = Infinity, maxX = -Infinity, minY = Infinity, maxY = -Infinity, count = 0;
        (contentNodesList || []).forEach(function (n) {
          var back = getBackendNodeFromCanvasNode(n);
          if (!back || String(back.group_key || '') !== key) return;
          var a = getNodeAbsolutePosition(n, lookup);
          var x = Number(a.x || 0), y = Number(a.y || 0);
          if (x < minX) minX = x;
          if (x > maxX) maxX = x;
          if (y < minY) minY = y;
          if (y > maxY) maxY = y;
          count += 1;
        });
        if (!count) return null;
        return { minX: minX, maxX: maxX, minY: minY, maxY: maxY, count: count };
      }

// Find the rightmost X among all content nodes (for opening a new column)
      function findGlobalMaxAbsoluteX(contentNodesList) {
        var lookup = {};
        (contentNodesList || []).forEach(function (n) {
          lookup[String(n && n.id ? n.id : '')] = n;
        });
        var maxX = -Infinity;
        (contentNodesList || []).forEach(function (n) {
          if (!n || !n.data || !n.data.backendNode) return;
          var a = getNodeAbsolutePosition(n, lookup);
          if (Number(a.x || 0) > maxX) maxX = Number(a.x || 0);
        });
        return maxX === -Infinity ? 0 : maxX;
      }

// Compute placement for a new node using the group_key context.
// Since groups are vertical columns, a node added to the same group uses
      // mevcut en sol X'te (alignment) ve en alttaki node'un ALTINA konur.
// If this is a new group, open a new column on the far right.
      function computePlacementForNewNode(groupKey, contentNodesList) {
        var groupRef = findGroupPlacementReference(groupKey, contentNodesList);
        if (groupRef) {
          return {
            x: Math.round(groupRef.minX),
            y: Math.round(groupRef.maxY + NODE_H + 32)
          };
        }
        var anyMaxX = findGlobalMaxAbsoluteX(contentNodesList);
        return {
          x: Math.round(anyMaxX ? anyMaxX + GROUP_COLUMN_GAP_X : GROUP_START_X),
          y: GROUP_GAP_Y
        };
      }

// Find all downstream node ids reachable from sourceId
      function findDownstreamNodeIds(sourceId, edgesList) {
        var result = {};
        var visited = {};
        var queue = [String(sourceId || '')];
        visited[String(sourceId || '')] = true;
        while (queue.length) {
          var current = queue.shift();
          (edgesList || []).forEach(function (edge) {
            if (!edge || String(edge.source || '') !== current) return;
            var nextId = String(edge.target || '');
            if (!nextId || visited[nextId]) return;
            visited[nextId] = true;
            result[nextId] = true;
            queue.push(nextId);
          });
        }
        return result;
      }

// Shift the nodes in the given id set by absolute (shiftX, shiftY).
// Clear parent/positionAbsolute so compose can rebuild bounds from scratch.
      function shiftNodesBy(nodesList, idSet, shiftX, shiftY) {
        var dx = Number(shiftX || 0);
        var dy = Number(shiftY || 0);
        if (!dx && !dy) return nodesList;
        var lookup = {};
        (nodesList || []).forEach(function (n) {
          lookup[String(n && n.id ? n.id : '')] = n;
        });
        return (nodesList || []).map(function (node) {
          if (!node || !idSet[String(node.id || '')]) return node;
          if (!node.data || !node.data.backendNode) return node;
          var absolute = getNodeAbsolutePosition(node, lookup);
          var newX = Math.round(Number(absolute.x || 0) + dx);
          var newY = Math.round(Number(absolute.y || 0) + dy);
          var next = Object.assign({}, node, {
            position: { x: newX, y: newY },
            data: Object.assign({}, node.data, {
              backendNode: Object.assign({}, node.data.backendNode, {
                x: newX,
                y: newY,
                manual_position: 1
              })
            })
          });
// Clear parent metadata so compose recalculates group bounds
          delete next.positionAbsolute;
          delete next.parentId;
          delete next.extent;
          delete next.expandParent;
          return next;
        });
      }

      function addNode(type, options) {
        var resolvedOptions = options && typeof options === 'object' ? options : {};
        var restriction = getAddNodeRestriction({ type: type }, nodes);
        if (restriction.locked) {
          setSaveState('error');
          setFeedback(restriction.message);
          return;
        }
        pushHistorySnapshot(createHistorySnapshot());

// Resolve the intended group_key
        var intendedEventKey = '';
        var intendedGroupKey = String(resolvedOptions.groupKey || '');
        if (type === 'trigger') {
          intendedEventKey = String(resolvedOptions.eventKey || '');
          if (!intendedGroupKey && intendedEventKey) {
            intendedGroupKey = getEventGroupKeyFromContext(intendedEventKey, context) || '';
          }
        }
        if (!intendedGroupKey) {
          var firstEventGroup = Array.isArray(context.events) && context.events.length ? context.events[0] : null;
          intendedGroupKey = firstEventGroup && firstEventGroup.key ? String(firstEventGroup.key) : '';
        }

// Compute a smart placement from group context instead of viewport center
        var currentContentNodes = getCanvasContentNodes(nodes);
        var position = computePlacementForNewNode(intendedGroupKey, currentContentNodes);

        const backendNode = Adapter.createDefaultNode(type, context, position);
        if (type === 'trigger') {
          if (intendedEventKey) backendNode.event = intendedEventKey;
          if (intendedGroupKey) backendNode.group_key = intendedGroupKey;
        } else if (intendedGroupKey) {
          backendNode.group_key = intendedGroupKey;
        }
        const reactNode = Adapter.backendToReactFlow({ nodes: [backendNode], edges: [] }, context).nodes[0];
        setNodes(function (currentNodes) {
          var syncedNodes = syncManualPositions(currentNodes);
          return composeCanvasNodes(syncedNodes.concat(reactNode), edges);
        });
        var nextNodesAfterAdd = composeCanvasNodes(syncManualPositions(nodes).concat(reactNode), edges);
        recordDebugSnapshot('after_add_node', nextNodesAfterAdd, edges, {
          source: 'auto',
          reason: 'add_node',
          nodeId: reactNode.id,
          nodeType: type,
          trackedNodeIds: [reactNode.id],
          layerSets: {
            previousRuntimeNodes: (nodes || []).map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
            draftContentNodes: syncManualPositions(nodes).concat(reactNode).map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
            composedRuntimeNodes: nextNodesAfterAdd.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
            persistableContentNodes: getCanvasContentNodes(nextNodesAfterAdd).map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
          },
        });
        trackDebugNodeIds([reactNode.id]);
        setSelectedNodeId(reactNode.id);
        setPinnedInspectorNodeId(reactNode.id);
        focusNodeInViewport(reactNode, 1.08);
        markDirty('Node added');
      }

      function addNodeRelative(type, sourceNode) {
        if (!sourceNode) {
          addNode(type);
          return;
        }
        var restriction = getAddNodeRestriction({ type: type }, nodes);
        if (restriction.locked) {
          setSaveState('error');
          setFeedback(restriction.message);
          return;
        }
        pushHistorySnapshot(createHistorySnapshot());
        var sourceBackend = sourceNode.data && sourceNode.data.backendNode ? sourceNode.data.backendNode : {};
        var lookup = {};
        nodes.forEach(function (n) { lookup[String(n && n.id ? n.id : '')] = n; });
        var absoluteSourcePosition = getNodeAbsolutePosition(sourceNode, lookup);
        var nextPosition = {
          x: Number(absoluteSourcePosition.x || 0) + NODE_W + 40,
          y: Number(absoluteSourcePosition.y || 0)
        };
        if (String(sourceBackend.type || '') === 'trigger') nextPosition.x += 28;
        if (String(sourceBackend.type || '') === 'filter' && type.indexOf('action_') === 0) nextPosition.x += 24;

        // sourceNode'un outgoing edge'lerini tespit et.
// For trigger/action sources, current behavior may insert into the downstream chain.
// For filter sources, the correct behavior is to add a new branch child.
        var outgoingEdges = (edges || []).filter(function (edge) {
          return edge && String(edge.source || '') === String(sourceNode.id || '');
        });
        var isTriggerSource = String(sourceBackend.type || '') === 'trigger';
        var isFilterSource = String(sourceBackend.type || '') === 'filter';
        var isConditionSource = String(sourceBackend.type || '') === 'condition';
        var isWaitSource = String(sourceBackend.type || '') === 'action_wait';
        var isSettingsTriggerSource = isTriggerSource && isSystemManagedNode(sourceNode);
        var addsBranchBeforeSettingsActions = isSettingsTriggerSource && (type === 'filter' || type === 'action_wait');
// Inserting above a trigger should not inherit existing downstream connections.
// Otherwise the trigger behaves like it has a single output and old linked nodes get disconnected.
// Keep non-filter/non-wait insert behavior only for real in-chain insertions.
        var hasDownstream = !isTriggerSource && !isFilterSource && !isConditionSource && !isWaitSource && !addsBranchBeforeSettingsActions && outgoingEdges.length > 0;
        if ((isFilterSource || isConditionSource || isWaitSource) && outgoingEdges.length > 0) {
          nextPosition.y += outgoingEdges.length * (NODE_H + 24);
        }

        var backendNode = Adapter.createDefaultNode(type, context, nextPosition);
// Always inherit the source node group_key to keep the new node in the same column
        if (sourceBackend.group_key) {
          backendNode.group_key = String(sourceBackend.group_key);
        }
        var reactNode = Adapter.backendToReactFlow({ nodes: [backendNode], edges: [] }, context).nodes[0];
        var sourceHandleForNewEdge = '';
        if (isConditionSource) {
          var hasTrueBranch = outgoingEdges.some(function (edge) { return String(edge.sourceHandle || '') === 'output-true'; });
          var hasFalseBranch = outgoingEdges.some(function (edge) { return String(edge.sourceHandle || '') === 'output-false'; });
          sourceHandleForNewEdge = !hasTrueBranch ? 'output-true' : (!hasFalseBranch ? 'output-false' : 'output-true');
        }

        var newSourceToNewEdge = {
          id: Adapter.createEdgeId(sourceNode.id, reactNode.id, sourceHandleForNewEdge),
          type: 'codelaEdge',
          source: String(sourceNode.id),
          target: String(reactNode.id),
          sourceHandle: sourceHandleForNewEdge || undefined,
          markerEnd: { type: MarkerType.ArrowClosed },
          data: {
            onDelete: handleDeleteEdge,
            onInsertNode: handleInsertNodeOnEdge,
            sourceHandle: sourceHandleForNewEdge,
            branchLabel: sourceHandleForNewEdge === 'output-true' ? getCanvasI18n('trueBranchLabel', 'True') : (sourceHandleForNewEdge === 'output-false' ? getCanvasI18n('falseBranchLabel', 'False') : ''),
          },
          deletable: true,
          selectable: true
        };

        if (hasDownstream) {
          // ARAYA EKLE: source'un outgoing edge'lerini yeni node'a redirect et,
// shift the downstream chain to the right by NODE_W+150
          var downstreamIds = findDownstreamNodeIds(sourceNode.id, edges);
          var shiftX = NODE_W + 150;
          var redirectedEdges = (edges || []).map(function (edge) {
            if (!edge || String(edge.source || '') !== String(sourceNode.id || '')) return edge;
            return Object.assign({}, edge, {
              id: Adapter.createEdgeId(reactNode.id, edge.target),
              source: String(reactNode.id)
            });
          });
          var nextEdges = redirectedEdges.concat(newSourceToNewEdge);
          setNodes(function (currentNodes) {
            var syncedNodes = syncManualPositions(currentNodes);
            var shiftedNodes = shiftNodesBy(syncedNodes, downstreamIds, shiftX, 0);
            return composeCanvasNodes(shiftedNodes.concat(reactNode), nextEdges);
          });
          setEdges(nextEdges);
        } else {
          setNodes(function (currentNodes) {
            var syncedNodes = syncManualPositions(currentNodes);
            return composeCanvasNodes(syncedNodes.concat(reactNode), edges.concat(newSourceToNewEdge));
          });
          setEdges(function (currentEdges) { return currentEdges.concat(newSourceToNewEdge); });
        }

        var nextNodesAfterRelativeAdd = hasDownstream
          ? composeCanvasNodes(shiftNodesBy(syncManualPositions(nodes), downstreamIds, shiftX, 0).concat(reactNode), nextEdges)
          : composeCanvasNodes(syncManualPositions(nodes).concat(reactNode), edges.concat(newSourceToNewEdge));
        var nextEdgesAfterRelativeAdd = hasDownstream ? nextEdges : edges.concat(newSourceToNewEdge);
        cancelPendingAutosave();
        syncLatestRuntimeRefs(nextNodesAfterRelativeAdd, nextEdgesAfterRelativeAdd);
        recordDebugSnapshot('after_add_relative_node', nextNodesAfterRelativeAdd, nextEdgesAfterRelativeAdd, {
          source: 'auto',
          reason: 'add_relative_node',
          nodeId: reactNode.id,
          trackedNodeIds: [sourceNode.id, reactNode.id],
          nodeType: type,
          sourceNodeId: sourceNode.id,
          layerSets: {
            previousRuntimeNodes: (nodes || []).map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
            composedRuntimeNodes: nextNodesAfterRelativeAdd.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
            persistableContentNodes: getCanvasContentNodes(nextNodesAfterRelativeAdd).map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
            nextEdgeIds: nextEdgesAfterRelativeAdd.map(function (edge) { return String(edge && edge.id ? edge.id : ''); }).filter(Boolean),
          },
        });
        trackDebugNodeIds([sourceNode.id, reactNode.id]);
        setSelectedNodeId(reactNode.id);
        setPinnedInspectorNodeId(reactNode.id);
        focusNodeInViewport(reactNode, 1.1);
        markDirty('Node added');
      }

      function insertNodeOnEdge(edgeId, type, options) {
        var resolvedOptions = options && typeof options === 'object' ? options : {};
        var restriction = getAddNodeRestriction({ type: type }, nodes);
        if (restriction.locked) {
          setSaveState('error');
          setFeedback(restriction.message);
          return;
        }
        var targetEdge = (edges || []).find(function (edge) {
          return String(edge && edge.id ? edge.id : '') === String(edgeId || '');
        }) || null;
        if (!targetEdge) {
          addNode(type, resolvedOptions);
          return;
        }
        var sourceNode = nodes.find(function (node) { return String(node.id || '') === String(targetEdge.source || ''); }) || null;
        var targetNode = nodes.find(function (node) { return String(node.id || '') === String(targetEdge.target || ''); }) || null;
        if (!sourceNode || !targetNode) {
          addNode(type, resolvedOptions);
          return;
        }
        pushHistorySnapshot(createHistorySnapshot());

        var sourceBackend = getBackendNodeFromCanvasNode(sourceNode) || {};
        var lookup = {};
        nodes.forEach(function (node) {
          lookup[String(node && node.id ? node.id : '')] = node;
        });
        var sourceAbsolute = getNodeAbsolutePosition(sourceNode, lookup);
        var targetAbsolute = getNodeAbsolutePosition(targetNode, lookup);
        var midPosition = {
          x: Math.round((Number(sourceAbsolute.x || 0) + Number(targetAbsolute.x || 0)) / 2),
          y: Math.round((Number(sourceAbsolute.y || 0) + Number(targetAbsolute.y || 0)) / 2),
        };

        var backendNode = Adapter.createDefaultNode(type, context, midPosition);
        if (sourceBackend.group_key) {
          backendNode.group_key = String(sourceBackend.group_key);
        }
        var reactNode = Adapter.backendToReactFlow({ nodes: [backendNode], edges: [] }, context).nodes[0];
        var downstreamIds = findDownstreamNodeIds(targetNode.id, edges);
        downstreamIds[String(targetNode.id || '')] = true;

        var edgeSourceToNew = {
          id: Adapter.createEdgeId(sourceNode.id, reactNode.id, targetEdge.sourceHandle || ''),
          type: 'codelaEdge',
          source: String(sourceNode.id),
          target: String(reactNode.id),
          markerEnd: { type: MarkerType.ArrowClosed },
          data: {
            onDelete: handleDeleteEdge,
            onInsertNode: handleInsertNodeOnEdge,
            sourceHandle: targetEdge.sourceHandle || '',
            branchLabel: targetEdge.data && targetEdge.data.branchLabel ? targetEdge.data.branchLabel : '',
          },
          deletable: true,
          selectable: true,
          sourceHandle: targetEdge.sourceHandle || undefined,
        };
        var edgeNewToTarget = {
          id: Adapter.createEdgeId(reactNode.id, targetNode.id),
          type: 'codelaEdge',
          source: String(reactNode.id),
          target: String(targetNode.id),
          markerEnd: { type: MarkerType.ArrowClosed },
          data: { onDelete: handleDeleteEdge, onInsertNode: handleInsertNodeOnEdge },
          deletable: true,
          selectable: true,
          targetHandle: targetEdge.targetHandle || undefined,
        };

        var nextEdges = (edges || []).filter(function (edge) {
          return String(edge && edge.id ? edge.id : '') !== String(edgeId || '');
        }).concat([edgeSourceToNew, edgeNewToTarget]);

        setNodes(function (currentNodes) {
          var syncedNodes = syncManualPositions(currentNodes);
          var shiftedNodes = shiftNodesBy(syncedNodes, downstreamIds, 0, NODE_H + 32);
          return composeCanvasNodes(shiftedNodes.concat(reactNode), nextEdges);
        });
        var nextNodesAfterInsert = composeCanvasNodes(shiftNodesBy(syncManualPositions(nodes), downstreamIds, 0, NODE_H + 32).concat(reactNode), nextEdges);
        recordDebugSnapshot('after_insert_on_edge', nextNodesAfterInsert, nextEdges, {
          source: 'auto',
          reason: 'insert_on_edge',
          nodeId: reactNode.id,
          nodeType: type,
          edgeId: edgeId,
        });
        setEdges(nextEdges);
        setSelectedNodeId(reactNode.id);
        setPinnedInspectorNodeId(reactNode.id);
        setSelectedEdgeId('');
        focusNodeInViewport(reactNode, 1.1);
        markDirty('Node inserted on edge');
      }

      function getExternalWebhookCount(currentNodes) {
        return (currentNodes || []).reduce(function (count, node) {
          var backendNode = getBackendNodeFromCanvasNode(node);
          return count + (backendNode && String(backendNode.type || '') === 'action_external' ? 1 : 0);
        }, 0);
      }

      function getExternalWebhookAllowance(currentNodes) {
        var maxExternalNodes = Math.max(1, Number(settings.maxFreeExternalNodes || 1));
        var usedExternalNodes = getExternalWebhookCount(currentNodes);
        return {
          used: usedExternalNodes,
          limit: maxExternalNodes,
          remaining: Math.max(0, maxExternalNodes - usedExternalNodes)
        };
      }
      function countGenericSubOptions(type) {
        var allDefs = context && context.customActionsByType ? context.customActionsByType : {};
        var total = 0, free = 0;
        if (type === 'action_state_generic') {
          Object.keys(allDefs).forEach(function (t) {
            var def = allDefs[t]; if (!isStateActionDefinition(def) || !isPrimaryModuleStateActionType(t)) return;
            total++; if (!def.requires_pro) free++;
          });
        } else if (type === 'action_order_cart_status_generic') {
          Object.keys(allDefs).forEach(function (t) {
            var def = allDefs[t];
            if (!isTargetStatusActionDefinition(def) || isTicketStatusActionType(t, context)) return;
            total++; if (!def.requires_pro) free++;
          });
        } else if (type === 'action_ticket_status_generic') {
          Object.keys(allDefs).forEach(function (t) {
            var def = allDefs[t];
            if (!isTargetStatusActionDefinition(def) || !isTicketStatusActionType(t, context)) return;
            total++; if (!def.requires_pro) free++;
          });
        }
        return { total: total, free: free, pro: total - free };
      }

      function getAddNodeRestriction(def, currentNodes) {
        var type = String(def && def.type ? def.type : '');
        var restriction = {
          locked: false,
          message: '',
          badge: '',
          helper: '',
          tone: ''
        };
        // External webhook nodes are fully free -- no quota or badge.
        if (def && def.requiresPro && !settings.isPro) {
          restriction.locked = true;
          restriction.message = getCanvasI18n('proFeatureLocked', 'This node is available in Codela Pro.');
          restriction.badge = getCanvasI18n('proPlanBadge', 'PRO');
          restriction.helper = getCanvasI18n('lockedInFreePlan', 'Locked in free plan');
          restriction.tone = 'pro';
          return restriction;
        }
        if (!settings.isPro) {
          if (type === 'action_state_generic' && !getStateActionOptions(context).length) {
            restriction.locked = true;
            restriction.message = getCanvasI18n('noFreeVariantsAvailable', 'This node does not have a free-plan variant.');
          }
          if (type === 'action_order_cart_status_generic' && !getTargetStatusActionOptions(context, 'order_cart').length) {
            restriction.locked = true;
            restriction.message = getCanvasI18n('noFreeVariantsAvailable', 'This node does not have a free-plan variant.');
          }
          if (type === 'action_ticket_status_generic' && !getTargetStatusActionOptions(context, 'ticket').length) {
            restriction.locked = true;
            restriction.message = getCanvasI18n('noFreeVariantsAvailable', 'This node does not have a free-plan variant.');
          }
          if (restriction.locked) {
            restriction.badge = getCanvasI18n('proPlanBadge', 'PRO');
            restriction.helper = getCanvasI18n('lockedInFreePlan', 'Locked in free plan');
            restriction.tone = 'pro';
            return restriction;
          }
          var genericTypes = ['action_state_generic', 'action_order_cart_status_generic',
            'action_ticket_status_generic'];
          if (genericTypes.indexOf(type) !== -1) {
            var counts = countGenericSubOptions(type);
            if (counts.total > 0 && counts.free > 0 && counts.pro > 0) {
              restriction.helper = String(counts.free) + ' ' + getCanvasI18n('partialFreeLabel', 'free') + ' - ' + String(counts.pro) + ' Pro';
              restriction.tone = 'partial';
            }
          }
        }
        return restriction;
      }

      function getNodeBucket(node) {
        const type = node && node.data && node.data.backendNode ? node.data.backendNode.type : '';
        if (type === 'trigger') {
          return 'trigger';
        }
        if (type === 'filter' || type === 'condition') {
          return 'filter';
        }
        return 'action';
      }

      function buildAdjacency(edgesList) {
        const outgoing = {};
        const incoming = {};
        (edgesList || []).forEach(function (edge) {
          if (!edge || !edge.source || !edge.target) {
            return;
          }
          (outgoing[edge.source] = outgoing[edge.source] || []).push(edge.target);
          (incoming[edge.target] = incoming[edge.target] || []).push(edge.source);
        });
        return { outgoing: outgoing, incoming: incoming };
      }

      function buildPrimaryTriggerMap(nodesList, edgesList) {
        const adjacency = buildAdjacency(edgesList);
        const nodeById = {};
        (nodesList || []).forEach(function (node) {
          nodeById[node.id] = node;
        });
        const memo = {};

        function resolve(nodeId, trail) {
          if (!nodeId || !nodeById[nodeId]) {
            return '';
          }
          if (typeof memo[nodeId] !== 'undefined') {
            return memo[nodeId];
          }
          trail = trail || {};
          if (trail[nodeId]) {
            memo[nodeId] = '';
            return '';
          }
          trail[nodeId] = true;
          const node = nodeById[nodeId];
          if (getNodeBucket(node) === 'trigger') {
            memo[nodeId] = nodeId;
            return nodeId;
          }
          const parents = adjacency.incoming[nodeId] || [];
          for (var i = 0; i < parents.length; i += 1) {
            var triggerId = resolve(parents[i], Object.assign({}, trail));
            if (triggerId) {
              memo[nodeId] = triggerId;
              return triggerId;
            }
          }
          memo[nodeId] = '';
          return '';
        }

        Object.keys(nodeById).forEach(function (nodeId) {
          resolve(nodeId, {});
        });

        return memo;
      }

      function buildFlowGroups(nodesList, edgesList) {
        const nodeById = {};
        const groups = [];
        const byId = {};
        const primaryTriggerMap = buildPrimaryTriggerMap(nodesList, edgesList);

        (nodesList || []).forEach(function (node) {
          nodeById[node.id] = node;
        });

        (nodesList || []).forEach(function (node) {
          if (getNodeBucket(node) !== 'trigger') {
            return;
          }
          const group = {
            id: node.id,
            trigger: node,
            filters: [],
            actions: [],
            nodeIds: [node.id],
          };
          groups.push(group);
          byId[node.id] = group;
        });

        (nodesList || []).forEach(function (node) {
          const bucket = getNodeBucket(node);
          if (bucket === 'trigger') {
            return;
          }
          const triggerId = primaryTriggerMap[node.id] || '';
          if (triggerId && byId[triggerId]) {
            byId[triggerId][bucket === 'filter' ? 'filters' : 'actions'].push(node);
            byId[triggerId].nodeIds.push(node.id);
            return;
          }
          const orphanId = '__orphan__' + node.id;
          const orphanGroup = {
            id: orphanId,
            trigger: bucket === 'trigger' ? node : null,
            filters: bucket === 'filter' ? [node] : [],
            actions: bucket === 'action' ? [node] : [],
            nodeIds: [node.id],
          };
          groups.push(orphanGroup);
          byId[orphanId] = orphanGroup;
        });

        debugLog('flow_groups_built', {
          nodeCount: (nodesList || []).length,
          edgeCount: Array.isArray(edgesList) ? edgesList.length : 0,
          groups: groups.map(function (group) {
            return {
              id: group.id,
              triggerId: group.trigger ? group.trigger.id : '',
              filterIds: group.filters.map(function (node) { return node.id; }),
              actionIds: group.actions.map(function (node) { return node.id; }),
              nodeIds: group.nodeIds.slice(),
            };
          }),
          primaryTriggerMap: primaryTriggerMap,
        });
        return {
          groups: groups,
          byId: byId,
          primaryTriggerMap: primaryTriggerMap,
        };
      }

      function applyPosition(node, x, y) {
        const backendNode = Object.assign({}, node.data.backendNode, {
          x: x,
          y: y,
          manual_position: 1,
        });
        return Adapter.refreshNodePresentation(
          Object.assign({}, node, {
            position: { x: x, y: y },
            data: Object.assign({}, node.data, { backendNode: backendNode }),
          }),
          context
        );
      }

      function getCategoryGroupNodeId(categoryKey) {
        return CATEGORY_GROUP_ID_PREFIX + String(categoryKey || 'general');
      }

      function getNodeAbsolutePosition(node, nodeLookup) {
        var position = node && node.position ? node.position : { x: 0, y: 0 };
        var x = Number(position.x || 0);
        var y = Number(position.y || 0);
        if (node && node.positionAbsolute) {
          return {
            x: Number(node.positionAbsolute.x || x),
            y: Number(node.positionAbsolute.y || y),
          };
        }
        if (node && node.parentId && nodeLookup && nodeLookup[String(node.parentId || '')]) {
          var parentAbsolute = getNodeAbsolutePosition(nodeLookup[String(node.parentId || '')], nodeLookup);
          return {
            x: parentAbsolute.x + x,
            y: parentAbsolute.y + y,
          };
        }
        if (node && node.data && node.data.backendNode) {
          return {
            x: Number(node.data.backendNode.x || x),
            y: Number(node.data.backendNode.y || y),
          };
        }
        return { x: x, y: y };
      }

      function buildAbsolutePositionCache(nodesList) {
        var nodeLookup = {};
        var cache = {};
        (nodesList || []).forEach(function (n) {
          nodeLookup[String(n && n.id ? n.id : '')] = n;
        });
        function resolve(nodeId) {
          if (cache[nodeId]) return cache[nodeId];
          var node = nodeLookup[nodeId];
          if (!node) return { x: 0, y: 0 };
          var pos = node.position || { x: 0, y: 0 };
          if (node.positionAbsolute) {
            cache[nodeId] = { x: Number(node.positionAbsolute.x || 0), y: Number(node.positionAbsolute.y || 0) };
            return cache[nodeId];
          }
          if (node.parentId && nodeLookup[node.parentId]) {
            var parent = resolve(String(node.parentId));
            cache[nodeId] = { x: parent.x + Number(pos.x || 0), y: parent.y + Number(pos.y || 0) };
            return cache[nodeId];
          }
          if (node.data && node.data.backendNode) {
            cache[nodeId] = { x: Number(node.data.backendNode.x || pos.x || 0), y: Number(node.data.backendNode.y || pos.y || 0) };
            return cache[nodeId];
          }
          cache[nodeId] = { x: Number(pos.x || 0), y: Number(pos.y || 0) };
          return cache[nodeId];
        }
        (nodesList || []).forEach(function (n) {
          if (n && n.id) resolve(String(n.id));
        });
        return cache;
      }

      function getCategoryKey(groupMeta) {
        var group = groupMeta && groupMeta.group ? groupMeta.group : null;
        var representativeNode = group && group.trigger
          ? group.trigger
          : (group && Array.isArray(group.filters) && group.filters.length
            ? group.filters[0]
            : (group && Array.isArray(group.actions) && group.actions.length ? group.actions[0] : null));
        var representativeBackend = getBackendNodeFromCanvasNode(representativeNode);
        if (representativeBackend && representativeBackend.group_key) {
          return String(representativeBackend.group_key);
        }
        return 'general';
      }

      function getNodeCategoryKey(node, currentNodesList, currentFlowGroups) {
        if (!node) return '';
        if (isCategoryGroupNode(node)) {
          return String(node.data && node.data.categoryKey ? node.data.categoryKey : node.data && node.data.label ? node.data.label : '');
        }
        var backendNode = getBackendNodeFromCanvasNode(node);
        if (backendNode && backendNode.group_key) {
          return String(backendNode.group_key);
        }
        var triggerMap = currentFlowGroups && currentFlowGroups.primaryTriggerMap ? currentFlowGroups.primaryTriggerMap : {};
        var triggerId = triggerMap[String(node.id || '')] || '';
        if (!triggerId) return '';
        var triggerNode = (currentNodesList || []).find(function (item) { return String(item.id || '') === String(triggerId); }) || null;
        var triggerBackend = getBackendNodeFromCanvasNode(triggerNode);
        return triggerBackend && triggerBackend.group_key ? String(triggerBackend.group_key) : '';
      }

      function createCategoryGroupNode(categoryKey, categoryIndex, box, metrics) {
        var autoWidth = Math.max(NODE_W + CAT_INNER_LEFT + CAT_INNER_RIGHT, Number(box.width || NODE_W));
        var autoHeight = Math.max(CAT_HEADER_H, Number(box.height || CAT_HEADER_H));
        return {
          id: getCategoryGroupNodeId(categoryKey),
          type: 'group',
          position: { x: Number(box.x || 0), y: Number(box.y || 0) },
          data: {
            label: categoryKey,
            categoryKey: categoryKey,
            description: getCategoryDescription(categoryKey),
            categoryIndex: categoryIndex,
            groupCount: Number(metrics && metrics.groupCount ? metrics.groupCount : 0),
            nodeCount: Number(metrics && metrics.nodeCount ? metrics.nodeCount : 0),
            isDecoration: true,
            isLastColumn: !!(metrics && metrics.isLastColumn),
          },
          style: {
            width: autoWidth,
            height: autoHeight,
          },
          zIndex: 0,
          draggable: false,
          selectable: true,
          connectable: false,
          focusable: true,
        };
      }

      function attachNodeToCategoryGroup(node, groupNode, absoluteX, absoluteY, hidden) {
        var refreshed = applyPosition(node, absoluteX, absoluteY);
        var relativeX = Math.round(absoluteX - Number(groupNode && groupNode.position && groupNode.position.x ? groupNode.position.x : 0));
        var relativeY = Math.round(absoluteY - Number(groupNode && groupNode.position && groupNode.position.y ? groupNode.position.y : 0));
        return Object.assign({}, refreshed, {
          hidden: !!hidden,
          parentId: String(groupNode && groupNode.id ? groupNode.id : ''),
          extent: 'parent',
          expandParent: false,
          zIndex: 1,
          position: {
            x: relativeX,
            y: relativeY,
          },
        });
      }

      function syncManualPositions(nodesList) {
        var nodeLookup = {};
        (nodesList || []).forEach(function (node) {
          nodeLookup[String(node && node.id ? node.id : '')] = node;
        });
        return (nodesList || []).map(function (node) {
          if (!node || !node.data || !node.data.backendNode) {
            return node;
          }
          var absolute = getNodeAbsolutePosition(node, nodeLookup);
          var currentX = Math.round(Number(node.data.backendNode.x || 0));
          var currentY = Math.round(Number(node.data.backendNode.y || 0));
          var nextX = Math.round(absolute.x);
          var nextY = Math.round(absolute.y);
          // Skip mutation if nothing changed -- preserves object reference for React.memo
          if (currentX === nextX && currentY === nextY && node.data.backendNode.manual_position === 1) {
            return node;
          }
          return Object.assign({}, node, {
            data: Object.assign({}, node.data, {
              backendNode: Object.assign({}, node.data.backendNode, {
                x: nextX,
                y: nextY,
                manual_position: 1,
              }),
            }),
          });
        });
      }

      function normalizeCategoryGroupBoxes(boxes) {
        var list = Array.isArray(boxes) ? boxes.slice() : [];
        return list.map(function (item) {
          return Object.assign({}, item, {
            height: Math.max(CAT_HEADER_H, Number(item && item.height ? item.height : 0)),
          });
        });
      }

      function packCategoryBoxesHorizontally(categoryBoxes) {
        var list = Array.isArray(categoryBoxes) ? categoryBoxes.slice() : [];
        var cursorX = GROUP_START_X;
        var rowGap = 36;
        var rowY = list.reduce(function (minY, item) {
          var box = item && item.box ? item.box : {};
          return Math.min(minY, Number(box.y || 0));
        }, Infinity);
        if (rowY === Infinity) {
          rowY = 0;
        }
        return list.map(function (item, index) {
          var box = Object.assign({}, item.box || {});
          var packedWidth = Math.max(
            NODE_W + CAT_INNER_LEFT + CAT_INNER_RIGHT,
            Number(box.width || 0)
          );
          var nextItem = Object.assign({}, item, {
            box: box,
            idx: index,
            metrics: Object.assign({}, item.metrics || {}, {
              isLastColumn: index === list.length - 1,
            }),
          });
          var desiredX = Math.max(cursorX, Number(box.x || 0));
          var shiftX = desiredX - Number(box.x || 0);
          var shiftY = Number(rowY || 0) - Number(box.y || 0);
          box.x = desiredX;
          box.y = Number(rowY || 0);
          if ((shiftX !== 0 || shiftY !== 0) && Array.isArray(nextItem.childLayout) && nextItem.childLayoutMode !== 'relative') {
            nextItem.childLayout = nextItem.childLayout.map(function (child) {
              if (!child) return child;
              return Object.assign({}, child, {
                x: Number(child.x || 0) + shiftX,
                y: Number(child.y || 0) + shiftY,
              });
            });
          }
          cursorX = desiredX + packedWidth + rowGap;
          return nextItem;
        });
      }

      function materializeCategoryGroups(categoryBoxes, attachChildren) {
        var groupedNodes = [];
        var packedCategoryBoxes = packCategoryBoxesHorizontally(categoryBoxes);
        normalizeCategoryGroupBoxes(packedCategoryBoxes.map(function (item) { return item.box; })).forEach(function (normalizedBox, index) {
          var item = packedCategoryBoxes[index];
          var groupNode = createCategoryGroupNode(
            item.catKey,
            item.idx,
            normalizedBox,
            item.metrics
          );
          groupedNodes.push(groupNode);
          attachChildren(groupedNodes, item, groupNode);
        });
        return groupedNodes;
      }

      function createCategoryCountMetrics() {
        return { groupCount: 0, nodeCount: 0 };
      }

      function getLaneStackHeight(count) {
        var total = Math.max(0, Number(count || 0));
        return total > 0 ? ((total - 1) * ROW_GAP_Y) + NODE_H : 0;
      }

      function getActionLaneStackHeight(count) {
        var total = Math.max(0, Number(count || 0));
        return total > 0 ? ((total - 1) * ACTION_ROW_GAP_Y) + NODE_H : 0;
      }

      function isMiddleLaneNode(node) {
        var backendNode = getBackendNodeFromCanvasNode(node);
        var type = String(backendNode && backendNode.type ? backendNode.type : '');
        return type === 'action_wait';
      }

      function getNodeType(node) {
        var backendNode = getBackendNodeFromCanvasNode(node);
        return String(backendNode && backendNode.type ? backendNode.type : '');
      }

      function getDirectSourceIds(targetId, edgesList) {
        var ids = [];
        (edgesList || []).forEach(function (edge) {
          if (!edge || String(edge.target || '') !== String(targetId || '')) return;
          var sourceId = String(edge.source || '');
          if (sourceId) ids.push(sourceId);
        });
        return ids;
      }

      function getNearestMiddleParentId(nodeId, nodeById, edgesList, visited) {
        var currentId = String(nodeId || '');
        if (!currentId) return '';
        visited = visited || {};
        if (visited[currentId]) return '';
        visited[currentId] = true;
        var parents = getDirectSourceIds(currentId, edgesList);
        for (var i = 0; i < parents.length; i += 1) {
          var parentId = parents[i];
          var parentNode = nodeById[parentId] || null;
          var parentType = getNodeType(parentNode);
          if (parentType === 'filter' || parentType === 'condition' || parentType === 'action_wait') {
            return parentId;
          }
          var nestedParentId = getNearestMiddleParentId(parentId, nodeById, edgesList, Object.assign({}, visited));
          if (nestedParentId) return nestedParentId;
        }
        return '';
      }

      function computeFallbackLayout(nodesList, edgesList) {
        var flowGroupsData = buildFlowGroups(nodesList, edgesList);
        var layoutNodeById = {};
        var groupsByCategory = {};
        var categoryOrder = [];
        var categoryBoxes = [];

        (nodesList || []).forEach(function (node) {
          if (node && node.id) layoutNodeById[String(node.id)] = node;
        });

        flowGroupsData.groups.forEach(function (group) {
          var categoryKey = getCategoryKey({ group: group });
          if (!groupsByCategory[categoryKey]) {
            groupsByCategory[categoryKey] = [];
            categoryOrder.push(categoryKey);
          }
          groupsByCategory[categoryKey].push(group);
        });

        // categoryOrder reflects first-seen order from flow groups, which
        // mirrors the server-side event group registration order (orders,
        // pre-purchase, post-purchase, ...). Preserve it -- sorting alphabetically
        // reshuffles that logical order in a way users don't expect.

        categoryOrder.forEach(function (categoryKey, categoryIndex) {
          var columnX = GROUP_START_X + categoryIndex * GROUP_COLUMN_GAP_X;
          var cursorY = CAT_CONTENT_OFFSET_Y;
          var childLayout = [];
          var maxAbsX = columnX + CAT_INNER_LEFT + NODE_W;
          var maxAbsY = CAT_CONTENT_OFFSET_Y + NODE_H;

          (groupsByCategory[categoryKey] || []).forEach(function (group) {
            var groupNodes = [];
            var middleLaneNodes = group.filters.concat((group.actions || []).filter(isMiddleLaneNode));
            var actionLaneNodes = (group.actions || []).filter(function (node) {
              return !isMiddleLaneNode(node);
            });
            var middleOrder = {};
            middleLaneNodes.forEach(function (node, index) {
              middleOrder[String(node && node.id ? node.id : '')] = index;
            });
            actionLaneNodes = actionLaneNodes.slice().sort(function (a, b) {
              var aParentId = getNearestMiddleParentId(a && a.id, layoutNodeById, edgesList, {});
              var bParentId = getNearestMiddleParentId(b && b.id, layoutNodeById, edgesList, {});
              var aOrder = typeof middleOrder[aParentId] === 'number' ? middleOrder[aParentId] : 9999;
              var bOrder = typeof middleOrder[bParentId] === 'number' ? middleOrder[bParentId] : 9999;
              if (aOrder !== bOrder) return aOrder - bOrder;
              return String(a && a.id || '').localeCompare(String(b && b.id || ''));
            });
            var sectionHeight = Math.max(
              getLaneStackHeight(group.trigger ? 1 : 0),
              getLaneStackHeight(middleLaneNodes.length),
              getActionLaneStackHeight(actionLaneNodes.length),
              NODE_H
            );
            var triggerLaneY = cursorY + Math.round((sectionHeight - getLaneStackHeight(group.trigger ? 1 : 0)) / 2);
            var middleLaneY = cursorY + Math.round((sectionHeight - getLaneStackHeight(middleLaneNodes.length)) / 2);
            var actionLaneY = cursorY + Math.round((sectionHeight - getActionLaneStackHeight(actionLaneNodes.length)) / 2);

            if (group.trigger) {
              groupNodes.push({
                node: group.trigger,
                x: columnX + CAT_INNER_LEFT,
                y: triggerLaneY,
              });
            }

            middleLaneNodes.forEach(function (node, index) {
              groupNodes.push({
                node: node,
                x: columnX + FILTER_X,
                y: middleLaneY + index * ROW_GAP_Y,
              });
            });

            actionLaneNodes.forEach(function (node, index) {
              groupNodes.push({
                node: node,
                x: columnX + ACTION_X,
                y: actionLaneY + index * ACTION_ROW_GAP_Y,
              });
            });

            if (!groupNodes.length) {
              return;
            }

            groupNodes.forEach(function (item) {
              childLayout.push(item);
              maxAbsX = Math.max(maxAbsX, item.x + NODE_W);
              maxAbsY = Math.max(maxAbsY, item.y + NODE_H);
            });

            maxAbsY = Math.max(maxAbsY, cursorY + sectionHeight);
            cursorY = cursorY + sectionHeight + GROUP_GAP_Y;
          });

          categoryBoxes.push({
            catKey: categoryKey,
            catIndex: categoryIndex,
            box: {
              x: columnX,
              y: 0,
              width: (maxAbsX - columnX) + CAT_INNER_RIGHT,
              height: maxAbsY + CAT_BOTTOM_PADDING,
            },
            metrics: {
              groupCount: (groupsByCategory[categoryKey] || []).length,
              nodeCount: childLayout.length,
              isLastColumn: categoryIndex === categoryOrder.length - 1,
            },
            childLayout: childLayout,
          });
        });

        return materializeCategoryGroups(categoryBoxes, function (groupedNodes, item, groupNode) {
          item.childLayout.forEach(function (child) {
            groupedNodes.push(attachNodeToCategoryGroup(child.node, groupNode, child.x, child.y, false));
          });
        });
      }

      function buildAutoLayout(nodesList, edgesList) {
        var contentNodes = getCanvasContentNodes(Array.isArray(nodesList) ? nodesList : []);
        return Promise.resolve(computeFallbackLayout(contentNodes, edgesList));
      }

      function composeCanvasNodes(contentNodes, edgesList) {
        var allNodes = Array.isArray(contentNodes) ? contentNodes : [];
        var normalizedContentNodes = getCanvasContentNodes(allNodes);
        return computeFallbackLayout(normalizedContentNodes, edgesList);
      }

      function getGraphBounds(nodesList) {
        if (!nodesList || !nodesList.length) {
          return { minX: 0, minY: 0, maxX: 1200, maxY: 800 };
        }

        var nodeLookup = {};
        (nodesList || []).forEach(function (node) {
          nodeLookup[String(node.id || '')] = node;
        });

        const bounds = nodesList.reduce(function (acc, node) {
          const absolute = getNodeAbsolutePosition(node, nodeLookup);
          const x = Number(absolute.x || 0);
          const y = Number(absolute.y || 0);
          const width = Number((node && node.style && node.style.width) || (node && node.measured && node.measured.width) || NODE_W);
          const height = Number((node && node.style && node.style.height) || (node && node.measured && node.measured.height) || NODE_H);
          acc.minX = Math.min(acc.minX, x);
          acc.minY = Math.min(acc.minY, y);
          acc.maxX = Math.max(acc.maxX, x + width);
          acc.maxY = Math.max(acc.maxY, y + height);
          return acc;
        }, { minX: Infinity, minY: Infinity, maxX: -Infinity, maxY: -Infinity });

        return bounds;
      }

      const activeTriggerId = React.useMemo(function () {
        var resolved = '';
        if (selectedNodeId) {
          const direct = flowGroups.primaryTriggerMap[selectedNodeId] || '';
          if (direct) {
            resolved = direct;
          } else {
            const selectedNodeRef = nodes.find(function (node) { return node.id === selectedNodeId; }) || null;
            if (selectedNodeRef && getNodeBucket(selectedNodeRef) === 'trigger') {
              resolved = selectedNodeId;
            }
          }
        }
        if (!resolved && selectedEdgeId) {
          const edgeRef = edges.find(function (edge) { return edge.id === selectedEdgeId; }) || null;
          if (edgeRef) {
            resolved = flowGroups.primaryTriggerMap[edgeRef.source] || flowGroups.primaryTriggerMap[edgeRef.target] || '';
          }
        }
      // If a group is selected, find the trigger that belongs to it
        if (!resolved && selectedGroupKey) {
          var matchedGroup = flowGroups.groups.find(function (g) {
            var back = getBackendNodeFromCanvasNode(g.trigger);
            return back && String(back.group_key || '') === String(selectedGroupKey);
          });
          if (matchedGroup) resolved = matchedGroup.id;
        }
        if (!resolved) {
      // In focus mode, keep the last active group on empty clicks
          if (viewMode === 'focus' && lastFocusIdRef.current && flowGroups.byId[lastFocusIdRef.current]) {
            return lastFocusIdRef.current;
          }
          resolved = flowGroups.groups.length ? flowGroups.groups[0].id : '';
        }
        lastFocusIdRef.current = resolved;
        return resolved;
      }, [selectedNodeId, selectedEdgeId, selectedGroupKey, nodes, edges, flowGroups, viewMode]);

      const visibleGraph = React.useMemo(function () {
        var baseNodes = nodes;
        var baseEdges = edges;

        if (viewMode === 'focus' && (selectedGroupKey || (activeTriggerId && flowGroups.byId[activeTriggerId]))) {
          var focusCategoryKey = String(selectedGroupKey || '');
          if (!focusCategoryKey && activeTriggerId && flowGroups.byId[activeTriggerId] && flowGroups.byId[activeTriggerId].trigger) {
            focusCategoryKey = getNodeCategoryKey(flowGroups.byId[activeTriggerId].trigger, nodes, flowGroups);
          }
          if (focusCategoryKey) {
            var categoryNodeIds = {};
            baseNodes = nodes.filter(function (node) {
              if (!node) return false;
              if (isCategoryGroupNode(node)) {
                var keepGroup = String(node.data && node.data.categoryKey || '') === focusCategoryKey;
                if (keepGroup && node.id) categoryNodeIds[node.id] = true;
                return keepGroup;
              }
              if (node.type === 'cdlCategoryLabel') return false;
              var keepNode = getNodeCategoryKey(node, nodes, flowGroups) === focusCategoryKey;
              if (keepNode && node.id) categoryNodeIds[node.id] = true;
              return keepNode;
            });
            baseEdges = edges.filter(function (edge) { return !!categoryNodeIds[edge.source] && !!categoryNodeIds[edge.target]; });
          } else {
            const nodeIds = {};
            flowGroups.byId[activeTriggerId].nodeIds.forEach(function (nodeId) {
              nodeIds[nodeId] = true;
            });
            baseNodes = nodes.filter(function (node) {
              if (isCategoryGroupNode(node)) {
                return false;
              }
              if (node.type === 'cdlCategoryLabel') return false;
              return !!nodeIds[node.id];
            });
            baseEdges = edges.filter(function (edge) { return !!nodeIds[edge.source] && !!nodeIds[edge.target]; });
          }
        }

        var filteredNodes = baseNodes.filter(function (node) {
          return !node.hidden;
        }).map(function (node) {
      // Do not override selected on regular nodes.
      // ReactFlow manages that state in its own store via onNodesChange.
      // Forcing it on every render breaks drag, hover, and selection state.
          if (!isCategoryGroupNode(node)) {
            return node;
          }
          var categoryKey = getNodeCategoryKey(node, nodes, flowGroups);
          var nextCategoryKey = categoryKey || (node.data && node.data.categoryKey) || '';
          if (node.data && node.data.categoryKey === nextCategoryKey) {
            return node;
          }
          return Object.assign({}, node, {
            data: Object.assign({}, node.data, {
              categoryKey: nextCategoryKey,
            }),
          });
        });

        var visibleNodeIds = {};
        filteredNodes.forEach(function (node) { visibleNodeIds[String(node.id || '')] = true; });
        var filteredEdges = baseEdges.filter(function (edge) {
          return !!visibleNodeIds[String(edge.source || '')] && !!visibleNodeIds[String(edge.target || '')];
        }).map(function (edge) {
          var isConnectedToSelected = !!selectedNodeId && (String(edge.source || '') === String(selectedNodeId) || String(edge.target || '') === String(selectedNodeId));
          var edgeClassName = [edge.className || '', isConnectedToSelected ? 'cdl-rf-edge--selected-flow' : ''].join(' ').trim();
          return Object.assign({}, edge, {
            className: edgeClassName,
            data: Object.assign({}, edge.data || {}, {
              selectedFlow: isConnectedToSelected,
              onDelete: isOverviewMode ? null : handleDeleteEdge,
              onInsertNode: isOverviewMode ? null : handleInsertNodeOnEdge,
            }),
            selectable: !isOverviewMode,
            deletable: !isOverviewMode && edge.deletable !== false,
          });
        });

        return { nodes: filteredNodes, edges: filteredEdges };
      }, [viewMode, activeTriggerId, flowGroups, nodes, edges, selectedNodeId, isOverviewMode]);

      const visibleBounds = React.useMemo(function () {
        var measurableNodes = visibleGraph.nodes.filter(function (node) {
          return !isDecorationNode(node);
        });
        return getGraphBounds(measurableNodes.length ? measurableNodes : visibleGraph.nodes);
      }, [visibleGraph.nodes]);

      const translateExtent = React.useMemo(function () {
        var xPad = 220;
        var yPad = 96;
        return [
          [visibleBounds.minX - xPad, visibleBounds.minY - yPad],
          [visibleBounds.maxX + xPad, visibleBounds.maxY + yPad]
        ];
      }, [visibleBounds]);

      const FLOW_MAX_ZOOM = 1.35;

      const contentNodeIds = React.useMemo(function () {
        var contentNodes = visibleGraph.nodes.filter(function (node) {
          return !isDecorationNode(node);
        });
        return (contentNodes.length ? contentNodes : visibleGraph.nodes)
          .map(function (node) { return { id: String(node.id) }; });
      }, [visibleGraph.nodes]);

      const fitViewOptions = React.useMemo(function () {
        var nodeFilter = contentNodeIds.length > 0 ? { nodes: contentNodeIds } : {};
        if (viewMode === 'focus') {
          return Object.assign({ padding: 0.06, duration: 260, minZoom: 0.5, maxZoom: 1.35 }, nodeFilter);
        }
        return Object.assign({ padding: 0.04, duration: 300, minZoom: 0.4, maxZoom: 1.35 }, nodeFilter);
      }, [viewMode, contentNodeIds]);

      React.useEffect(function () {
        function handleFullscreenChange() {
          setIsFullscreen(document.fullscreenElement === shellRef.current);
        }
        document.addEventListener('fullscreenchange', handleFullscreenChange);
        return function () {
          document.removeEventListener('fullscreenchange', handleFullscreenChange);
        };
      }, [reactFlow, fitViewOptions]);
      function autoLayout() {
        var currentContentNodes = getCanvasContentNodes(nodes);
        if (!currentContentNodes.length) {
          return;
        }
        pushHistorySnapshot(createHistorySnapshot());
          setFeedback(getCanvasI18n('layoutingCanvas', 'Refreshing layout\u2026'));
        buildAutoLayout(currentContentNodes, edges).then(function (nextNodes) {
          setNodes(nextNodes);
          markDirty('Layout refreshed');
          window.setTimeout(function () {
            if (Date.now() < suppressFitViewUntilRef.current) {
              return;
            }
            reactFlow.fitView(fitViewOptions);
          }, 140);
        }).catch(function () {
          setNodes(function (cur) {
            return computeFallbackLayout(getCanvasContentNodes(cur), edges);
          });
          markDirty('Layout refreshed');
        });
      }

      React.useEffect(function () {
        if (!initialAutoLayoutAppliedRef.current) {
          initialAutoLayoutAppliedRef.current = true;
          buildAutoLayout(initialContentNodes, initialEdges).then(function (nextNodes) {
            setNodes(nextNodes);
            window.setTimeout(function () {
              if (Date.now() < suppressFitViewUntilRef.current) {
                return;
              }
              reactFlow.fitView(fitViewOptions);
            }, 140);
          }).catch(function () {
            setNodes(computeFallbackLayout(getCanvasContentNodes(initial.nodes), initialEdges));
          });
          return;
        }
        setNodes(function (cur) {
          var withoutDecs = getCanvasContentNodes(cur);
          if (!withoutDecs.length) {
            return cur;
          }
          return composeCanvasNodes(withoutDecs, edges);
        });
        window.setTimeout(function () {
          if (Date.now() < suppressFitViewUntilRef.current) {
            return;
          }
          reactFlow.fitView(fitViewOptions);
        }, 140);
      // eslint-disable-next-line react-hooks/exhaustive-deps
      }, []);

      React.useEffect(function () {
        var activeNode = inspectorNode || null;
        if (!activeNode) {
          setEditingTitleNodeId('');
          setEditingTitleValue('');
          return;
        }
        var backendNode = activeNode.data && activeNode.data.backendNode ? activeNode.data.backendNode : {};
        if (editingTitleNodeId && editingTitleNodeId !== activeNode.id) {
          setEditingTitleNodeId('');
          setEditingTitleValue('');
          return;
        }
        if (!editingTitleNodeId) {
          setEditingTitleValue(String(backendNode.label || ''));
        }
      }, [inspectorNode, editingTitleNodeId]);

      // Inspector no longer opens automatically -- users open it manually with Details

      React.useEffect(function () {
        if (!pinnedInspectorNodeId) {
          return;
        }
        var stillExists = nodes.some(function (node) {
          return node.id === pinnedInspectorNodeId && isEditableCanvasNode(node);
        });
        if (!stillExists) {
          var fallbackNode = findInspectorNode();
          setPinnedInspectorNodeId(fallbackNode ? fallbackNode.id : '');
          if (fallbackNode) {
            lastClickedNodeIdRef.current = fallbackNode.id;
            setSelectedNodeId(fallbackNode.id);
          }
        }
      }, [nodes, pinnedInspectorNodeId]);

      React.useEffect(function () {
        if (!reactFlow || typeof reactFlow.getZoom !== 'function') {
          return;
        }
        setCurrentZoom(Number(reactFlow.getZoom() || 1));
        window.CdlCanvasNodeUIZoom = Number(reactFlow.getZoom() || 1);
      }, [reactFlow]);

      // Auto-center was removed -- clicking no longer changes zoom/pan

      async function persist(options) {
        try {
          var requestedRevision = options && typeof options === 'object' && Number.isFinite(Number(options.requestedRevision))
            ? Number(options.requestedRevision)
            : stateRevisionRef.current;
          latestPersistStartedRevisionRef.current = Math.max(latestPersistStartedRevisionRef.current, requestedRevision);
          setSaveState('saving');
          setFeedback(getCanvasI18n('savingCanvas', 'Saving canvas...'));
          var currentRuntimeNodes = Array.isArray(latestNodesRef.current) ? latestNodesRef.current : [];
          var currentRuntimeEdges = Array.isArray(latestEdgesRef.current) ? latestEdgesRef.current : [];
          var currentTrackedNodeIds = Array.isArray(latestTrackedDebugNodeIdsRef.current) ? latestTrackedDebugNodeIdsRef.current : [];
          var syncedAllNodes = syncManualPositions(currentRuntimeNodes);
          var persistableNodes = getCanvasContentNodes(syncedAllNodes);
          const payload = Adapter.reactFlowToBackend(persistableNodes, currentRuntimeEdges, context);
          var payloadNodeIds = Array.isArray(payload && payload.nodes) ? payload.nodes.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean) : [];
          recordDebugSnapshot('before_save', syncedAllNodes, currentRuntimeEdges, {
            source: 'auto',
            reason: 'persist_start',
            trackedNodeIds: currentTrackedNodeIds,
            layerSets: {
              runtimeNodes: syncedAllNodes.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
              persistableContentNodes: persistableNodes.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
              savePayloadNodes: payloadNodeIds,
            },
          });
          const response = await Ajax.saveState(payload);
          if (requestedRevision !== stateRevisionRef.current || requestedRevision < latestAppliedPersistRevisionRef.current) {
            setSaveState('dirty');
            setFeedback(getCanvasI18n('unsavedChanges', 'Unsaved changes'));
            return;
          }
          latestAppliedPersistRevisionRef.current = requestedRevision;
          const freshState = response && response.state ? response.state : payload;
          const mapped = Adapter.backendToReactFlow(freshState, context);
          const savedEdges = mapped.edges.map(function (edge) {
            return Object.assign({}, edge, {
              type: 'codelaEdge',
              markerEnd: { type: MarkerType.ArrowClosed },
              data: Object.assign({}, edge.data, { onDelete: handleDeleteEdge, onInsertNode: handleInsertNodeOnEdge }),
            });
          });
          const savedContentNodes = getCanvasContentNodes(mapped.nodes);
          var nextNodes = composeCanvasNodes(savedContentNodes, savedEdges);
          recordDebugSnapshot('after_save', nextNodes, savedEdges, {
            source: 'auto',
            reason: 'persist_success',
            trackedNodeIds: trackedDebugNodeIds,
            layerSets: {
              savedContentNodes: savedContentNodes.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
              composedRuntimeNodes: nextNodes.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean),
              saveResponseNodes: Array.isArray(freshState && freshState.nodes) ? freshState.nodes.map(function (node) { return String(node && node.id ? node.id : ''); }).filter(Boolean) : [],
            },
          });
          latestNodesRef.current = nextNodes;
          latestEdgesRef.current = savedEdges;
          setNodes(nextNodes);
          setEdges(savedEdges);
          historyRef.current = { past: [], future: [] };
          setHistoryVersion(function (version) { return version + 1; });
          setSaveState('saved');
          setFeedback(getCanvasI18n('saved', 'Canvas saved.'));
        } catch (error) {
          setSaveState('error');
          setFeedback(error.message || getCanvasI18n('saveFailed', 'Canvas save failed.'));
        }
      }

      async function resetCanvas() {
        if (isResettingCanvas) {
          return;
        }

        var confirmed = window.confirm(
          getCanvasI18n('resetCanvasConfirm', 'Reset the canvas? Everything on the canvas will be deleted, including saved positions and connections. This action cannot be undone.')
        );

        if (!confirmed) {
          return;
        }

        try {
          setIsResettingCanvas(true);
          setSaveState('saving');
          setFeedback(getCanvasI18n('resettingStatus', 'Resetting\u2026'));

          if (autosaveTimerRef.current) {
            clearTimeout(autosaveTimerRef.current);
            autosaveTimerRef.current = null;
          }

          const response = await Ajax.resetState();
          setSaveState('saved');
          setFeedback(response.message || getCanvasI18n('resetCompleted', 'Canvas reset complete. Reloading\u2026'));
          window.setTimeout(function () {
            window.location.reload();
          }, 150);
        } catch (error) {
          setSaveState('error');
          setFeedback(error.message || getCanvasI18n('saveFailed', 'Canvas save failed.'));
        } finally {
          setIsResettingCanvas(false);
        }
      }

      async function runNodeTest() {
        var testNode = inspectorNode || selectedNode;
        if (!testNode) {
          return;
        }
        try {
          setTestFeedback({ status: 'loading', message: getCanvasI18n('testingNode', 'Testing node\u2026') });
          const response = await Ajax.testNode(testNode.id);
          setTestFeedback({ status: 'success', data: response });
        } catch (error) {
          setTestFeedback({ status: 'error', message: error.message || getCanvasI18n('testFailed', 'Test failed.') });
        }
      }

      function onNodesChange(changes) {
        if (isOverviewMode && (changes || []).some(function (change) { return change && change.type !== 'select'; })) {
          debugLog('nodes_change_blocked', { reason: 'overview_read_only', changes: changes });
          return;
        }
        var safeChanges = (changes || []).filter(function (change) {
          if (!change || change.type !== 'remove') {
            return true;
          }
          var targetNode = nodes.find(function (node) { return node.id === change.id; }) || null;
          var allowed = canDeleteNode(targetNode);
          if (!allowed) {
            debugLog('node_remove_blocked', {
              nodeId: change.id,
              reason: 'protected_node',
            });
          }
          return allowed;
        });
        var isDraggingChange = safeChanges.some(function (change) {
          return !!change && change.type === 'position' && change.dragging === true;
        });
      // Real structural changes are only add/remove. "dimensions" is ReactFlow internal measurement -
      // Treating this as structural causes an infinite loop (measure -> compose -> measure -> ...).
        // 'position' (non-drag) de compose gerektirmez, applyNodeChanges yeterli.
        var hasRealStructuralChange = safeChanges.some(function (change) {
          return !!change && (change.type === 'add' || change.type === 'remove');
        });
      // Mark dirty only for real user mutations (position-drag-stop, add, remove)
        var hasUserMutation = safeChanges.some(function (change) {
          if (!change) return false;
          if (change.type === 'add' || change.type === 'remove') return true;
          if (change.type === 'position' && change.dragging === false) return true;
          return false;
        });
        if ((hasRealStructuralChange || hasUserMutation) && !isRestoringRef.current) {
          pushHistorySnapshot(createHistorySnapshot());
        }
        var removedNodeIds = safeChanges.filter(function (change) {
          return !!change && change.type === 'remove' && change.id;
        }).map(function (change) {
          return String(change.id);
        });
        var structuralEdges = edges;
        if (removedNodeIds.length) {
          structuralEdges = repairEdgesAfterNodeRemoval(latestEdgesRef.current || edges, removedNodeIds);
          latestEdgesRef.current = structuralEdges;
          setEdges(structuralEdges);
        }

        setNodes(function (currentNodes) {
          const changed = applyNodeChanges(safeChanges, currentNodes);
          if (isDraggingChange) {
            return changed;
          }
          var hasPositionCommitChange = safeChanges.some(function (change) {
            return !!change && change.type === 'position' && change.dragging === false;
          });
          if (!hasRealStructuralChange && hasPositionCommitChange) {
            var positionLookup = {};
            changed.forEach(function (node) {
              positionLookup[String(node.id || '')] = node;
            });
            var syncedAfterDrag = changed.map(function (node) {
              if (!node.data || !node.data.backendNode) {
                return node;
              }
              var absolute = getNodeAbsolutePosition(node, positionLookup);
              var curX = Math.round(Number(node.data.backendNode.x || 0));
              var curY = Math.round(Number(node.data.backendNode.y || 0));
              var nxtX = Math.round(absolute.x);
              var nxtY = Math.round(absolute.y);
              // Skip mutation if nothing changed -- preserves object reference for React.memo
              if (curX === nxtX && curY === nxtY && node.data.backendNode.manual_position === 1) {
                return node;
              }
              var nextBackendNode = Object.assign({}, node.data.backendNode, {
                    x: nxtX,
                    y: nxtY,
                    manual_position: 1,
                  });
              var matchingParent = '';
              (changed || []).forEach(function (candidate) {
                if (matchingParent || !candidate || String(candidate.id || '') !== String(node.id || '')) return;
                if (candidate.parentId) matchingParent = String(candidate.parentId || '');
              });
              if (!matchingParent && node.parentId) {
                matchingParent = String(node.parentId || '');
              }
              if (matchingParent.indexOf(CATEGORY_GROUP_ID_PREFIX) === 0) {
                nextBackendNode.group_key = String(matchingParent).replace(CATEGORY_GROUP_ID_PREFIX, '') || nextBackendNode.group_key;
              }
              return Object.assign({}, node, {
                data: Object.assign({}, node.data, {
                  backendNode: nextBackendNode,
                }),
              });
            });
            return composeCanvasNodes(syncedAfterDrag, structuralEdges);
          }
          if (!hasRealStructuralChange) {
            return changed;
          }
          const changedLookup = {};
          changed.forEach(function (node) {
            changedLookup[String(node.id || '')] = node;
          });
          const syncedContentNodes = changed.map(function (node) {
            if (!node.data || !node.data.backendNode) {
              return node;
            }
            var absolute = getNodeAbsolutePosition(node, changedLookup);
            return Object.assign({}, node, {
              data: Object.assign({}, node.data, {
                backendNode: Object.assign({}, node.data.backendNode, {
                  x: Math.round(absolute.x),
                  y: Math.round(absolute.y),
                  manual_position: 1,
                }),
              }),
            });
          });
          var nextComposedNodes = composeCanvasNodes(syncedContentNodes, structuralEdges);
          syncLatestRuntimeRefs(nextComposedNodes, structuralEdges);
          return nextComposedNodes;
        });

        if (hasUserMutation) {
          markDirty('Canvas changed');
        }
      }

      function onEdgesChange(changes) {
        if (isOverviewMode && (changes || []).some(function (change) { return change && change.type !== 'select'; })) {
          debugLog('edges_change_blocked', { reason: 'overview_read_only', changes: changes });
          return;
        }
        debugLog('edges_change_request', { changes: changes });
        setEdges(function (currentEdges) {
          var filteredChanges = (changes || []).filter(function (change) {
            if (change.type !== 'remove') {
              return true;
            }
            var existing = currentEdges.find(function (edge) { return edge.id === change.id; }) || null;
            var allowed = !existing || !isProtectedEdge(existing, nodes);
            if (!allowed) {
              debugLog('edge_remove_blocked', { edgeId: change.id, reason: 'protected_target' });
            }
            return allowed;
          });
          var nextEdges = applyEdgeChanges(filteredChanges, currentEdges).map(function (edge) {
            var protectedEdge = isProtectedEdge(edge, nodes);
            var targetNode = nodes.find(function (n) { return n.id === edge.target; }) || null;
            return Object.assign({}, edge, {
              deletable: !protectedEdge,
              data: Object.assign({}, edge.data, {
                onDelete: handleDeleteEdge,
                targetLocked: protectedEdge,
                targetProtected: protectedEdge,
                targetDisabled: protectedEdge,
                lockedBySettings: isSettingsDisabledNode(targetNode),
                systemManaged: isSystemManagedNode(targetNode),
              }),
            });
          });
          if ((changes || []).some(function (change) { return change.type !== 'select'; })) {
            setNodes(function (currentNodes) {
              return composeCanvasNodes(currentNodes, nextEdges);
            });
          }
          return nextEdges;
        });
        if ((changes || []).some(function (change) { return change.type !== 'select'; })) {
          markDirty('Canvas changed');
        }
      }

      function onConnect(connection) {
        if (isOverviewMode) {
          debugLog('connect_blocked', { connection: connection, reason: 'overview_read_only' });
          return;
        }
        var targetNode = nodes.find(function (n) { return n.id === connection.target; }) || null;
        var sourceNode = nodes.find(function (n) { return n.id === connection.source; }) || null;
        if (targetNode && isProtectedNode(targetNode)) {
          debugLog('connect_blocked', { connection: connection, reason: 'protected_target', target: targetNode.data && targetNode.data.backendNode });
          return;
        }
        if (!connection.source || !connection.target || connection.source === connection.target) {
          debugLog('connect_blocked', { connection: connection, reason: 'invalid_connection' });
          return;
        }
        var connectionSourceHandle = String(connection.sourceHandle || '');
        if (!connectionSourceHandle && sourceNode && sourceNode.data && sourceNode.data.backendNode && String(sourceNode.data.backendNode.type || '') === 'condition') {
          connectionSourceHandle = 'output-true';
        }
        setEdges(function (currentEdges) {
          var duplicate = currentEdges.some(function (edge) {
            return edge.source === connection.source && edge.target === connection.target && String(edge.sourceHandle || '') === connectionSourceHandle;
          });
          if (duplicate) {
            debugLog('connect_blocked', { connection: connection, reason: 'duplicate_edge' });
            return currentEdges;
          }
          pushHistorySnapshot(createHistorySnapshot());
          debugLog('connect_added', { connection: connection, source: sourceNode && sourceNode.data && sourceNode.data.backendNode, target: targetNode && targetNode.data && targetNode.data.backendNode });
          var nextEdges = addEdge(
            {
              id: Adapter.createEdgeId(connection.source, connection.target, connectionSourceHandle),
              type: 'codelaEdge',
              source: connection.source,
              target: connection.target,
              sourceHandle: connectionSourceHandle || undefined,
              targetHandle: connection.targetHandle || undefined,
              markerEnd: { type: MarkerType.ArrowClosed },
              deletable: true,
              data: {
                onDelete: handleDeleteEdge,
                onInsertNode: handleInsertNodeOnEdge,
                targetLocked: false,
                targetProtected: false,
                targetDisabled: false,
                sourceHandle: connectionSourceHandle,
                targetHandle: connection.targetHandle || '',
                branchLabel: connectionSourceHandle === 'output-true' ? getCanvasI18n('trueBranchLabel', 'True') : (connectionSourceHandle === 'output-false' ? getCanvasI18n('falseBranchLabel', 'False') : ''),
              },
            },
            currentEdges
          );
          setNodes(function (currentNodes) {
            return composeCanvasNodes(currentNodes, nextEdges);
          });
          return nextEdges;
        });
        markDirty('Connection added');
      }

      function onSelectionChange(params) {
        const nextNode = params.nodes && params.nodes[0] ? params.nodes[0] : null;
        const nextEdge = params.edges && params.edges[0] ? params.edges[0] : null;
      // Guard: avoid redundant calls (ReactFlow invokes this after each render)
        var nextSelectedNodeId = nextNode && isEditableCanvasNode(nextNode) ? nextNode.id : '';
        var nextSelectedEdgeId = nextEdge ? nextEdge.id : '';
      // If the user clicked a category group, extract its group key
        var nextSelectedGroupKey = '';
        if (nextNode && isCategoryGroupNode(nextNode)) {
          nextSelectedGroupKey = String((nextNode.data && nextNode.data.categoryKey) || '');
        }
        if (
          nextSelectedNodeId === selectedNodeId &&
          nextSelectedEdgeId === selectedEdgeId &&
          nextSelectedGroupKey === selectedGroupKey
        ) {
          return;
        }
        if (nextNode && isEditableCanvasNode(nextNode)) {
          lastClickedNodeIdRef.current = nextNode.id;
          setSelectedNodeId(nextNode.id);
          setPinnedInspectorNodeId(nextNode.id);
          setSelectedEdgeId('');
          setSelectedGroupKey('');
          return;
        }
        if (nextSelectedGroupKey) {
      // If only a group is selected, clear node selection and mark the group as active
          setSelectedGroupKey(nextSelectedGroupKey);
          setSelectedNodeId('');
          setSelectedEdgeId('');
          return;
        }
        if (nextEdge) {
          setSelectedEdgeId(nextEdge.id);
          setSelectedGroupKey('');
          return;
        }
        setSelectedNodeId('');
        setSelectedEdgeId('');
        setSelectedGroupKey('');
      }

      function removeSelectedNode() {
        var targetId = pinnedInspectorNodeId || selectedNodeId;
        if (!targetId) {
          return;
        }
        var targetNode = nodes.find(function (node) { return node.id === targetId; }) || null;
        if (!canDeleteNode(targetNode)) {
          return;
        }
        pushHistorySnapshot(createHistorySnapshot());
        var nextEdgesAfterRemoval = repairEdgesAfterNodeRemoval(latestEdgesRef.current || edges, [targetId]);
        setNodes(function (currentNodes) {
          var nextNodesAfterRemoval = composeCanvasNodes(currentNodes.filter(function (node) {
            return node.id !== targetId;
          }), nextEdgesAfterRemoval);
          syncLatestRuntimeRefs(nextNodesAfterRemoval, nextEdgesAfterRemoval);
          return nextNodesAfterRemoval;
        });
        setEdges(nextEdgesAfterRemoval);
        setSelectedNodeId('');
        setPinnedInspectorNodeId('');
        markDirty('Node removed');
      }

      function openInspector() {
        var resolvedNode = findInspectorNode();
        debugLog('inspector_open_request', {
          selectedNodeId: selectedNodeId,
          pinnedInspectorNodeId: pinnedInspectorNodeId,
          lastClickedNodeId: lastClickedNodeIdRef.current,
          resolvedNodeId: resolvedNode ? resolvedNode.id : '',
          isInspectorOpen: isInspectorOpen
        });
        if (resolvedNode) {
          lastClickedNodeIdRef.current = resolvedNode.id;
          setSelectedNodeId(resolvedNode.id);
          setPinnedInspectorNodeId(resolvedNode.id);
          setSelectedEdgeId('');
        }
        setIsInspectorOpen(true);
      }

      function closeInspector() {
        debugLog('inspector_close', {
          selectedNodeId: selectedNodeId,
          pinnedInspectorNodeId: pinnedInspectorNodeId,
          selectedEdgeId: selectedEdgeId,
        });
        setIsInspectorOpen(false);
      }

      function toggleInspector() {
        if (isInspectorOpen) {
          closeInspector();
          return;
        }
        openInspector();
      }

      function renderInspector() {
        // inspectorNode prefers pinnedInspectorNodeId; empty clicks should not clear content
        var activeNode = inspectorNode;
        if (!activeNode) {
          return React.createElement(
            'div',
            { className: 'cdl-rf-inspector__empty' },
            nodes.length ? getCanvasI18n('inspectorEmptySelectionHint', 'Select a node to view details. Press the Details button again to open the first node automatically.') : getCanvasI18n('canvasEmptyAddFirstHint', 'Canvas is empty. Add a node first.')
          );
        }

        const backendNode = activeNode.data.backendNode || {};
        const isSettingsManaged = isSystemManagedNode(activeNode);
        const deleteAllowed = canDeleteNode(activeNode);
        const isEnabled = !isFalseLike(backendNode.enabled) && !isFalseLike(backendNode.is_enabled);
        var identityIcon = backendNode.type === 'trigger'
          ? 'trigger'
          : backendNode.type === 'filter'
            ? 'filter'
            : backendNode.type === 'condition'
              ? 'condition'
            : String(backendNode.channel || '').toLowerCase() === 'email'
              ? 'email'
              : String(backendNode.channel || '').toLowerCase() === 'sms'
                ? 'notification'
                : String(backendNode.channel || '').toLowerCase() === 'whatsapp'
                  ? 'notification'
                  : backendNode.type === 'action_external'
                    ? 'webhook'
                  : backendNode.type === 'action_meta_generic'
                        ? 'meta'
                        : 'status';
        function getInspectorSummaryText() {
          if (backendNode.type === 'trigger') return getCanvasI18n('summaryTrigger', 'Defines the event that starts the flow.');
          if (backendNode.type === 'filter') return getCanvasI18n('summaryFilter', 'Decides whether the flow continues based on a condition.');
          if (backendNode.type === 'condition') return getCanvasI18n('summaryCondition', 'Routes the flow through true or false branches.');
          if (backendNode.type === 'action_internal') return getCanvasI18n('summaryInternalAction', 'Sends an internal notification to the customer or admin.');
          if (backendNode.type === 'action_external') return getCanvasI18n('summaryExternalAction', 'Sends an external webhook request.');
          if (backendNode.type === 'action_meta_generic') return getCanvasI18n('summaryMetaAction', 'Updates order or customer meta information.');
          if (backendNode.type === 'action_state_generic') return getCanvasI18n('summaryStateAction', 'Runs the selected module state flow.');
          if (backendNode.type === 'action_order_cart_status_generic') return getCanvasI18n('summaryOrderCartStatusAction', 'Runs the order or cart status flow.');
          if (backendNode.type === 'action_ticket_status_generic') return getCanvasI18n('summaryTicketStatusAction', 'Runs the ticket status flow.');
          return getCanvasI18n('summaryDefaultAction', 'This node runs the selected step in the flow.');
        }

        function startTitleEdit() {
          setEditingTitleNodeId(activeNode.id);
          setEditingTitleValue(String(backendNode.label || ''));
        }

        function commitTitleEdit() {
          var nextLabel = String(editingTitleValue || '').trim();
          updateGuidedField('label', nextLabel);
          setEditingTitleNodeId('');
        }

        function cancelTitleEdit() {
          setEditingTitleNodeId('');
          setEditingTitleValue(String(backendNode.label || ''));
        }

        function renderInspectorHeaderActions() {
          if (isSettingsManaged) return null;
          return React.createElement(
            'div',
            { className: 'cdl-rf-inspector__header-tools' },
            !isSettingsManaged ? React.createElement(
              'button',
              {
                type: 'button',
                className: 'cdl-rf-toggle cdl-rf-toggle--header' + (isEnabled ? ' is-on' : ''),
                role: 'switch',
                'aria-checked': isEnabled ? 'true' : 'false',
                title: isEnabled ? getCanvasI18n('statusActive', 'Active') : getCanvasI18n('statusPassive', 'Passive'),
                onClick: function () { updateGuidedField('enabled', isEnabled ? 0 : 1); },
              },
              React.createElement('span', { className: 'cdl-rf-toggle__thumb' })
            ) : null,
            !isSettingsManaged ? React.createElement(
              'button',
              { type: 'button', className: 'cdl-rf-inspector__icon-btn', onClick: runNodeTest, title: getCanvasI18n('testAction', 'Test node'), 'aria-label': getCanvasI18n('testAction', 'Test node') },
              renderAddPanelIcon('play')
            ) : null,
            !isSettingsManaged && deleteAllowed ? React.createElement(
              'button',
              { type: 'button', className: 'cdl-rf-inspector__icon-btn cdl-rf-inspector__icon-btn--danger', onClick: removeSelectedNode, title: getCanvasI18n('deleteAction', 'Delete'), 'aria-label': getCanvasI18n('deleteAction', 'Delete') },
              renderAddPanelIcon('trash')
            ) : null
          );
        }

        function renderInspectorIdentity() {
          return React.createElement(
            'div',
            { className: 'cdl-rf-inspector__identity' },
            React.createElement(
              'div',
              { className: 'cdl-rf-inspector__meta-bar' },
              React.createElement(
                'div',
                { className: 'cdl-rf-inspector__meta-bar-left' },
                React.createElement(
                  'span',
                  { className: 'cdl-rf-inspector__badge cdl-rf-inspector__badge--type' },
                  getNodeTypeLabel(backendNode)
                )
              ),
              React.createElement(
                'div',
                { className: 'cdl-rf-inspector__meta-bar-right' },
                renderInspectorHeaderActions()
              )
            ),
            getInspectorSummaryText()
              ? React.createElement(
                  'p',
                  { className: 'cdl-rf-inspector__summary-block' },
                  getInspectorSummaryText()
                )
              : null
          );
        }

        // Settings-managed: show info panel only, no config fields
        if (isSettingsManaged) {
          var infoText = getCanvasI18n('managedNodeInfo', 'This node is managed by module settings. Use the related module settings page to configure it.');
          if (String(backendNode.type || '') === 'trigger') {
            infoText = getCanvasI18n('managedTriggerInfo', 'This trigger comes automatically from module settings. It is shown for information only and cannot be edited here.');
          } else if (String(backendNode.type || '') === 'filter') {
            infoText = getCanvasI18n('managedFilterInfo', 'This filter comes automatically from module settings. It is shown for information only and cannot be edited here.');
          } else if (String(backendNode.type || '') === 'action_internal') {
            infoText = getCanvasI18n('managedActionInfo', 'This action is managed by module settings. It is shown for information only and cannot be edited here.');
          }
          return React.createElement(
            'div',
            { className: 'cdl-rf-inspector-managed' },
            renderInspectorIdentity(),
            React.createElement(
              'div',
              { className: 'cdl-rf-inspector__managed-note' },
              React.createElement(
                'div',
                { className: 'cdl-rf-inspector__managed-note-head' },
                React.createElement('span', { className: 'cdl-rf-inspector__managed-note-chip' }, getCanvasI18n('moduleSettingChip', 'Module setting'))
              ),
              React.createElement('p', { className: 'cdl-rf-inspector__managed-note-text' }, getCanvasI18n('managedStepNote', 'This step is managed by module settings. It is shown on the canvas for information only.'))
            ),
            renderInspectorIssue(React, backendNode, context)
          );
        }

        function updateGuidedField(key, value) {
          var nextBackendNode = Object.assign({}, backendNode, { [key]: value });
          if (backendNode.type === 'trigger' && key === 'event') {
            var inferredGroupKey = getEventGroupKeyFromContext(value, context);
            if (inferredGroupKey) {
              nextBackendNode.group_key = inferredGroupKey;
            }
          }
          updateNodeData(activeNode.id, nextBackendNode);
        }

        function getAvailableTokensForNode(nodeId, currentNodes, currentEdges) {
          var tokenSchema = (window.CodelaCommerceToolkitCanvas && window.CodelaCommerceToolkitCanvas.tokenSchemaByEvent) || {};
          var visited = {};
          var queue = [String(nodeId || '')];
          var events = {};
          while (queue.length) {
            var currentId = queue.shift();
            if (visited[currentId]) {
              continue;
            }
            visited[currentId] = true;
            var currentNode = (currentNodes || []).find(function (item) { return String(item.id || '') === currentId; }) || null;
            var currentBackend = getBackendNodeFromCanvasNode(currentNode);
            if (currentBackend && String(currentBackend.type || '') === 'trigger') {
              var eventKey = String(currentBackend.event || '');
              if (eventKey) {
                events[eventKey] = true;
              }
            }
            (currentEdges || []).forEach(function (edge) {
              if (String(edge && edge.target ? edge.target : '') === currentId) {
                queue.push(String(edge.source || ''));
              }
            });
          }
          var merged = {};
          Object.keys(events).forEach(function (eventKey) {
            var schema = tokenSchema[eventKey] || {};
            Object.keys(schema).forEach(function (tokenName) {
              merged[tokenName] = schema[tokenName];
            });
          });
          return merged;
        }

        var inspectorAvailableTokens = getAvailableTokensForNode(activeNode.id, nodes, edges);

        var commonFields = [];
        var guidedFields = commonFields.slice();

        if (backendNode.type === 'trigger') {
          guidedFields = guidedFields.concat([
            { key: 'event', type: 'select', label: getCanvasI18n('fieldStartEventLabel', 'Which event should start the flow?'), options: eventOptions, description: getCanvasI18n('fieldStartEventDescription', 'Choose the event that will start the flow.') }
          ]);
        } else if (backendNode.type === 'filter') {
          var guidedMode = getGuidedFilterMode(backendNode);
          guidedFields = guidedFields.concat([
            {
              key: 'kind',
              type: 'select',
              label: getCanvasI18n('fieldFilterModeLabel', 'What should be checked?'),
              options: [
                { value: 'status_transition', label: getCanvasI18n('filterModeStatusTransition', 'Order status transition') },
                { value: 'payload_compare', label: getCanvasI18n('filterModePayloadCompare', 'Custom field comparison') }
              ],
              description: getCanvasI18n('fieldFilterModeDescription', 'First choose what the filter should check.')
            }
          ]);
          if (guidedMode === 'status_transition') {
            guidedFields = guidedFields.concat([
              { key: 'from_status', type: 'order_status', label: getCanvasI18n('fieldPreviousStatusLabel', 'Previous status'), options: orderStatusOptions },
              { key: 'to_status', type: 'order_status', label: getCanvasI18n('fieldNextStatusLabel', 'Next status'), options: orderStatusOptions }
            ]);
          } else {
            guidedFields = guidedFields.concat([
              { key: 'field_path', type: 'text', label: getCanvasI18n('fieldPathLabel', 'Field to check'), description: getCanvasI18n('fieldPathDescription', 'Example: order.total or customer.city') },
              {
                key: 'operator',
                type: 'select',
                label: getCanvasI18n('comparisonTypeLabel', 'Comparison type'),
                options: [
                  { value: 'eq', label: getCanvasI18n('comparisonEq', 'Equals') },
                  { value: 'neq', label: getCanvasI18n('comparisonNeq', 'Does not equal') },
                  { value: 'contains', label: getCanvasI18n('comparisonContains', 'Contains') },
                  { value: 'gt', label: getCanvasI18n('comparisonGt', 'Greater than') },
                  { value: 'lt', label: getCanvasI18n('comparisonLt', 'Less than') }
                ]
              },
              { key: 'comparison_value', type: 'text', label: getCanvasI18n('comparisonValueLabel', 'Value to compare') }
            ]);
          }
        } else if (backendNode.type === 'condition') {
          guidedFields = guidedFields.concat([
            { key: 'field_path', type: 'text', label: getCanvasI18n('fieldPathLabel', 'Field to check'), description: getCanvasI18n('fieldPathDescription', 'Example: order.total or customer.city') },
            {
              key: 'operator',
              type: 'select',
              label: getCanvasI18n('comparisonTypeLabel', 'Comparison type'),
              options: [
                { value: 'eq', label: getCanvasI18n('comparisonEq', 'Equals') },
                { value: 'neq', label: getCanvasI18n('comparisonNeq', 'Does not equal') },
                { value: 'contains', label: getCanvasI18n('comparisonContains', 'Contains') },
                { value: 'not_contains', label: getCanvasI18n('comparisonNotContains', 'Does not contain') },
                { value: 'gt', label: getCanvasI18n('comparisonGt', 'Greater than') },
                { value: 'gte', label: getCanvasI18n('comparisonGte', 'Greater than or equal') },
                { value: 'lt', label: getCanvasI18n('comparisonLt', 'Less than') },
                { value: 'lte', label: getCanvasI18n('comparisonLte', 'Less than or equal') },
                { value: 'exists', label: getCanvasI18n('comparisonExists', 'Exists') },
                { value: 'not_exists', label: getCanvasI18n('comparisonNotExists', 'Does not exist') }
              ]
            },
            { key: 'comparison_value', type: 'text', label: getCanvasI18n('comparisonValueLabel', 'Value to compare') }
          ]);
        } else if (backendNode.type === 'action_internal') {
          var channelValue = String(backendNode.channel || '').toLowerCase();
          guidedFields = guidedFields.concat([
            {
              key: 'channel',
              type: 'select',
              label: getCanvasI18n('channelLabel', 'Which channel should be used?'),
              options: [
                { value: 'email', label: getCanvasI18n('channelEmail', 'Email') },
                { value: 'sms', label: getCanvasI18n('channelSms', 'SMS') },
                { value: 'whatsapp', label: getCanvasI18n('channelWhatsApp', 'WhatsApp') }
              ]
            },
            {
              key: 'recipient_type',
              type: 'select',
              label: getCanvasI18n('recipientTypeLabel', 'Who should receive it?'),
              options: [
                { value: 'admin', label: getCanvasI18n('adminLabel', 'Admin') },
                { value: 'customer', label: getCanvasI18n('customerLabel', 'Customer') }
              ]
            },
            { key: 'template_key', type: 'text', label: getCanvasI18n('templateKeyLabel', 'Template key'), description: getCanvasI18n('templateKeyDescription', 'Fill this if you use a template; it can also stay empty.') }
          ]);
          if (channelValue === 'email') {
            guidedFields = guidedFields.concat([{ key: 'subject', type: 'text', label: getCanvasI18n('subjectLineLabel', 'Subject line') }]);
          }
          guidedFields = guidedFields.concat([{ key: 'message', type: 'textarea', label: channelValue === 'whatsapp' ? getCanvasI18n('messageBodyWhatsappLabel', 'Message text') : getCanvasI18n('messageBodyLabel', 'Content to send'), rows: 5 }]);
        } else if (backendNode.type === 'action_external') {
          guidedFields = guidedFields.concat([
            createInspectorSection('external_request_section', getCanvasI18n('bodyModeLabel', 'Request Body'), getCanvasI18n('webhookUrlDescription', 'The full URL that will receive the request.')),
            { key: 'url', type: 'text', label: getCanvasI18n('webhookUrlLabel', 'Webhook URL'), description: getCanvasI18n('webhookUrlDescription', 'The full URL that will receive the request.') },
            { key: 'secret', type: 'text', label: getCanvasI18n('webhookSecretLabel', 'Signature / secret key'), description: getCanvasI18n('webhookSecretDescription', 'Fill this only if needed.') },
            { key: 'http_method', type: 'select', label: getCanvasI18n('httpMethodLabel', 'HTTP Method'), options: ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].map(function (method) { return { value: method, label: method }; }) },
            { key: 'body_mode', type: 'select', label: getCanvasI18n('bodyModeLabel', 'Request Body'), options: [
              { value: 'auto', label: getCanvasI18n('bodyModeAuto', 'Auto (event payload as JSON)') },
              { value: 'json_template', label: getCanvasI18n('bodyModeJsonTemplate', 'JSON template') },
              { value: 'raw', label: getCanvasI18n('bodyModeRaw', 'Raw body') },
              { value: 'form', label: getCanvasI18n('bodyModeForm', 'Form-encoded') }
            ] },
            { key: 'body_template', type: 'textarea', label: getCanvasI18n('bodyTemplateLabel', 'Template'), rows: 6, description: getCanvasI18n('bodyTemplatePlaceholder', 'Use {{variable}} tokens') },
            { key: 'timeout_seconds', type: 'number', label: getCanvasI18n('timeoutLabel', 'Timeout (seconds)'), min: 1 },
            { key: 'retry_backoff_seconds', type: 'number', label: getCanvasI18n('retryBackoffLabel', 'Retry backoff (seconds)'), min: 1 }
          ]);
        } else if (backendNode.type === 'action_state_generic') {
          var stateDefinition = getStateActionDefinition(backendNode, context);
          var stateOptions = getStateActionOptions(context);
          if (stateOptions.length > 1) {
            guidedFields = guidedFields.concat([
              createInspectorSection('state_variant_section', getCanvasI18n('stateVariantSectionTitle', '1. Choose the flow'), getCanvasI18n('stateVariantSectionDesc', 'First choose which module state flow should run.')),
              {
                key: 'state_variant',
                type: 'select',
                label: getCanvasI18n('whichFlowShouldRunLabel', 'Which flow should run?'),
                description: getCanvasI18n('stateVariantLabelDesc', 'Choose which module state flow this node should run.'),
                options: stateOptions
              }
            ]);
          }
          if (stateDefinition && Array.isArray(stateDefinition.fields)) {
            guidedFields = guidedFields.concat([createInspectorSection('state_fields_section', getCanvasI18n('newStateSectionTitle', stateOptions.length > 1 ? '2. Set the new state' : '1. Set the new state'), getCanvasI18n('fillRequiredFieldsForFlow', 'Fill in the required fields for the selected flow.'))]);
            guidedFields = guidedFields.concat(stateDefinition.fields.map(function (field) {
              var inferredLabel = field.label || humanize(field.key);
              if (field.key === 'target_state') inferredLabel = getCanvasI18n('newStateLabel', 'New state');
              if (field.key === 'target_status') inferredLabel = getCanvasI18n('newStateLabel', 'New state');
              return Object.assign({}, field, { label: inferredLabel });
            }));
          }
        } else if (backendNode.type === 'action_order_cart_status_generic' || backendNode.type === 'action_ticket_status_generic') {
          var statusDefinition = getTargetStatusActionDefinition(backendNode, context);
          var statusFamily = backendNode.type === 'action_ticket_status_generic' ? 'ticket' : 'order_cart';
          var statusOptions = getTargetStatusActionOptions(context, statusFamily);
          if (statusOptions.length > 1) {
            guidedFields = guidedFields.concat([
              createInspectorSection('status_variant_section', getCanvasI18n('stateVariantSectionTitle', '1. Choose the flow'), backendNode.type === 'action_ticket_status_generic' ? getCanvasI18n('ticketStatusVariantSectionDesc', 'First choose which ticket status flow should run.') : getCanvasI18n('orderCartStatusVariantSectionDesc', 'First choose which order / cart status flow should run.')),
              {
                key: 'status_variant',
                type: 'select',
                label: getCanvasI18n('whichFlowShouldRunLabel', 'Which flow should run?'),
                description: backendNode.type === 'action_ticket_status_generic' ? getCanvasI18n('ticketStatusVariantLabelDesc', 'Choose which ticket status flow this node should run.') : getCanvasI18n('orderCartStatusVariantLabelDesc', 'Choose which order / cart status flow this node should run.'),
                options: statusOptions
              }
            ]);
          }
          if (statusDefinition && Array.isArray(statusDefinition.fields)) {
            guidedFields = guidedFields.concat([createInspectorSection('status_fields_section', getCanvasI18n('newStateSectionTitle', statusOptions.length > 1 ? '2. Set the new state' : '1. Set the new state'), getCanvasI18n('fillRequiredFieldsForFlow', 'Fill in the required fields for the selected flow.'))]);
            guidedFields = guidedFields.concat(statusDefinition.fields.map(function (field) {
              if (field.type === 'order_status') {
                return Object.assign({}, field, { options: orderStatusOptions, label: field.label || humanize(field.key) });
              }
              var inferredLabel = field.label || humanize(field.key);
              if (field.key === 'target_state') inferredLabel = getCanvasI18n('newStateLabel', 'New state');
              if (field.key === 'target_status') inferredLabel = getCanvasI18n('newStateLabel', 'New state');
              return Object.assign({}, field, { label: inferredLabel });
            }));
          }
        } else if (backendNode.type === 'action_meta_generic') {
          var metaOperation = String(backendNode.meta_operation || 'set');
          guidedFields = guidedFields.concat([
            createInspectorSection('meta_scope_section', getCanvasI18n('metaScopeSectionTitle', '1. Choose record and action'), getCanvasI18n('metaScopeSectionDesc', 'First decide on which record the meta information should change and how.')),
            {
              key: 'meta_scope',
              type: 'select',
              label: getCanvasI18n('recordTypeLabel', 'Record type'),
              options: [
                { value: 'order', label: getCanvasI18n('orderLabel', 'Order') },
                { value: 'customer', label: getCanvasI18n('customerAccountLabel', 'Customer account') }
              ]
            },
            {
              key: 'meta_operation',
              type: 'select',
              label: getCanvasI18n('operationLabel', 'Operation'),
              options: [
                { value: 'set', label: getCanvasI18n('setOrUpdateLabel', 'Write / Update') },
                { value: 'remove', label: getCanvasI18n('removeLabel', 'Remove') }
              ]
            },
            createInspectorSection('meta_key_section', getCanvasI18n('metaKeySectionTitle', '2. Enter the meta information'), metaOperation === 'remove' ? getCanvasI18n('metaKeySectionRemoveDesc', 'Enter the meta key to remove.') : getCanvasI18n('metaKeySectionSetDesc', 'Enter the meta key and value to save.')),
            { key: 'meta_key', type: 'text', label: getCanvasI18n('metaKeyLabel', 'Meta key'), description: getCanvasI18n('metaKeyDescription', 'Example: fraud_score or cdl_segment') }
          ]);
          if (metaOperation !== 'remove') {
            guidedFields = guidedFields.concat([
              { key: 'meta_value', type: 'textarea', label: getCanvasI18n('metaValueLabel', 'Meta value'), rows: 4, description: getCanvasI18n('metaValueDescription', 'Enter the value to store.') }
            ]);
          }
        } else {
          const definition = context.customActionsByType[backendNode.type] || null;
          guidedFields = guidedFields.concat(definition && Array.isArray(definition.fields) ? definition.fields.map(function (field) {
            if (field.type === 'order_status') {
              return Object.assign({}, field, { options: orderStatusOptions, label: field.label || humanize(field.key) });
            }
            var inferredLabel = field.label || humanize(field.key);
            if (field.key === 'target_state') inferredLabel = getCanvasI18n('newStateLabel', 'New state');
            if (field.key === 'target_status') inferredLabel = getCanvasI18n('newStateLabel', 'New state');
            return Object.assign({}, field, { label: inferredLabel });
          }) : []);
        }

        var baseFields = commonFields.slice();
        var detailFields = guidedFields.slice(commonFields.length);
        var sectionCount = 0;

        return React.createElement(
          React.Fragment,
          null,
          renderInspectorIdentity(),
          renderInspectorIssue(React, backendNode, context),
          detailFields.length
            ? React.createElement(
                'div',
                { className: 'cdl-rf-inspector__panel cdl-rf-inspector__panel--details' },
                detailFields.map(function (field) {
                  if (field.type === 'section') {
                    sectionCount += 1;
                  }
                  return React.createElement(Field, {
                    key: field.key,
                    field: field,
                    sectionIndex: field.type === 'section' ? sectionCount : undefined,
                    value: backendNode[field.key],
                    availableTokens: inspectorAvailableTokens,
                    onChange: function (key, value) { updateGuidedField(key, value); },
                  });
                })
              )
            : null,
          baseFields.length
            ? React.createElement(
                'div',
                { className: 'cdl-rf-inspector__panel cdl-rf-inspector__panel--utility' },
                React.createElement(
                  'div',
                  { className: 'cdl-rf-inspector__panel-head' },
                  React.createElement('div', { className: 'cdl-rf-inspector__panel-title' }, getCanvasI18n('viewPanelTitle', 'View'))
                ),
                baseFields.map(function (field) {
                  return React.createElement(Field, {
                    key: field.key,
                    field: field,
                    value: backendNode[field.key],
                    availableTokens: inspectorAvailableTokens,
                    onChange: function (key, value) { updateGuidedField(key, value); },
                  });
                })
              )
            : null,
          backendNode.type === 'action_external'
            ? React.createElement(
                'div',
                { className: 'cdl-rf-inspector__panel cdl-rf-inspector__panel--details' },
                React.createElement(
                  'div',
                  { className: 'cdl-rf-inspector__panel-head' },
                  React.createElement('div', { className: 'cdl-rf-inspector__panel-title' }, getCanvasI18n('customHeadersLabel', 'Custom Headers'))
                ),
                settings.isPro
                  ? React.createElement(
                      React.Fragment,
                      null,
                      (Array.isArray(backendNode.custom_headers) ? backendNode.custom_headers : []).map(function (header, index) {
                        return React.createElement(
                          'div',
                          { key: 'custom_header_' + index, className: 'cdl-rf-inspector__kv-row' },
                          React.createElement('input', {
                            type: 'text',
                            className: 'cdl-rf-inspector__control',
                            placeholder: getCanvasI18n('headerKeyPlaceholder', 'Header name'),
                            value: String(header && header.key ? header.key : ''),
                            onChange: function (event) {
                              var next = (Array.isArray(backendNode.custom_headers) ? backendNode.custom_headers : []).slice();
                              next[index] = Object.assign({}, next[index], { key: event.target.value });
                              updateGuidedField('custom_headers', next);
                            },
                          }),
                          React.createElement(TokenAutocomplete, {
                            className: 'cdl-rf-inspector__control',
                            placeholder: getCanvasI18n('headerValuePlaceholder', 'Value'),
                            value: String(header && header.value ? header.value : ''),
                            availableTokens: inspectorAvailableTokens,
                            onChange: function (nextValue) {
                              var next = (Array.isArray(backendNode.custom_headers) ? backendNode.custom_headers : []).slice();
                              next[index] = Object.assign({}, next[index], { value: nextValue });
                              updateGuidedField('custom_headers', next);
                            },
                          }),
                          React.createElement(
                            'button',
                            {
                              type: 'button',
                              className: 'cdl-rf-hbtn cdl-rf-hbtn--ghost',
                              onClick: function () {
                                updateGuidedField('custom_headers', (Array.isArray(backendNode.custom_headers) ? backendNode.custom_headers : []).filter(function (_item, itemIndex) {
                                  return itemIndex !== index;
                                }));
                              },
                              'aria-label': getCanvasI18n('removeHeader', 'Remove header'),
                            },
                  '\u00d7'
                          )
                        );
                      }),
                      React.createElement(
                        'button',
                        {
                          type: 'button',
                          className: 'cdl-rf-hbtn cdl-rf-hbtn--ghost',
                          onClick: function () {
                            var next = (Array.isArray(backendNode.custom_headers) ? backendNode.custom_headers : []).concat([{ key: '', value: '' }]);
                            updateGuidedField('custom_headers', next);
                          },
                        },
                        '+ ' + getCanvasI18n('addHeader', 'Add header')
                      ),
                      React.createElement(
                        Field,
                        {
                          field: { key: 'retry_max_attempts', type: 'number', label: getCanvasI18n('retryMaxLabel', 'Max retries'), min: 0 },
                          value: backendNode.retry_max_attempts,
                          availableTokens: inspectorAvailableTokens,
                          onChange: function (key, value) { updateGuidedField(key, value); },
                        }
                      )
                    )
                  : React.createElement(
                      'div',
                      { className: 'cdl-rf-inspector__pro-locked' },
                      React.createElement('span', { className: 'cdl-rf-inspector__pro-badge' }, getCanvasI18n('proPlanBadge', 'Pro')),
                      React.createElement('span', null, getCanvasI18n('proOnlyFeature', 'Pro feature')),
                      settings.upgradeUrl
                        ? React.createElement('a', { href: settings.upgradeUrl, target: '_blank', rel: 'noreferrer' }, getCanvasI18n('upgradeCta', 'Upgrade'))
                        : null
                    )
              )
            : null,
          testFeedback && testFeedback.status === 'success'
            ? React.createElement(
                'div',
                { className: 'cdl-rf-test cdl-rf-test--success' },
                React.createElement('strong', null, testFeedback.data.message || getCanvasI18n('testQueued', 'Test queued.')),
                React.createElement('div', null, getCanvasI18n('eventLabel', 'Event') + ': ' + String(testFeedback.data.event || '')),
                // Show warnings from summary (missing payload, invalid config, etc.)
                testFeedback.data.summary && Array.isArray(testFeedback.data.summary.warnings) && testFeedback.data.summary.warnings.length > 0
                  ? React.createElement(
                      'ul',
                      { className: 'cdl-rf-test__warnings' },
                      testFeedback.data.summary.warnings.map(function (w, i) {
                        return React.createElement('li', { key: i, className: 'cdl-rf-test__warning' }, '\u26a0 ' + w);
                      })
                    )
                  : null,
                // Show grouped delivery results for this test run.
                (function () {
                  var logs = Array.isArray(testFeedback.data.logs) ? testFeedback.data.logs : [];
                  var groups = groupDeliveryLogs(logs);
                  if (!groups.length) return null;
                  return React.createElement(
                    'div',
                    { className: 'cdl-rf-test__groups' },
                    groups.map(function (group) {
                      return React.createElement(
                        'div',
                        { key: group.id, className: 'cdl-rf-test__group cdl-rf-test__group--' + group.statusClass },
                        React.createElement(
                          'div',
                          { className: 'cdl-rf-test__group-head' },
                          React.createElement('strong', null, String(group.first.event || getCanvasI18n('eventLabel', 'Event'))),
                          React.createElement('span', { className: 'cdl-rf-test__group-status' }, group.statusLabel)
                        ),
                        renderRecipientPills(group.recipients),
                        React.createElement(
                          'div',
                          { className: 'cdl-rf-test__actions' },
                          group.logs.map(function (log, index) {
                            var status = getLogStatus(log);
                            return React.createElement(
                              'div',
                              { key: String(log.id || log.node_id || index), className: 'cdl-rf-test__action cdl-rf-test__action--' + status },
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-test__action-head' },
                                React.createElement('span', null, getDeliveryLogTitle(log)),
                                React.createElement('span', null, String(log.sent_at || log.time || ''))
                              ),
                              React.createElement('div', { className: 'cdl-rf-test__action-response' }, String(log.response_excerpt || log.status || status || ''))
                            );
                          })
                        )
                      );
                    })
                  );
                })()
              )
            : null,
          testFeedback && testFeedback.status === 'error'
            ? React.createElement('div', { className: 'cdl-rf-test cdl-rf-test--error' }, testFeedback.message || getCanvasI18n('testFailed', 'Test failed.'))
            : null,
          testFeedback && testFeedback.status === 'loading'
            ? React.createElement('div', { className: 'cdl-rf-test' }, testFeedback.message || getCanvasI18n('testRunning', 'Test running...'))
            : null
        );
      }

      function renderAddPanelButton(def) {
        var query = String(addPanelQuery || '').trim();
        var restriction = getAddNodeRestriction(def, nodes);
        var description = restriction.locked ? restriction.message : def.desc;
        return React.createElement(
          'button',
          {
            key: def.type,
            type: 'button',
            className: 'cdl-rf-add-item cdl-rf-add-item--modal ' + def.accent + (query ? ' is-searching' : '') + (restriction.locked ? ' is-locked' : '') + (restriction.badge ? ' has-meta' : ''),
            title: restriction.locked ? restriction.message : '',
            onClick: function () {
              if (restriction.locked) {
                setSaveState('error');
                setFeedback(restriction.message);
                return;
              }
              var isTriggerType = def.type === 'trigger';
              if (pendingInsertEdgeId) {
                if (isTriggerType) {
                  setSaveState('error');
                  setFeedback(getCanvasI18n('insertTriggerNotAllowed', 'Trigger nodes can only be added at the start of a flow.'));
                  return;
                }
                insertNodeOnEdge(pendingInsertEdgeId, def.type, { groupKey: addPanelTargetGroupKey });
                closeAddPanel();
                return;
              }
              var targetGroupKey = String(addPanelTargetGroupKey || '');

              if (!isTriggerType) {
                var sourceNode = null;
                if (pinnedInspectorNodeId) {
                  sourceNode = nodes.find(function (n) { return n.id === pinnedInspectorNodeId; }) || null;
                }
                if (!sourceNode && selectedNodeId) {
                  sourceNode = nodes.find(function (n) { return n.id === selectedNodeId; }) || null;
                }
                // Sadece sourceNode picker ile AYNI gruptaysa relative (araya ekle) davran;
                // If a different group is selected, add the node to the picker group instead.
                if (sourceNode) {
                  var sBack = getBackendNodeFromCanvasNode(sourceNode);
                  var sGroup = sBack && sBack.group_key ? String(sBack.group_key) : '';
                  if (!targetGroupKey || !sGroup || sGroup === targetGroupKey) {
                    addNodeRelative(def.type, sourceNode);
                    setIsAddPanelOpen(false);
                    setAddPanelQuery('');
                    setAddPanelCategory('all');
                    return;
                  }
                }
              }

              addNode(def.type, { groupKey: targetGroupKey });
              setIsAddPanelOpen(false);
              setAddPanelQuery('');
              setAddPanelCategory('all');
            },
          },
          React.createElement(
            'span',
            { className: 'cdl-rf-add-item__icon' },
            renderAddPanelIcon(def.icon)
          ),
          React.createElement(
            'span',
            { className: 'cdl-rf-add-item__copy' },
            React.createElement('strong', null, renderHighlightedText(def.label, query)),
            React.createElement('span', null, renderHighlightedText(description, query))
          ),
          (restriction.badge || restriction.helper)
            ? React.createElement(
                'span',
                { className: 'cdl-rf-add-item__meta' },
                restriction.badge
                  ? React.createElement(
                      'span',
                      { className: 'cdl-rf-add-item__badge' + (restriction.tone ? ' is-' + restriction.tone : '') },
                      restriction.badge
                    )
                  : null,
                restriction.helper
                  ? React.createElement('span', { className: 'cdl-rf-add-item__quota' }, restriction.helper)
                  : null
              )
            : null
        );
      }

      var contextHeaderNode = selectedNode || null;
      var showContextHeaderActions = !isOverviewMode;
      var hasAnyContentNodes = (nodes || []).some(function (n) {
        return n && n.data && n.data.backendNode;
      });
      var showFallbackAddButton = !isOverviewMode && !hasAnyContentNodes;
      var overviewCategoryNavItems = React.useMemo(function () {
        var seen = {};
        var items = [];
        (flowGroups && Array.isArray(flowGroups.groups) ? flowGroups.groups : []).forEach(function (group) {
          var categoryKey = getCategoryKey({ group: group });
          if (!categoryKey || seen[categoryKey]) return;
          seen[categoryKey] = true;
          items.push({
            key: categoryKey,
            label: getCategoryDisplayLabel(categoryKey),
          });
        });
        return items;
      }, [flowGroups]);

      function openAddPanel(event) {
        if (isOverviewMode) {
          debugLog('add_panel_blocked', { reason: 'overview_read_only' });
          return;
        }
        if (event && typeof event.stopPropagation === 'function') {
          event.stopPropagation();
        }
        setIsAddPanelOpen(true);
        setAddPanelQuery('');
        setAddPanelCategory('all');
      }

      function focusSelection() {
        if (!activeTriggerId) {
          return;
        }
        if (selectedNode && selectedNode.id) {
          focusContextNodeIdRef.current = selectedNode.id;
        }
        setViewMode('focus');
        window.setTimeout(function () {
          var nodeToCenter = selectedNode || (focusContextNodeIdRef.current
            ? nodes.find(function (node) { return node.id === focusContextNodeIdRef.current; }) || null
            : null);
          if (nodeToCenter) {
            focusNodeInViewport(nodeToCenter, 1.35);
          }
        }, 60);
      }

      function focusCategoryKey(categoryKey, contextNodeId) {
        var key = String(categoryKey || '');
        if (!key) return;
        var contextId = String(contextNodeId || '');
        focusContextNodeIdRef.current = contextId;
        setSelectedGroupKey(key);
        setSelectedNodeId('');
        setSelectedEdgeId('');
        setPinnedInspectorNodeId('');
        setIsInspectorOpen(false);
        setIsAddPanelOpen(false);
        setViewMode('focus');
        window.setTimeout(function () {
          var focusNodes = nodes.filter(function (item) {
            if (!item || item.hidden) return false;
            if (isCategoryGroupNode(item)) {
              return String(item.data && item.data.categoryKey || '') === key;
            }
            if (item.type === 'cdlCategoryLabel') return false;
            return getNodeCategoryKey(item, nodes, flowGroups) === key;
          });
          debugLog('category_focus_request', {
            categoryKey: key,
            contextNodeId: contextId,
            focusNodeIds: focusNodes.map(function (item) { return String(item && item.id ? item.id : ''); }),
            focusNodeCount: focusNodes.length,
          });
          if (!fitNodesInViewport(focusNodes, { padding: 132, minZoom: 0.45, maxZoom: 1.0 })) {
            var contextNode = contextId ? nodes.find(function (item) { return String(item.id || '') === contextId; }) || null : null;
            if (contextNode) {
              focusNodeInViewport(contextNode, 1.0);
            }
          }
        }, 60);
      }

      function exitFocusMode() {
        var nodeToCenter = focusContextNodeIdRef.current
          ? nodes.find(function (node) { return node.id === focusContextNodeIdRef.current; }) || null
          : (selectedNode || null);
        setViewMode('all');
        if (nodeToCenter && nodeToCenter.id) {
          setSelectedNodeId(nodeToCenter.id);
          setPinnedInspectorNodeId(nodeToCenter.id);
        }
        window.setTimeout(function () {
          var overviewNodes = (nodes || []).filter(function (node) {
            return node && !node.hidden && node.type !== 'cdlCategoryLabel';
          });
          if (!fitNodesInViewport(overviewNodes, { padding: 120, minZoom: 0.35, maxZoom: 1.0 }) && reactFlow && typeof reactFlow.fitView === 'function') {
            reactFlow.fitView({ padding: 0.05, duration: 300, minZoom: 0.35, maxZoom: 1.0 });
          }
        }, 90);
      }

      return React.createElement(
        'div',
        { className: 'cdl-rf-shell', ref: shellRef },
        /* Floating header command bar */
        React.createElement(
          'div',
          { className: 'cdl-rf-header' },

          /* Left: focus back */
          React.createElement(
            'div',
            { className: 'cdl-rf-header__left' },
            viewMode === 'focus'
              ? React.createElement(
                  'button',
                  {
                    type: 'button',
                    className: 'cdl-rf-hbtn cdl-rf-hbtn--ghost cdl-rf-hbtn--back',
                    onClick: exitFocusMode,
                    'aria-label': getCanvasI18n('backLabel', 'Back'),
                  },
                  renderAddPanelIcon('back')
                )
              : null
          ),

          React.createElement(
            'div',
            { className: 'cdl-rf-header__centre' },
            showContextHeaderActions
              ? React.createElement(
                  'div',
                  { className: 'cdl-rf-header__cluster cdl-rf-header__cluster--context' },
                  React.createElement(
                    'button',
                    {
                      type: 'button',
                      className: 'cdl-rf-hbtn cdl-rf-hbtn--ghost',
                      onClick: openAddPanel,
                    },
                    getCanvasI18n('addNodeTitle', 'Add Node')
                  ),
                  contextHeaderNode
                    ? React.createElement(
                        'button',
                        {
                          type: 'button',
                          className: 'cdl-rf-hbtn' + (isInspectorOpen ? ' cdl-rf-hbtn--details-active' : ' cdl-rf-hbtn--ghost'),
                          onClick: function () { toggleInspector(); },
                        },
                        getCanvasI18n('detailsLabel', 'Details')
                      )
                    : null
                )
              : (overviewCategoryNavItems.length
                  ? React.createElement(
                      'div',
                      {
                        className: 'cdl-rf-category-select-wrap',
                        onBlur: function (event) {
                          var currentTarget = event.currentTarget;
                          window.setTimeout(function () {
                            if (currentTarget && !currentTarget.contains(document.activeElement)) {
                              setIsCategoryMenuOpen(false);
                            }
                          }, 0);
                        },
                      },
                      React.createElement(
                        'button',
                        {
                          type: 'button',
                          className: 'cdl-rf-category-select-trigger placeholder' + (isCategoryMenuOpen ? ' open' : ''),
                          role: 'combobox',
                          'aria-expanded': isCategoryMenuOpen ? 'true' : 'false',
                          'aria-haspopup': 'listbox',
                          onClick: function () { setIsCategoryMenuOpen(!isCategoryMenuOpen); },
                          onKeyDown: function (event) {
                            if (event.key === 'Escape') {
                              setIsCategoryMenuOpen(false);
                            }
                          },
                          'aria-label': getCanvasI18n('categoryNavLabel', 'Kategoriler'),
                        },
                        React.createElement(
                          'span',
                          { className: 'cdl-rf-category-select-trigger-left' },
                          React.createElement('span', null, getCanvasI18n('categorySelectPlaceholder', 'Kategori sec'))
                        ),
                        React.createElement(
                          'svg',
                          { width: 16, height: 16, viewBox: '0 0 16 16', fill: 'none', 'aria-hidden': 'true' },
                          React.createElement('path', {
                            d: 'M4 6l4 4 4-4',
                            stroke: 'currentColor',
                            strokeWidth: 1.5,
                            strokeLinecap: 'round',
                            strokeLinejoin: 'round',
                          })
                        )
                      ),
                      React.createElement(
                        'div',
                        { className: 'cdl-rf-category-select-dropdown' + (isCategoryMenuOpen ? ' open' : ''), role: 'listbox' },
                        overviewCategoryNavItems.map(function (item, index) {
                          return React.createElement(
                            'button',
                            {
                              key: item.key,
                              type: 'button',
                              className: 'cdl-rf-category-select-option',
                              role: 'option',
                              onClick: function () {
                                focusCategoryKey(item.key, '');
                                setIsCategoryMenuOpen(false);
                              },
                            },
                            React.createElement('span', { className: 'cdl-rf-category-dot cdl-rf-category-dot--' + ((index % 8) + 1) }),
                            React.createElement('span', null, item.label),
                            React.createElement(
                              'svg',
                              { className: 'cdl-rf-category-check-icon', width: 14, height: 14, viewBox: '0 0 14 14', fill: 'none', 'aria-hidden': 'true' },
                              React.createElement('path', {
                                d: 'M2.5 7l3.5 3.5 5.5-6',
                                stroke: 'currentColor',
                                strokeWidth: 1.5,
                                strokeLinecap: 'round',
                                strokeLinejoin: 'round',
                              })
                            )
                          );
                        })
                      )
                    )
                  : null)
          ),

          /* Right: primary actions */
          React.createElement(
            'div',
            { className: 'cdl-rf-header__right' },
            React.createElement(
              'div',
              { className: 'cdl-rf-header__cluster cdl-rf-header__cluster--actions' },
              showFallbackAddButton
                ? React.createElement(
                    'button',
                    {
                      type: 'button',
                      className: 'cdl-rf-hbtn cdl-rf-hbtn--add',
                      onClick: openAddPanel,
                    },
                    getCanvasI18n('addNodeTitle', 'Add Node')
                  )
                : null,
              React.createElement(
                'button',
                {
                  type: 'button',
                  className: 'cdl-rf-hbtn cdl-rf-hbtn--ghost cdl-rf-hbtn--undo',
                  onClick: undo,
                  disabled: isOverviewMode || !canUndo(),
                  title: getCanvasI18n('undoTitle', 'Undo (Ctrl+Z)'),
                  'aria-label': getCanvasI18n('undoTitle', 'Undo (Ctrl+Z)'),
                  'data-history-version': historyVersion,
                },
                React.createElement(
                  'svg',
                  {
                    className: 'cdl-rf-hbtn__icon',
                    width: 18,
                    height: 18,
                    viewBox: '0 0 20 20',
                    fill: 'none',
                    stroke: 'currentColor',
                    strokeWidth: 1.85,
                    strokeLinecap: 'round',
                    strokeLinejoin: 'round',
                    'aria-hidden': 'true',
                  },
                  React.createElement('path', { d: 'M7.25 6.25 3.75 9.75l3.5 3.5' }),
                  React.createElement('path', { d: 'M4.25 9.75h6.9a4.6 4.6 0 0 1 0 9.2H9.5' })
                )
              ),
              React.createElement(
                'button',
                {
                  type: 'button',
                  className: 'cdl-rf-hbtn cdl-rf-hbtn--ghost cdl-rf-hbtn--redo',
                  onClick: redo,
                  disabled: isOverviewMode || !canRedo(),
                  title: getCanvasI18n('redoTitle', 'Redo (Ctrl+Shift+Z)'),
                  'aria-label': getCanvasI18n('redoTitle', 'Redo (Ctrl+Shift+Z)'),
                  'data-history-version': historyVersion,
                },
                React.createElement(
                  'svg',
                  {
                    className: 'cdl-rf-hbtn__icon',
                    width: 18,
                    height: 18,
                    viewBox: '0 0 20 20',
                    fill: 'none',
                    stroke: 'currentColor',
                    strokeWidth: 1.85,
                    strokeLinecap: 'round',
                    strokeLinejoin: 'round',
                    'aria-hidden': 'true',
                  },
                  React.createElement('path', { d: 'm12.75 6.25 3.5 3.5-3.5 3.5' }),
                  React.createElement('path', { d: 'M15.75 9.75h-6.9a4.6 4.6 0 0 0 0 9.2H10.5' })
                )
              ),
              React.createElement(
                'button',
                {
                  type: 'button',
                  className: 'cdl-rf-hbtn cdl-rf-hbtn--save',
                  onClick: persist,
                  disabled: saveState === 'saving',
                },
                saveState === 'saving' ? getCanvasI18n('savingStatus', 'Saving...') : getCanvasI18n('saveAction', 'Save')
              )
            )
          )
        ),

        /* Canvas wrap */
        React.createElement(
          'div',
          {
            className: 'cdl-rf-canvas-wrap' + (isInspectorOpen ? ' cdl-rf-canvas-wrap--has-inspector' : ''),
          },
          React.createElement(
            'div',
            { className: 'cdl-rf-canvas-stage' },
            React.createElement(
              'div',
              { className: 'cdl-rf-canvas', ref: canvasRef },
              React.createElement(
                ReactFlow,
                {
                  nodes: visibleGraph.nodes,
                  edges: visibleGraph.edges,
                  nodeTypes: nodeTypes,
                  edgeTypes: edgeTypes,
                  onNodesChange: onNodesChange,
                  onEdgesChange: onEdgesChange,
                  onConnect: onConnect,
                  onSelectionChange: onSelectionChange,
                  onPaneClick: function () {
                    setSelectedNodeId('');
                    setSelectedEdgeId('');
                    setSelectedGroupKey('');
                  },
                  onNodeClick: function (_event, node) {
                    if (isCategoryGroupNode(node)) {
                      var categoryKey = String(node.data && node.data.categoryKey || '');
                      if (isOverviewMode) {
                        focusCategoryKey(categoryKey, '');
                        return;
                      }
                      setSelectedGroupKey(categoryKey);
                      setSelectedNodeId('');
                      setSelectedEdgeId('');
                      debugLog('group_click', { nodeId: node && node.id ? node.id : '', categoryKey: node && node.data && node.data.categoryKey ? node.data.categoryKey : '' });
                      return;
                    }
                    if (!isEditableCanvasNode(node)) {
                      debugLog('node_click_ignored', { nodeId: node && node.id ? node.id : '', nodeType: node && node.type ? node.type : '' });
                      return;
                    }
                    if (isOverviewMode) {
                      var nodeCategoryKey = getNodeCategoryKey(node, nodes, flowGroups);
                      focusCategoryKey(nodeCategoryKey, node.id);
                      return;
                    }
                    lastClickedNodeIdRef.current = node.id;
                    setSelectedNodeId(node.id);
                    setPinnedInspectorNodeId(node.id);
                    setSelectedEdgeId('');
                    setSelectedGroupKey('');
                    debugLog('node_click', { nodeId: node.id, nodeType: node.type });
                  },
                  onNodeDoubleClick: function (_event, node) {
                    if (!isEditableCanvasNode(node)) {
                      return;
                    }
                    if (isOverviewMode) {
                      var nodeCategoryKey = getNodeCategoryKey(node, nodes, flowGroups);
                      focusCategoryKey(nodeCategoryKey, node.id);
                      return;
                    }
                    focusNodeInViewport(node, 1.35);
                  },
                  onNodeDragStart: function (_event, node) {
                    if (isOverviewMode) {
                      return;
                    }
                    isDraggingNodeRef.current = true;
                    suppressAutoCenterUntilRef.current = Date.now() + 600;
                  },
                  onNodeDragStop: function (_event, node) {
                    if (isOverviewMode) {
                      return;
                    }
                    isDraggingNodeRef.current = false;
                    suppressAutoCenterUntilRef.current = Date.now() + 600;
                  },
                  onMoveEnd: function (_event, viewport) {
                    var z;
                    if (viewport && typeof viewport.zoom !== 'undefined') {
                      z = Number(viewport.zoom || 1);
                    } else if (reactFlow && typeof reactFlow.getZoom === 'function') {
                      z = Number(reactFlow.getZoom() || 1);
                    } else {
                      z = 1;
                    }
                    setCurrentZoom(z);
                    window.CdlCanvasNodeUIZoom = z;
                    var canvasEl = canvasRef.current;
                    if (canvasEl) {
                      canvasEl.classList.toggle('cdl-rf-canvas--zoom-actions', z >= 0.9);
                    }
                  },
                  fitView: false,
                  fitViewOptions: fitViewOptions,
                  translateExtent: translateExtent,
                  minZoom: fitViewOptions.minZoom,
                  maxZoom: FLOW_MAX_ZOOM,
                  zoomOnScroll: isFullscreen,
                  zoomOnPinch: true,
                  panOnScroll: false,
                  preventScrolling: isFullscreen,
                  panOnDrag: true,
                  selectionOnDrag: false,
                  selectNodesOnDrag: false,
                  elementsSelectable: true,
                  nodesDraggable: false,
                  nodesConnectable: !isOverviewMode,
                  onlyRenderVisibleElements: true,
                  elevateNodesOnSelect: false,
                  nodesFocusable: !isOverviewMode,
                  nodeDragThreshold: 4,
                  deleteKeyCode: [],
                  connectionMode: 'loose',
                  defaultEdgeOptions: {
                    type: 'codelaEdge',
                    markerEnd: { type: MarkerType.ArrowClosed },
                  },
                },
                React.createElement(Background, { gap: 20, size: 1 }),
                React.createElement(
                  Controls,
                  { showFitView: false, showInteractive: false, position: 'bottom-left' },
                  React.createElement(
                    ControlButton,
                    {
                      onClick: function () { reactFlow.fitView(fitViewOptions); },
                      title: getCanvasI18n('fitViewLabel', 'Fit View'),
                      'aria-label': getCanvasI18n('fitViewLabel', 'Fit View'),
                      className: 'cdl-rf-control-button cdl-rf-control-button--fit'
                    },
                    renderAddPanelIcon('fit')
                  ),
                  React.createElement(
                    ControlButton,
                    {
                      onClick: toggleFullscreen,
                      title: isFullscreen ? getCanvasI18n('exitFullscreenLabel', 'Exit Full Screen') : getCanvasI18n('fullscreenLabel', 'Full Screen'),
                      'aria-label': isFullscreen ? getCanvasI18n('exitFullscreenLabel', 'Exit Full Screen') : getCanvasI18n('fullscreenLabel', 'Full Screen'),
                      className: 'cdl-rf-control-button cdl-rf-control-button--fullscreen'
                    },
                    renderAddPanelIcon('fullscreen')
                  )
                ),
                React.createElement(MiniMap, { pannable: true, zoomable: true })
              )
            ),

            nodes.length === 0
              ? React.createElement(
                  'div',
                  { className: 'cdl-rf-empty-state' },
                  React.createElement('div', { className: 'cdl-rf-empty-state__icon' }, '\u2b21'),
                  React.createElement('p', { className: 'cdl-rf-empty-state__title' }, getCanvasI18n('canvasEmptyTitle', 'Canvas is empty')),
                  React.createElement('p', { className: 'cdl-rf-empty-state__hint' }, '+ ' + getCanvasI18n('addFirstNodeHint', 'Add your first node with Add Node'))
                )
              : null
          ),
          isAddPanelOpen
            ? React.createElement(
                'div',
                {
                  className: 'cdl-rf-modal-overlay',
                  onClick: function () {
                    closeAddPanel();
                  },
                },
                React.createElement(
                  'div',
                  {
                    className: 'cdl-rf-modal',
                    onClick: function (e) { e.stopPropagation(); },
                  },
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-modal__head' },
                    React.createElement(
                      'div',
                      { className: 'cdl-rf-modal__title-group' },
                      React.createElement(
                        'span',
                        { className: 'cdl-rf-modal__title-icon', 'aria-hidden': 'true' },
                        renderAddPanelIcon('add')
                      ),
                      React.createElement(
                        'div',
                        { className: 'cdl-rf-modal__head-copy' },
                      React.createElement('div', { className: 'cdl-rf-modal__title' }, getCanvasI18n('addNodeTitle', 'Add Node')),
                      React.createElement('div', { className: 'cdl-rf-modal__sub' }, getCanvasI18n('addNodeSubtitle', 'Choose a node type to add to your flow'))
                      )
                    ),
                    React.createElement(
                      'button',
                      {
                        type: 'button',
                        className: 'cdl-rf-modal__close',
                        onClick: function () {
                          closeAddPanel();
                        },
                        'aria-label': getCanvasI18n('close', 'Close'),
                      },
                      renderAddPanelIcon('close')
                    )
                  ),
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-modal__toolbar' },
                    React.createElement(
                      'div',
                      { className: 'cdl-rf-modal__search-wrap' },
                      React.createElement('input', {
                        type: 'search',
                        className: 'cdl-rf-modal__search',
                      placeholder: getCanvasI18n('searchNodesPlaceholder', 'Search nodes...'),
                        value: addPanelQuery,
                        autoFocus: true,
                        onChange: function (event) {
                          setAddPanelQuery(event.target.value || '');
                        },
                      })
                    ),
                    React.createElement(
                      'div',
                      { className: 'cdl-rf-modal__tabs' },
                      [
                        { key: 'all', label: getCanvasI18n('tabRecommended', 'Recommended') },
                        { key: 'core', label: getCanvasI18n('tabCore', 'Core') },
                        { key: 'notifications', label: getCanvasI18n('groupNotifications', 'Notifications') },
                        { key: 'data', label: getCanvasI18n('groupData', 'Data & State') },
                        { key: 'integrations', label: getCanvasI18n('tabIntegrations', 'Integrations') },
                        { key: 'advanced', label: getCanvasI18n('tabAdvanced', 'Advanced') },
                      ].map(function (tab) {
                        return React.createElement(
                          'button',
                          {
                            key: tab.key,
                            type: 'button',
                            className: 'cdl-rf-modal__tab' + (addPanelCategory === tab.key ? ' is-active' : ''),
                            onClick: function () { setAddPanelCategory(tab.key); },
                          },
                          tab.label
                        );
                      })
                    )
                  ),
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-modal__body' },
                    (function () {
                      var query = String(addPanelQuery || '').trim().toLowerCase();
                      var categoryFiltered = addPanelCategory === 'all'
                        ? addPanelItems.filter(function (item) {
                            return recommendedAddPanelTypes.indexOf(String(item.type || '')) !== -1;
                          })
                        : addPanelItems.filter(function (item) {
                            var itemGroup = String(item.groupKey || '');
                            if (addPanelCategory === 'advanced') {
                              return itemGroup === 'advanced' || itemGroup === 'support' || itemGroup === 'timing';
                            }
                            return itemGroup === addPanelCategory;
                          });
                      var finalItems = !query
                        ? categoryFiltered
                        : categoryFiltered.filter(function (item) {
                            return getAddPanelSearchBlob(item).indexOf(query) !== -1;
                          });

                      if (!finalItems.length) {
                        return React.createElement(
                          'div',
                          { className: 'cdl-rf-modal__empty' },
                          getCanvasI18n('noNodesMatchPrefix', 'No nodes match') + ' "' + addPanelQuery + '"'
                        );
                      }

                      if (query || addPanelCategory === 'all') {
                        return React.createElement(
                          'div',
                          { className: 'cdl-rf-modal__grid' },
                          finalItems.map(renderAddPanelButton)
                        );
                      }

                      var groups = groupAddItems(categoryFiltered, { includeOverflow: false });
                      return groups.map(function (group) {
                        return React.createElement(
                          'div',
                          { key: group.key, className: 'cdl-rf-modal__group' },
                          React.createElement(
                            'div',
                            { className: 'cdl-rf-modal__group-title' },
                            group.title,
                            React.createElement('span', { className: 'cdl-rf-modal__group-count' }, String(group.totalCount || group.items.length))
                          ),
                          React.createElement(
                            'div',
                            { className: 'cdl-rf-modal__grid' },
                            group.items.map(renderAddPanelButton),
                            group.overflowItems.map(renderAddPanelButton)
                          )
                        );
                      });
                    })()
                  ),
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-modal__foot' },
                    React.createElement(
                      'div',
                      { className: 'cdl-rf-modal__foot-copy' },
                      React.createElement(
                        'span',
                        { className: 'cdl-rf-modal__foot-meta' },
                        String(addPanelItems.length) + ' ' + getCanvasI18n('nodesAvailableSuffix', 'nodes available')
                      ),
                      React.createElement(
                        'span',
                        { className: 'cdl-rf-modal__foot-plan' },
                        settings.isPro
                          ? getCanvasI18n('proPlanSummary', 'Pro plan active: all webhook nodes are available.')
                          : (function () {
                              var externalAllowance = getExternalWebhookAllowance(nodes);
                              return getCanvasI18n('freeWebhookPlanSummaryPrefix', 'Free plan external webhooks') + ': ' + String(externalAllowance.used) + '/' + String(externalAllowance.limit) + ' ' + getCanvasI18n('freeWebhookUsageLabel', 'used');
                            })()
                      )
                    ),
                    React.createElement(
                      'span',
                      { className: 'cdl-rf-modal__foot-hint' },
                      getCanvasI18n('pressEscToClose', 'Press Esc to close')
                    )
                  )
                )
              )
            : null,

          isInspectorOpen
            ? React.createElement(
                'div',
                {
                  className: 'cdl-rf-modal-overlay',
                  onClick: function () { closeInspector(); },
                },
                React.createElement(
                  'div',
                  {
                    className: 'cdl-rf-modal cdl-rf-modal--details',
                    onClick: function (e) { e.stopPropagation(); },
                  },
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-modal__head' },
                    React.createElement(
                      'div',
                      { className: 'cdl-rf-modal__title-group' },
                      React.createElement(
                        'span',
                        { className: 'cdl-rf-modal__title-icon', 'aria-hidden': 'true' },
                        renderAddPanelIcon(inspectorIdentityIcon || 'edit')
                      ),
                      React.createElement(
                        'div',
                        { className: 'cdl-rf-modal__head-copy' },
                        React.createElement('div', { className: 'cdl-rf-modal__title' }, inspectorBackendNode ? getFriendlyNodeTitle(inspectorBackendNode) : getCanvasI18n('detailsLabel', 'Details')),
                        React.createElement('div', { className: 'cdl-rf-modal__sub' }, getCanvasI18n('detailsModalSubtitle', 'Review and edit the selected node settings'))
                      )
                    ),
                    React.createElement(
                      'button',
                      {
                        type: 'button',
                        className: 'cdl-rf-modal__close',
                        onClick: function () { closeInspector(); },
                        'aria-label': getCanvasI18n('close', 'Close'),
                      },
                      renderAddPanelIcon('close')
                    )
                  ),
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-modal__body cdl-rf-modal__body--details' },
                    renderInspector()
                  )
                )
              )
            : null
        ),

        debugPanelHost && typeof ReactDOM.createPortal === 'function'
          ? ReactDOM.createPortal(
              React.createElement(
                'section',
                { className: 'cdl-rf-debugpanel' + (isDebugPanelOpen ? ' is-open' : ' is-collapsed') },
                React.createElement(
                  'div',
                  { className: 'cdl-rf-debugpanel__head' },
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-debugpanel__titlewrap' },
                    React.createElement('strong', { className: 'cdl-rf-debugpanel__title' }, 'Canvas Debug Console'),
                    React.createElement('span', { className: 'cdl-rf-debugpanel__meta' }, String(debugEntries.length) + ' event * ' + String(debugSnapshots.length) + ' snapshot * ' + String(trackedDebugNodeIds.length) + ' tracked node * focus/group drag/save')
                  ),
                  React.createElement(
                    'div',
                    { className: 'cdl-rf-debugpanel__actions' },
                    React.createElement(
                      'div',
                      { className: 'cdl-rf-debugpanel__tabs' },
                      ['diffs', 'drag', 'tracked', 'snapshots', 'live'].map(function (viewKey) {
                        return React.createElement(
                          'button',
                          {
                            key: viewKey,
                            type: 'button',
                            className: 'cdl-rf-hbtn cdl-rf-debugpanel__btn' + (debugView === viewKey ? ' is-active' : ''),
                            onClick: function () { setDebugView(viewKey); },
                          },
                          getDebugViewLabel(viewKey)
                        );
                      })
                    ),
                    React.createElement('input', {
                      type: 'text',
                      className: 'cdl-rf-debugpanel__filter',
                      placeholder: (debugView === 'live' || debugView === 'drag') ? 'Event ad\u0131 ile filtrele' : (debugView === 'tracked' ? 'Node id ile filtrele' : 'Label ile filtrele'),
                      value: debugFilter,
                      onChange: function (e) { setDebugFilter(String(e && e.target ? e.target.value : '')); },
                    }),
                    React.createElement(
                      'button',
                      {
                        type: 'button',
                        className: 'cdl-rf-hbtn cdl-rf-debugpanel__btn',
                        onClick: function () { setIsDebugPaused(function (prev) { return !prev; }); },
                      },
                      isDebugPaused ? 'Resume' : 'Pause'
                    ),
                    React.createElement(
                      'button',
                      {
                        type: 'button',
                        className: 'cdl-rf-hbtn cdl-rf-debugpanel__btn',
                        onClick: exportDebugCurrentView,
                        title: getDebugViewLabel(debugView) + ' sekmesini indir',
                      },
                      'Export View'
                    ),
                    React.createElement(
                      'button',
                      {
                        type: 'button',
                        className: 'cdl-rf-hbtn cdl-rf-debugpanel__btn',
                        onClick: exportDebugSession,
                        title: 'T\u00fcm debug verisini indir',
                      },
                      'Export All'
                    ),
                    React.createElement(
                      'button',
                      {
                        type: 'button',
                        className: 'cdl-rf-hbtn cdl-rf-debugpanel__btn',
                        onClick: function () {
                          setDebugEntries([]);
                          setDebugSnapshots([]);
                          setTrackedDebugNodeIds([]);
                          debugLastSnapshotSignatureRef.current = '';
                        },
                      },
                      'Clear'
                    ),
                    React.createElement(
                      'button',
                      {
                        type: 'button',
                        className: 'cdl-rf-hbtn cdl-rf-debugpanel__btn',
                        onClick: function () { setIsDebugPanelOpen(function (prev) { return !prev; }); },
                      },
                      isDebugPanelOpen ? 'Hide' : 'Show'
                    )
                  )
                ),
                isDebugPanelOpen
                  ? React.createElement(
                      'div',
                      { className: 'cdl-rf-debugpanel__bodywrap' },
                      React.createElement('div', { className: 'cdl-rf-debugpanel__help' }, getDebugViewHelp(debugView)),
                      React.createElement(
                      'div',
                      { className: 'cdl-rf-debugpanel__body' },
                      (debugView === 'live' || debugView === 'drag')
                        ? (debugEntries.filter(function (entry) {
                            if (debugView === 'drag' && !isDragDebugEvent(entry.type)) {
                              return false;
                            }
                            if (!debugFilter) {
                              return true;
                            }
                            return String(entry.type || '').toLowerCase().indexOf(String(debugFilter).toLowerCase()) !== -1;
                          }).slice().reverse()).map(function (entry) {
                            return React.createElement(
                              'article',
                              { key: entry.id, className: 'cdl-rf-debugpanel__entry cdl-rf-debugpanel__entry--' + String(entry.tone || 'neutral') },
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-debugpanel__entryhead' },
                                React.createElement('span', { className: 'cdl-rf-debugpanel__event' }, entry.type),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__time' }, entry.time)
                              ),
                              entry.summaryItems && entry.summaryItems.length
                                ? React.createElement(
                                    'div',
                                    { className: 'cdl-rf-debugpanel__summary' },
                                    entry.summaryItems.map(function (item, idx) {
                                      return React.createElement('span', { key: entry.id + '_sum_' + idx, className: 'cdl-rf-debugpanel__chip' }, item);
                                    })
                                  )
                                : null,
                              React.createElement(
                                'details',
                                { className: 'cdl-rf-debugpanel__details' },
                                React.createElement('summary', { className: 'cdl-rf-debugpanel__detailsbtn' }, 'Detay JSON'),
                                React.createElement('pre', { className: 'cdl-rf-debugpanel__payload' }, entry.payloadText)
                              )
                            );
                          })
                        : null,
                      debugView === 'tracked'
                        ? (buildTrackedNodeTimeline(trackedDebugNodeIds, debugSnapshots).filter(function (report) {
                            if (!debugFilter) return true;
                            return String(report.id || '').toLowerCase().indexOf(String(debugFilter).toLowerCase()) !== -1;
                          }).slice().reverse()).map(function (report) {
                            return React.createElement(
                              'article',
                              { key: report.id, className: 'cdl-rf-debugpanel__entry' },
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-debugpanel__entryhead' },
                                React.createElement('span', { className: 'cdl-rf-debugpanel__event' }, report.id),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__time' }, report.isPresentInLatest ? 'present' : 'missing')
                              ),
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-debugpanel__summary' },
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'First: ' + String(report.firstPresentLabel || '-')),

                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Last: ' + String(report.lastPresentLabel || '-')),

                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Missing transitions: ' + String((report.missingTransitions || []).length)),
                                (function () {
                                  var latest = Array.isArray(report.timeline) && report.timeline.length ? report.timeline[report.timeline.length - 1] : null;
                                  if (!latest || !latest.layerPresence) {
                                    return null;
                                  }
                                  return Object.keys(latest.layerPresence).map(function (layerName) {
                                    return React.createElement('span', { key: report.id + '_' + layerName, className: 'cdl-rf-debugpanel__chip' }, String(layerName) + ': ' + (latest.layerPresence[layerName] ? 'yes' : 'no'));
                                  });
                                })()
                              ),
                              React.createElement('pre', { className: 'cdl-rf-debugpanel__payload' }, report.payloadText)
                            );
                          })
                        : null,
                      debugView === 'snapshots'
                        ? (debugSnapshots.filter(function (snapshot) {
                            if (!debugFilter) return true;
                            return String(snapshot.label || '').toLowerCase().indexOf(String(debugFilter).toLowerCase()) !== -1;
                          }).slice().reverse()).map(function (snapshot) {
                            return React.createElement(
                              'article',
                              { key: snapshot.id, className: 'cdl-rf-debugpanel__entry' },
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-debugpanel__entryhead' },
                                React.createElement('span', { className: 'cdl-rf-debugpanel__event' }, snapshot.label),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__time' }, snapshot.time)
                              ),
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-debugpanel__summary' },
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Nodes: ' + String(snapshot.nodeCount)),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Edges: ' + String(snapshot.edgeCount)),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Groups: ' + String(snapshot.groupCount)),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Hidden: ' + String(snapshot.hiddenNodeCount))
                              ),
                              React.createElement('pre', { className: 'cdl-rf-debugpanel__payload' }, snapshot.payloadText)
                            );
                          })
                        : null,
                      debugView === 'diffs'
                        ? (debugSnapshots.map(function (snapshot, idx) {
                            if (idx === 0) return null;
                            return computeDebugSnapshotDiff(debugSnapshots[idx - 1], snapshot);
                          }).filter(Boolean).filter(function (diff) {
                            if (!debugFilter) return true;
                            var haystack = [diff.fromLabel || '', diff.toLabel || '', (diff.addedNodes || []).join(' '), (diff.removedNodes || []).join(' ')].join(' ').toLowerCase();
                            return haystack.indexOf(String(debugFilter).toLowerCase()) !== -1;
                          }).slice().reverse()).map(function (diff) {
                            return React.createElement(
                              'article',
                              { key: diff.id, className: 'cdl-rf-debugpanel__entry' },
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-debugpanel__entryhead' },
                                React.createElement('span', { className: 'cdl-rf-debugpanel__event' }, diff.fromLabel + ' -> ' + diff.toLabel),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__time' }, diff.toTime)
                              ),
                              React.createElement(
                                'div',
                                { className: 'cdl-rf-debugpanel__summary' },
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Delta Nodes: ' + String(diff.nodeCountDelta)),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Delta Edges: ' + String(diff.edgeCountDelta)),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Added: ' + String(diff.addedNodes.length)),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Removed: ' + String(diff.removedNodes.length)),
                                React.createElement('span', { className: 'cdl-rf-debugpanel__chip' }, 'Moved: ' + String(diff.movedNodes.length))
                              ),
                              React.createElement('pre', { className: 'cdl-rf-debugpanel__payload' }, safeDebugStringify({
                                addedNodes: diff.addedNodes,
                                removedNodes: diff.removedNodes,
                                trackedAddedNodes: diff.addedNodes.filter(function (id) { return trackedDebugNodeIds.indexOf(id) !== -1; }),
                                trackedRemovedNodes: diff.removedNodes.filter(function (id) { return trackedDebugNodeIds.indexOf(id) !== -1; }),
                                addedEdges: diff.addedEdges,
                                removedEdges: diff.removedEdges,
                                parentChanged: diff.parentChanged,
                                movedNodes: diff.movedNodes,
                                hiddenChanged: diff.hiddenChanged,
                              }))
                            );
                          })
                        : null
                    )
                  )
                  : null
              ),
              debugPanelHost
            )
          : null,

        React.createElement(
          'div',
          { className: 'cdl-rf-footer' },
          React.createElement(
            'div',
            { className: 'cdl-rf-footer__left' },
            React.createElement('strong', { className: 'cdl-rf-footer__title' }, getCanvasI18n('resetCanvasAction', 'Reset Canvas')),
            React.createElement('span', { className: 'cdl-rf-footer__hint' }, getCanvasI18n('resetCanvasDescription', 'Clears saved canvas layout and connections, then rebuilds the default canvas.'))
          ),
          React.createElement(
            'div',
            { className: 'cdl-rf-footer__right' },
            React.createElement(
              'button',
              {
                type: 'button',
                className: 'cdl-rf-hbtn cdl-rf-hbtn--danger',
                onClick: resetCanvas,
                disabled: isResettingCanvas,
              },
                isResettingCanvas ? getCanvasI18n('resettingStatus', 'Resetting...') : getCanvasI18n('resetCanvasAction', 'Reset Canvas')
            )
          )
        )
      );
    }

    function Root() {
      return React.createElement(
        ReactFlowProvider,
        null,
        React.createElement(App, null)
      );
    }

    try {
      if (typeof ReactDOM.createRoot === 'function') {
        ReactDOM.createRoot(root).render(React.createElement(Root, null));
      } else if (typeof ReactDOM.render === 'function') {
        ReactDOM.render(React.createElement(Root, null), root);
      } else if (window.wp && window.wp.element && typeof window.wp.element.render === 'function') {
        window.wp.element.render(React.createElement(Root, null), root);
      }
    } catch (error) {
      root.innerHTML = '<div style="padding:16px;color:#b91c1c;background:#fef2f2;border:1px solid #fecaca;border-radius:12px;">' + getCanvasI18n('reactFlowBootFailed', 'React Flow canvas failed to boot:') + ' ' + String(error && error.message ? error.message : error) + '</div>';
      if (window.console && typeof window.console.error === 'function') {
        window.console.error('Codela React Flow boot failed', error);
      }
    }
  }

  window.CdlFlowReactApp = {
    boot: boot,
  };
})(window);
