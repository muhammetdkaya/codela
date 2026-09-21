(function (window) {
  'use strict';

  function getAccentClass(accent) {
    return 'cdl-rf-node--' + (accent || 'custom');
  }

  function getCanvasI18n(key, fallback) {
    var dict = window.CodelaCommerceToolkitCanvas && window.CodelaCommerceToolkitCanvas.i18n ? window.CodelaCommerceToolkitCanvas.i18n : null;
    var value = dict && Object.prototype.hasOwnProperty.call(dict, key) ? dict[key] : null;
    return typeof value === 'string' && value !== '' ? value : fallback;
  }

  function humanizeKey(key) {
    return String(key || '')
      .replace(/[_-]+/g, ' ')
      .replace(/\b\w/g, function (c) { return c.toUpperCase(); });
  }

  function getCanvasCategoryLabel(label) {
    var raw = String(label || '').trim();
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

    return map[normalized] || humanizeKey(raw || getCanvasI18n('categoryLabel', 'Category'));
  }

  function renderSvgPath(pathD, options) {
    var React = window.wp && window.wp.element;
    if (!React) return '';
    options = options || {};
    return React.createElement(
      'svg',
      {
        width: options.width || 26,
        height: options.height || 26,
        viewBox: '0 0 24 24',
        fill: 'none',
        stroke: 'currentColor',
        strokeWidth: options.strokeWidth || 1.9,
        strokeLinecap: 'round',
        strokeLinejoin: 'round',
        'aria-hidden': 'true',
        style: { display: 'block' }
      },
      React.createElement('path', { d: pathD })
    );
  }

  function renderWhatsAppIcon() {
    var React = window.wp && window.wp.element;
    if (!React) return '';
    return React.createElement(
      'svg',
      {
        width: 28,
        height: 28,
        viewBox: '0 0 24 24',
        fill: 'none',
        stroke: 'currentColor',
        strokeWidth: 1.9,
        strokeLinecap: 'round',
        strokeLinejoin: 'round',
        'aria-hidden': 'true',
        style: { display: 'block' }
      },
      React.createElement('path', { d: 'M20 11.5c0 4.7-3.8 8.5-8.5 8.5-1.5 0-3-.4-4.2-1.1L4 20l1.2-3.1A8.4 8.4 0 0 1 3 11.5 8.5 8.5 0 1 1 20 11.5z' }),
      React.createElement('path', { d: 'M9.3 8.9c.2-.4.5-.4.8-.3.2 0 .5.4.8 1 .2.5.3.9.2 1.1-.1.2-.3.4-.6.6-.2.2-.2.3-.1.5.5 1 1.3 1.8 2.3 2.3.2.1.3.1.5-.1.2-.2.4-.5.5-.7.2-.2.4-.2.7-.1.4.2 1 .5 1.3.7.3.2.4.4.4.7 0 .6-.4 1.2-1 1.5-.6.3-1.3.3-2 .1-1.1-.4-2-.9-2.8-1.7-.7-.7-1.3-1.5-1.7-2.5-.3-.6-.3-1.3 0-1.9.3-.6.5-.9.7-1.2z' })
    );
  }

  function renderCompactIcon(key) {
    switch (String(key || '')) {
      case 'plus':
        return renderSvgPath('M12 6v12 M6 12h12', { width: 14, height: 14, strokeWidth: 2.1 });
      case 'details':
        return renderSvgPath('M12 7h.01 M10 11h4 M10 15h4 M7 5h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z', { width: 14, height: 14, strokeWidth: 1.8 });
      default:
        return renderSvgPath('M12 6v12 M6 12h12', { width: 14, height: 14, strokeWidth: 2.1 });
    }
  }

  function getNodeIcon(meta, backendNode) {
    var type = String((backendNode && backendNode.type) || '').toLowerCase();
    var channel = String((backendNode && backendNode.channel) || '').toLowerCase();

    if (type === 'trigger') {
      return renderSvgPath('M12 3v4m0 10v4m9-9h-4M7 12H3m15.36 6.36-2.83-2.83M9.47 9.47 6.64 6.64m11.72 0-2.83 2.83M9.47 14.53l-2.83 2.83');
    }

    if (type === 'filter') {
      return renderSvgPath('M4 5h16l-6 7v5l-4 2v-7L4 5z');
    }

    if (type === 'condition') {
      return renderSvgPath('M12 3 21 12 12 21 3 12 12 3z M8 12h8');
    }

    if (type === 'action_internal') {
      if (channel === 'email') {
        return renderSvgPath('M4 7h16v10H4z M4 8l8 6 8-6');
      }
      if (channel === 'sms') {
        return renderSvgPath('M6 6h12v9H9l-4 3v-3H6z');
      }
      if (channel === 'whatsapp') {
        return renderWhatsAppIcon();
      }
      if (channel === 'note') {
        return renderSvgPath('M7 4h8l4 4v12H7z M15 4v4h4 M10 12h4 M10 16h4');
      }
      return renderSvgPath('M12 6v12M6 12h12');
    }

    if (type === 'action_external') {
      return renderSvgPath('M8 16 16 8 M10 8h6v6');
    }

    if (type === 'action_state_generic') {
      return renderSvgPath('M12 3a9 9 0 1 0 0 18 M12 3a9 9 0 0 1 0 18');
    }
    if (type === 'action_order_cart_status_generic') {
      return renderSvgPath('M12 6a6 6 0 1 0 0 12a6 6 0 0 0 0-12 M12 10v4');
    }
    if (type === 'action_ticket_status_generic') {
      return renderSvgPath('M4 9a2 2 0 0 0 0 6v1h16v-1a2 2 0 0 0 0-6V8H4v1 M12 8v8');
    }
    if (type === 'action_meta_generic') {
      return renderSvgPath('M4 7h6l2 2h8v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7z M4 11h16');
    }
    return renderSvgPath('M12 7v10 M7 12h10');
  }

  function isFalseLike(value) {
    return value === 0 || value === '0' || value === false || value === 'false';
  }

  function getNodeTypeIcon(meta, backendNode) {
    var type = backendNode && backendNode.type ? String(backendNode.type) : '';
    if (type === 'condition') return '?';
    if (type === 'trigger') return '⚡';
    if (type === 'filter') return '⎇';
    if (type === 'action_internal') return '➜';
    if (type === 'action_external') return '↗';
    return '•';
  }


  function hasConfigIssue(backendNode) {
    if (!backendNode || !backendNode.type) return false;
    if (backendNode.type === 'trigger') {
      return !backendNode.event;
    }
    if (backendNode.type === 'filter') {
      if (backendNode.kind === 'status_transition') {
        return !backendNode.from_status && !backendNode.to_status;
      }
      return !backendNode.field_path || !backendNode.operator || backendNode.comparison_value === '' || typeof backendNode.comparison_value === 'undefined';
    }
    if (backendNode.type === 'condition') {
      var conditionOperator = String(backendNode.operator || '');
      return !backendNode.field_path || !backendNode.operator || (conditionOperator !== 'exists' && conditionOperator !== 'not_exists' && (backendNode.comparison_value === '' || typeof backendNode.comparison_value === 'undefined'));
    }
    if (backendNode.type === 'action_internal') {
      var channel = String(backendNode.channel || '').toLowerCase();
      if (!channel) return true;
      if (channel === 'email') {
        return !backendNode.subject && !backendNode.message && !backendNode.template_key;
      }
      return !backendNode.message && !backendNode.template_key;
    }
    if (backendNode.type === 'action_external') {
      return !backendNode.url;
    }
    return false;
  }

  // Alıcı rozeti: action_internal için müşteri/yönetici
  function getRecipientBadge(backendNode) {
    if (!backendNode || backendNode.type !== 'action_internal') return null;
    var r = String(backendNode.recipient_type || '').toLowerCase();
    if (r === 'customer') return { label: getCanvasI18n('customerLabel', 'Customer'), title: getCanvasI18n('customerLabel', 'Customer'), type: 'customer', cls: 'cdl-rf-node__recipient--customer' };
    if (r === 'admin')    return { label: getCanvasI18n('adminLabel', 'Admin'), title: getCanvasI18n('adminLabel', 'Admin'),    type: 'admin',    cls: 'cdl-rf-node__recipient--admin' };
    return null;
  }

  // ── Ana node bileşeni ────────────────────────────────────────────────────
  function CodelaNode(props) {
    var React = window.wp.element;
    var ReactFlow = window.ReactFlow;
    var Handle = ReactFlow.Handle;
    var Position = ReactFlow.Position;
    var data = props.data || {};
    var backendNode = data.backendNode || {};
    var meta = data.meta || {};
    var kind = meta.kind || 'action';
    var isLocked = !!backendNode.locked;
    var isDisabled = isFalseLike(backendNode.enabled) || isFalseLike(backendNode.is_enabled);
    var isProtected = isLocked || isDisabled;
    // Settings kaynaklı koruma: availability_source==='settings', system_managed,
    // veya geriye uyumluluk için settings/seed/native kaynaklı trigger-filter-action node'ları.
    var srcVal = String(backendNode.source || '').toLowerCase();
    var typeVal = String(backendNode.type || '').toLowerCase();
    var isSystemManaged = !!backendNode.system_managed
      || String(backendNode.availability_source || '') === 'settings'
      || (typeVal === 'trigger' && /^trigger_/.test(String(backendNode.id || props.id || '')))
      || ((typeVal === 'trigger' || typeVal === 'filter' || typeVal === 'action_internal') && srcVal !== '' && srcVal !== 'canvas');
    var isSettingsDisabled = !!backendNode.locked_by_settings
      || (isSystemManaged && isFalseLike(backendNode.enabled));

    var className = 'cdl-rf-node ' + getAccentClass(meta.accent)
      + (props.selected ? ' is-selected' : '')
      + (isDisabled ? ' is-disabled' : '')
      + (isLocked ? ' is-locked' : '')
      + (isProtected ? ' is-protected' : '')
      + (isSettingsDisabled ? ' is-settings-disabled' : '')
      + (isSystemManaged ? ' is-system-managed' : '');
    var handles = [];
    var label = data.title || backendNode.label || backendNode.type || getCanvasI18n('genericNodeLabel', 'Node');
    var shortLabel = label.length > 28 ? label.slice(0, 27) + '…' : label;
    var subtitle = data.subtitle || backendNode.event || backendNode.type || '';
    var issueDetected = hasConfigIssue(backendNode);
    var tooltip = label + (subtitle ? ' — ' + subtitle : '')
      + (isLocked ? ' [' + getCanvasI18n('systemTag', 'System') + ']' : '')
      + (isDisabled ? ' [' + getCanvasI18n('statusPassive', 'Passive') + ']' : '')
      + (isSettingsDisabled ? ' [' + getCanvasI18n('settingsDisabledTag', 'Settings: Disabled') + ']' : '')
      + (issueDetected ? ' [' + getCanvasI18n('missingConfigurationTitle', 'Missing configuration') + ']' : '');
    var icon = getNodeIcon(meta, backendNode);
    var recipientBadge = getRecipientBadge(backendNode);
    var uiZoom = Number(data.uiZoom || window.CdlCanvasNodeUIZoom || 0);
    var isWaitLikeNode = kind === 'delay' || kind === 'wait' || typeVal === 'delay' || typeVal === 'action_wait';
    var canQuickAdd = kind === 'trigger' || kind === 'filter' || kind === 'condition' || isWaitLikeNode;
    var showQuickActions = uiZoom >= 0.9 && !isProtected && typeof data.onQuickDetails === 'function'
      && (typeof data.onQuickAdd === 'function' ? true : false);

    // Recipient SVG icon — box içinde köşe ikonu (React burada mevcut)
    function renderRecipientCorner(badge) {
      if (!badge) return null;
      var iconEl;
      if (badge.type === 'customer') {
        // Kişi silüeti
        iconEl = React.createElement(
          'svg', { width: '10', height: '10', viewBox: '0 0 16 16', fill: 'currentColor', 'aria-hidden': 'true', style: { display: 'block' } },
          React.createElement('path', { d: 'M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6zm6 7a6 6 0 1 0-12 0h12z' })
        );
      } else if (badge.type === 'admin') {
        // Kalkan
        iconEl = React.createElement(
          'svg', { width: '10', height: '10', viewBox: '0 0 16 16', fill: 'currentColor', 'aria-hidden': 'true', style: { display: 'block' } },
          React.createElement('path', { d: 'M8 1 2 4v4c0 3.3 2.5 6.4 6 7.4C11.5 14.4 14 11.3 14 8V4L8 1z' })
        );
      } else {
        return null;
      }
      return React.createElement(
        'span',
        { className: 'cdl-rf-node__recipient ' + badge.cls, title: badge.title, 'aria-label': badge.label },
        iconEl
      );
    }

    function pushHandle(type, id, position, extraClass) {
      handles.push(React.createElement(Handle, {
        key: id,
        type: type,
        id: id,
        position: position,
        className: 'cdl-rf-handle' + (extraClass || ''),
        isConnectable: !isProtected,
      }));
    }

    if (kind === 'trigger') {
      pushHandle('source', 'out', Position.Right);
      className += ' cdl-rf-node--io-trigger';
    } else if (kind === 'filter') {
      pushHandle('target', 'in', Position.Left);
      pushHandle('source', 'out', Position.Right);
      className += ' cdl-rf-node--io-filter';
    } else if (kind === 'condition') {
      pushHandle('target', 'in', Position.Left);
      pushHandle('source', 'output-true', Position.Right, ' cdl-rf-handle--true');
      pushHandle('source', 'output-false', Position.Right, ' cdl-rf-handle--false');
      className += ' cdl-rf-node--io-condition';
    } else if (isWaitLikeNode) {
      pushHandle('target', 'in', Position.Left);
      pushHandle('source', 'out', Position.Right);
      className += ' cdl-rf-node--io-action';
    } else {
      pushHandle('target', 'in', Position.Left);
      className += ' cdl-rf-node--io-action';
    }

    return React.createElement(
      'div',
      {
        className: className,
        title: tooltip,
        'aria-label': tooltip,
        onDoubleClick: function (event) {
          event.preventDefault();
        }
      },
      handles,
      React.createElement(
        'div',
        { className: 'cdl-rf-node__box cdl-rf-node__drag' },
        React.createElement('div', { className: 'cdl-rf-node__icon', 'aria-hidden': 'true' }, icon),
        showQuickActions
          ? React.createElement(
              'div',
              { className: 'cdl-rf-node__actions nodrag nopan' },
              React.createElement(
                'button',
                {
                  type: 'button',
                  className: 'cdl-rf-node__action-btn nodrag nopan',
                  title: getCanvasI18n('detailsLabel', 'Details'),
                  'aria-label': getCanvasI18n('detailsLabel', 'Details'),
                  onClick: function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    data.onQuickDetails(props.id);
                  }
                },
                renderCompactIcon('details')
              ),
              canQuickAdd
                ? React.createElement(
                    'button',
                    {
                      type: 'button',
                      className: 'cdl-rf-node__action-btn nodrag nopan',
                      title: getCanvasI18n('addNodeTitle', 'Add Node'),
                      'aria-label': getCanvasI18n('addNodeTitle', 'Add Node'),
                      onClick: function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        data.onQuickAdd(props.id);
                      }
                    },
                    renderCompactIcon('plus')
                  )
                : null
            )
          : null,
        isLocked ? React.createElement('span', { className: 'cdl-rf-node__lock', 'aria-hidden': 'true' }, '🔒') : null,
        renderRecipientCorner(recipientBadge)
      ),
      React.createElement('div', { className: 'cdl-rf-node__label cdl-rf-node__drag', title: label }, shortLabel)
    );
  }

  // ── Edge bileşeni ────────────────────────────────────────────────────────
  function CodelaEdge(props) {
    var React = window.wp.element;
    var ReactFlow = window.ReactFlow;
    var BaseEdge = ReactFlow.BaseEdge;
    var EdgeLabelRenderer = ReactFlow.EdgeLabelRenderer;
    var getBezierPath = ReactFlow.getBezierPath;
    var useState = React.useState;
    var edgePath = getBezierPath(props);
    var path = edgePath[0];
    var labelX = edgePath[1];
    var labelY = edgePath[2];
    var isTargetLocked = props.data && props.data.targetLocked;
    var isSettingsManaged = props.data && (props.data.lockedBySettings || props.data.systemManaged);
    var isSelectedFlow = props.data && props.data.selectedFlow;
    var sourceHandle = String(props.sourceHandle || (props.data && props.data.sourceHandle) || '');
    var branchLabel = props.data && props.data.branchLabel ? String(props.data.branchLabel) : '';
    var hoverState = useState(false);
    var isHovered = hoverState[0];
    var setIsHovered = hoverState[1];
    var edgePathClass = [
      'cdl-rf-edge',
      isSettingsManaged ? 'cdl-rf-edge--settings-disabled' : '',
      isSelectedFlow ? 'cdl-rf-edge--selected-flow-path' : '',
      sourceHandle === 'output-true' ? 'cdl-rf-edge--branch-true' : '',
      sourceHandle === 'output-false' ? 'cdl-rf-edge--branch-false' : ''
    ].join(' ').trim();
    var canInsert = !isTargetLocked && !isSettingsManaged;
    var insertVisible = canInsert && (isHovered || props.selected);

    return React.createElement(
      React.Fragment,
      null,
      React.createElement('path', {
        d: path,
        fill: 'none',
        strokeOpacity: 0,
        strokeWidth: 20,
        className: 'cdl-rf-edge__hit-area',
        onMouseEnter: function () { setIsHovered(true); },
        onMouseLeave: function () { setIsHovered(false); },
      }),
      React.createElement(BaseEdge, { id: props.id, path: path, className: edgePathClass }),
      branchLabel
        ? React.createElement(
            EdgeLabelRenderer,
            null,
            React.createElement(
              'span',
              {
                className: 'cdl-rf-edge-branch-label ' + (sourceHandle === 'output-false' ? 'is-false' : 'is-true'),
                style: {
                  position: 'absolute',
                  transform: 'translate(-50%,-50%) translate(' + labelX + 'px,' + (labelY - 22) + 'px)',
                  pointerEvents: 'none',
                },
              },
              branchLabel
            )
          )
        : null,
      canInsert
        ? React.createElement(
            EdgeLabelRenderer,
            null,
            React.createElement(
              'button',
              {
                type: 'button',
                className: 'cdl-rf-edge-insert nodrag nopan' + (props.selected ? ' is-selected' : ''),
                style: {
                  position: 'absolute',
                  transform: 'translate(-50%,-50%) translate(' + labelX + 'px,' + labelY + 'px)',
                  pointerEvents: insertVisible ? 'all' : 'none',
                  opacity: insertVisible ? 1 : 0,
                },
                onMouseEnter: function () { setIsHovered(true); },
                onMouseLeave: function () { setIsHovered(false); },
                onClick: function (e) {
                  e.preventDefault();
                  e.stopPropagation();
                  if (props.data && typeof props.data.onInsertNode === 'function') {
                    props.data.onInsertNode(props.id);
                  }
                },
                title: getCanvasI18n('insertNodeTitle', 'Insert node'),
                'aria-label': getCanvasI18n('insertNodeTitle', 'Insert node'),
              },
              '+'
            )
          )
        : null,
      props.selected && !isTargetLocked
        ? React.createElement(
            EdgeLabelRenderer,
            null,
            React.createElement(
              'button',
              {
                type: 'button',
                className: 'cdl-rf-edge-delete nodrag nopan',
                style: {
                  position: 'absolute',
                  transform: 'translate(-50%,-50%) translate(' + (labelX + 30) + 'px,' + labelY + 'px)',
                  pointerEvents: 'all',
                  zIndex: 1000,
                },
                onClick: function (e) {
                  e.preventDefault();
                  e.stopPropagation();
                  if (props.data && typeof props.data.onDelete === 'function') {
                    props.data.onDelete(props.id);
                  }
                },
              },
              '×'
            )
          )
        : null
    );
  }

  // ── Kategori etiket düğümü (legacy) ──────────────────────────────────────
  function CdlCategoryLabel(props) {
    var React = window.wp.element;
    var data = props.data || {};
    var label = getCanvasCategoryLabel(data.label || getCanvasI18n('categoryLabel', 'Category'));
    return React.createElement(
      'div',
      { className: 'cdl-rf-category-label' },
      React.createElement('span', { className: 'cdl-rf-category-label__text' }, label)
    );
  }

  // ── Kategori başlığı (büyük, sütunun tepesinde) ──────────────────────────

  // ── Sütunlar arası dikey ayrım çizgisi ───────────────────────────────────

  function CdlCategoryGroup(props) {
    var React = window.wp.element;
    var data = props.data || {};
    var label = getCanvasCategoryLabel(data.label || getCanvasI18n('categoryLabel', 'Category'));
    var idx = typeof data.categoryIndex === 'number' ? data.categoryIndex : 0;
    var groupCount = Math.max(0, Number(data.groupCount || 0));
    var nodeCount = Math.max(0, Number(data.nodeCount || 0));
    var className = 'cdl-rf-cat-group cdl-rf-cat-group--idx-' + (idx % 6) + (data.isLastColumn ? ' is-last-column' : '');
    var nodeWord = getCanvasI18n('nodeWord', 'node');
    var nodesWord = getCanvasI18n('nodesWord', 'nodes');
    var groupWord = getCanvasI18n('groupSingular', 'group');
    var groupsWord = getCanvasI18n('groupPlural', 'groups');
    return React.createElement(
      'div',
      { className: className },
      React.createElement(
        'div',
        { className: 'cdl-rf-cat-group__header' },
        React.createElement(
          'div',
          { className: 'cdl-rf-cat-group__copy' },
          React.createElement('span', { className: 'cdl-rf-cat-group__label' }, label),
          React.createElement(
            'span',
            { className: 'cdl-rf-cat-group__meta' },
            groupCount + ' ' + (groupCount === 1 ? groupWord : groupsWord) + ' · ' + nodeCount + ' ' + (nodeCount === 1 ? nodeWord : nodesWord)
          )
        )
      )
    );
  }

  window.CdlFlowReactNodes = {
    nodeTypes: {
      codelaNode: CodelaNode,
      group: CdlCategoryGroup,
      cdlCategoryLabel: CdlCategoryLabel,
      cdlCategoryGroup: CdlCategoryGroup,
    },
    edgeTypes: { codelaEdge: CodelaEdge },
  };
})(window);
