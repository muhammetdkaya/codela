(function (window) {
  'use strict';

  function getCanvasI18n(key, fallback) {
    var dict = window.CodelaCommerceToolkitCanvas && window.CodelaCommerceToolkitCanvas.i18n ? window.CodelaCommerceToolkitCanvas.i18n : null;
    var value = dict && Object.prototype.hasOwnProperty.call(dict, key) ? dict[key] : null;
    return typeof value === 'string' && value !== '' ? value : fallback;
  }

  function parseJsonScript(id, fallback) {
    const el = document.getElementById(id);
    if (!el) {
      return fallback;
    }
    try {
      return JSON.parse(el.textContent || el.innerText || 'null') || fallback;
    } catch (error) {
      return fallback;
    }
  }

  function clone(value) {
    return JSON.parse(JSON.stringify(value));
  }

  function isGenericMetaSourceType(type) {
    return type === 'action_order_meta' || type === 'action_order_meta_delete' || type === 'action_customer_meta' || type === 'action_customer_meta_delete';
  }

  function normalizeMetaNodeToGeneric(node) {
    if (!node || !isGenericMetaSourceType(String(node.type || ''))) {
      return node;
    }
    const normalized = clone(node);
    normalized.type = 'action_meta_generic';
    normalized.meta_scope = /customer/.test(String(node.type || '')) ? 'customer' : 'order';
    normalized.meta_operation = /_delete$/.test(String(node.type || '')) ? 'remove' : 'set';
    return normalized;
  }

  function denormalizeGenericMetaNode(node) {
    if (!node || String(node.type || '') !== 'action_meta_generic') {
      return node;
    }
    const scope = String(node.meta_scope || 'order').toLowerCase() === 'customer' ? 'customer' : 'order';
    const operation = String(node.meta_operation || 'set').toLowerCase() === 'remove' ? 'remove' : 'set';
    const denormalized = clone(node);
    denormalized.type = scope === 'customer'
      ? (operation === 'remove' ? 'action_customer_meta_delete' : 'action_customer_meta')
      : (operation === 'remove' ? 'action_order_meta_delete' : 'action_order_meta');
    delete denormalized.meta_scope;
    delete denormalized.meta_operation;
    return denormalized;
  }


  function isGenericStateSourceType(type, customActionsByType) {
    if (!type || !customActionsByType || !customActionsByType[type]) {
      return false;
    }
    var definition = customActionsByType[type] || null;
    if (!definition || !Array.isArray(definition.fields)) {
      return false;
    }
    return definition.fields.some(function (field) {
      return field && field.key === 'target_state';
    });
  }

  function normalizeStateNodeToGeneric(node, customActionsByType) {
    if (!node || !isGenericStateSourceType(String(node.type || ''), customActionsByType)) {
      return node;
    }
    if (String(node.type || '') === 'action_state_generic') {
      return node;
    }
    const normalized = clone(node);
    normalized.type = 'action_state_generic';
    normalized.state_variant = String(node.type || '');
    return normalized;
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

  function isTargetStatusActionDefinition(definition) {
    return !!(definition && Array.isArray(definition.fields) && definition.fields.some(function (field) {
      return field && field.key === 'target_status';
    }));
  }

  function isTicketStatusSourceType(type, customActionsByType) {
    if (!type || !customActionsByType || !customActionsByType[type]) {
      return false;
    }
    var definition = customActionsByType[type] || null;
    if (!isTargetStatusActionDefinition(definition)) {
      return false;
    }
    var raw = [type, definition.kind || '', definition.label || '', definition.description || '', definition.event_prefix || ''].join(' ').toLowerCase();
    return /helpdesk|ticket|support/.test(raw);
  }

  function isOrderCartStatusSourceType(type, customActionsByType) {
    if (!type || !customActionsByType || !customActionsByType[type]) {
      return false;
    }
    var definition = customActionsByType[type] || null;
    return isTargetStatusActionDefinition(definition) && !isTicketStatusSourceType(type, customActionsByType);
  }

  function normalizeStatusNodeToGeneric(node, customActionsByType) {
    if (!node) {
      return node;
    }
    var type = String(node.type || '');
    if (type === 'action_order_cart_status_generic' || type === 'action_ticket_status_generic') {
      return node;
    }
    if (isTicketStatusSourceType(type, customActionsByType)) {
      var ticketNormalized = clone(node);
      ticketNormalized.type = 'action_ticket_status_generic';
      ticketNormalized.status_variant = type;
      return ticketNormalized;
    }
    if (isOrderCartStatusSourceType(type, customActionsByType)) {
      var orderNormalized = clone(node);
      orderNormalized.type = 'action_order_cart_status_generic';
      orderNormalized.status_variant = type;
      return orderNormalized;
    }
    return node;
  }

  function denormalizeGenericStatusNode(node, customActionsByType) {
    if (!node) {
      return node;
    }
    var type = String(node.type || '');
    if (type !== 'action_order_cart_status_generic' && type !== 'action_ticket_status_generic') {
      return node;
    }
    var variant = String(node.status_variant || '');
    var denormalized = clone(node);
    denormalized.type = variant || type;
    delete denormalized.status_variant;
    var definition = customActionsByType && customActionsByType[variant] ? customActionsByType[variant] : null;
    if (definition && Array.isArray(definition.fields)) {
      definition.fields.forEach(function (field) {
        if (!field || !field.key) {
          return;
        }
        if (typeof denormalized[field.key] === 'undefined' || denormalized[field.key] === '') {
          if (typeof field.default !== 'undefined') {
            denormalized[field.key] = field.default;
          } else if (field.type === 'checkbox') {
            denormalized[field.key] = 0;
          }
        }
      });
    }
    return denormalized;
  }


  function denormalizeGenericStateNode(node, customActionsByType) {
    if (!node || String(node.type || '') !== 'action_state_generic') {
      return node;
    }
    const variant = String(node.state_variant || '');
    const denormalized = clone(node);
    denormalized.type = variant || 'action_state_generic';
    delete denormalized.state_variant;
    const definition = customActionsByType && customActionsByType[variant] ? customActionsByType[variant] : null;
    if (definition && Array.isArray(definition.fields)) {
      definition.fields.forEach(function (field) {
        if (!field || !field.key) {
          return;
        }
        if (typeof denormalized[field.key] === 'undefined' || denormalized[field.key] === '') {
          if (typeof field.default !== 'undefined') {
            denormalized[field.key] = field.default;
          } else if (field.type === 'checkbox') {
            denormalized[field.key] = 0;
          }
        }
      });
    }
    return denormalized;
  }


  function getNodeMeta(type, customActionsByType) {
    if (type === 'trigger') {
      return { kind: 'trigger', title: getCanvasI18n('nodeTypeTrigger', 'Trigger'), accent: 'trigger' };
    }
    if (type === 'filter') {
      return { kind: 'filter', title: getCanvasI18n('nodeTypeFilter', 'Filter'), accent: 'filter' };
    }
    if (type === 'condition') {
      return { kind: 'condition', title: getCanvasI18n('nodeTypeCondition', 'Condition'), accent: 'condition' };
    }
    if (type === 'action_internal') {
      return { kind: 'action', title: getCanvasI18n('addItemInternalNotificationLabel', 'Internal notification'), accent: 'internal' };
    }
    if (type === 'action_external') {
      return { kind: 'action', title: getCanvasI18n('nodeTypeWebhook', 'Webhook'), accent: 'external' };
    }

    if (type === 'action_meta_generic') {
      return { kind: 'action', title: getCanvasI18n('addItemMetaUpdateLabel', 'Update meta'), accent: 'custom' };
    }
    if (type === 'action_state_generic') {
      return { kind: 'action', title: getCanvasI18n('friendlyChangeModuleState', 'Change module state'), accent: 'custom' };
    }
    if (type === 'action_order_cart_status_generic') {
      return { kind: 'action', title: getCanvasI18n('friendlyChangeOrderCartStatus', 'Update status'), accent: 'custom' };
    }
    if (type === 'action_ticket_status_generic') {
      return { kind: 'action', title: getCanvasI18n('friendlyChangeTicketStatus', 'Change ticket status'), accent: 'custom' };
    }

    const customDefinition = customActionsByType[type] || null;
    if (customDefinition) {
      return {
        kind: 'action',
        title: customDefinition.label || customDefinition.type || type,
        accent: 'custom',
      };
    }

    return { kind: 'action', title: type, accent: 'custom' };
  }

  function humanizeEventKey(value) {
    const raw = String(value || '').trim();
    if (!raw) return '';
    return raw
      .replace(/[._-]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim()
      .replace(/\b\w/g, function (char) { return char.toUpperCase(); });
  }

  function getEventLabel(node, context) {
    const eventKey = String(node && node.event ? node.event : '');
    const events = context && Array.isArray(context.events) ? context.events : [];
    for (let index = 0; index < events.length; index += 1) {
      const item = events[index] || {};
      const nestedEvents = Array.isArray(item.events) ? item.events : null;
      if (nestedEvents) {
        for (let nestedIndex = 0; nestedIndex < nestedEvents.length; nestedIndex += 1) {
          const nested = nestedEvents[nestedIndex] || {};
          if (String(nested.value || nested.key || nested.event || '') === eventKey) {
            const label = String(nested.label || nested.title || nested.value || nested.key || eventKey);
            return /[._-]/.test(label) && label.indexOf(' ') === -1 ? humanizeEventKey(label) : label;
          }
        }
      }
      if (String(item.value || item.event || item.key || '') === eventKey) {
        const label = String(item.label || item.title || item.value || item.key || eventKey);
        return /[._-]/.test(label) && label.indexOf(' ') === -1 ? humanizeEventKey(label) : label;
      }
    }
    return humanizeEventKey(eventKey);
  }

  function humanizeStatus(value) {
    const raw = String(value || '').replace(/^wc-/, '').replace(/[_-]+/g, ' ').trim();
    if (!raw) {
      return 'Herhangi biri';
    }
    return raw.replace(/\b\w/g, function (char) { return char.toUpperCase(); });
  }

  function humanizeOperator(value) {
    switch (String(value || 'eq')) {
      case 'eq': return '=';
      case 'neq': return '≠';
      case 'contains': return getCanvasI18n('comparisonContains', 'Contains');
      case 'not_contains': return getCanvasI18n('comparisonNotContains', 'Does not contain');
      case 'gt': return '>';
      case 'gte': return '>=';
      case 'lt': return '<';
      case 'lte': return '<=';
      case 'exists': return getCanvasI18n('comparisonExists', 'Exists');
      case 'not_exists': return getCanvasI18n('comparisonNotExists', 'Does not exist');
      default: return String(value || 'eq');
    }
  }

  function humanizeChannel(value) {
    switch (String(value || '').toLowerCase()) {
      case 'email': return 'E-posta';
      case 'sms': return 'SMS';
      case 'whatsapp': return 'WhatsApp';
      case 'slack': return 'Slack';
      case 'note': return 'Not';
      default: return value ? String(value) : 'Mesaj';
    }
  }

  function humanizeRecipient(value) {
    switch (String(value || '').toLowerCase()) {
      case 'customer': return getCanvasI18n('customerLabel', 'Customer');
      case 'admin': return getCanvasI18n('adminLabel', 'Admin');
      default: return '';
    }
  }


  function humanize(value) {
    const raw = String(value || '').trim();
    if (!raw) {
      return '';
    }
    return raw
      .replace(/^wc-/, '')
      .replace(/[._-]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim()
      .replace(/\w/g, function (char) { return char.toUpperCase(); });
  }

  function compactText(value, maxLength) {
    const raw = String(value || '').trim();
    const limit = Number(maxLength || 30);
    if (!raw) {
      return '';
    }
    return raw.length > limit ? raw.slice(0, Math.max(0, limit - 1)) + '…' : raw;
  }

  function getCustomActionLabel(type, customActionsByType, fallback) {
    const definition = customActionsByType && customActionsByType[String(type || '')] ? customActionsByType[String(type || '')] : null;
    if (definition && (definition.label || definition.type)) {
      return String(definition.label || definition.type);
    }
    return fallback || '';
  }



  function compactUrlLabel(url) {
    const raw = String(url || '').trim();
    if (!raw) {
      return getCanvasI18n('webhookDispatchSummary', 'Webhook delivery');
    }
    try {
      const parsed = new URL(raw);
      return parsed.hostname || raw;
    } catch (error) {
      return raw.length > 28 ? raw.slice(0, 27) + '…' : raw;
    }
  }

  function buildActionSummary(node, customActionsByType, context) {
    if (node.type === 'trigger') {
      return getEventLabel(node, context) || node.label || getCanvasI18n('flowStartsHereLabel', 'Flow starts here');
    }
    if (node.type === 'filter') {
      if (node.kind === 'status_transition') {
        const fromStatus = humanizeStatus(node.from_status);
        const toStatus = humanizeStatus(node.to_status);
        return 'Durum: ' + fromStatus + ' → ' + toStatus;
      }
      const fieldPath = node.field_path || 'alan';
      const operator = humanizeOperator(node.operator);
      const comparisonValue = node.comparison_value || getCanvasI18n('comparisonValueFallback', 'value');
      return fieldPath + ' ' + operator + ' ' + comparisonValue;
    }
    if (node.type === 'condition') {
      const conditionField = node.field_path || getCanvasI18n('fieldFallback', 'field');
      const conditionOperator = humanizeOperator(node.operator);
      if (String(node.operator || '') === 'exists' || String(node.operator || '') === 'not_exists') {
        return conditionField + ' ' + conditionOperator;
      }
      return conditionField + ' ' + conditionOperator + ' ' + (node.comparison_value || getCanvasI18n('comparisonValueFallback', 'value'));
    }
    if (node.type === 'action_internal') {
      const channel = humanizeChannel(node.channel);
      const recipient = humanizeRecipient(node.recipient_type);
      if (recipient && channel) {
        return recipient + 'ye ' + channel;
      }
      return channel || node.message || node.subject || getCanvasI18n('internalStepLabel', 'Internal step');
    }
    if (node.type === 'action_external') {
      return compactUrlLabel(node.url);
    }
    if (node.type === 'action_state_generic') {
      var stateBaseLabel = getCustomActionLabel(node.state_variant, customActionsByType, getCanvasI18n('nodeTypeModuleState', 'Module state'));
      var targetState = String(node.target_state || '').trim();
      return targetState ? stateBaseLabel + ' · ' + humanizeStatus(targetState) : stateBaseLabel;
    }
    if (node.type === 'action_order_cart_status_generic' || node.type === 'action_ticket_status_generic') {
      var statusBaseLabel = getCustomActionLabel(node.status_variant, customActionsByType, node.type === 'action_ticket_status_generic' ? getCanvasI18n('nodeTypeTicketStatus', 'Ticket status') : getCanvasI18n('nodeTypeOrderCartStatus', 'Status update'));
      var targetStatus = String(node.target_status || '').trim();
      return targetStatus ? statusBaseLabel + ' · ' + humanizeStatus(targetStatus) : statusBaseLabel;
    }
    if (node.type === 'action_meta_generic') {
      const scopeLabel = String(node.meta_scope || 'order').toLowerCase() === 'customer' ? getCanvasI18n('customerAccountLabel', 'Customer account') : getCanvasI18n('orderLabel', 'Order');
      const keyLabel = String(node.meta_key || '').trim() || getCanvasI18n('metaKeyFallback', 'meta key');
      const opLabel = String(node.meta_operation || 'set') === 'remove' ? getCanvasI18n('removeVerb', 'remove') : getCanvasI18n('updateVerb', 'update');
      const valueLabel = String(node.meta_operation || 'set') === 'remove' ? '' : compactText(String(node.meta_value || '').trim(), 20);
      return scopeLabel + ' ' + getCanvasI18n('metaLabel', 'meta') + ' · ' + keyLabel + (valueLabel ? ' · ' + valueLabel : '') + ' · ' + opLabel;
    }
    const definition = customActionsByType[node.type] || null;
    if (!definition || !Array.isArray(definition.fields)) {
      return node.label || definition && definition.label || node.type;
    }

    for (let index = 0; index < definition.fields.length; index += 1) {
      const field = definition.fields[index];
      const key = field && field.key ? field.key : '';
      if (key && typeof node[key] !== 'undefined' && node[key] !== '') {
        if (field.type === 'checkbox') {
          return node[key] ? 'Aktif' : 'Pasif';
        }
        return String(node[key]);
      }
    }

    return definition.description || definition.label || node.type;
  }

  function getNodeDisplayTitle(node, meta, context) {
    if (node && node.type === 'trigger') {
      return getEventLabel(node, context) || 'Tetikleyici';
    }
    if (node && node.label) {
      return String(node.label);
    }
    if (node && node.type === 'filter') {
      return node.kind === 'status_transition' ? getCanvasI18n('statusFilterLabel', 'Status filter') : getCanvasI18n('conditionFilterLabel', 'Condition filter');
    }
    if (node && node.type === 'condition') {
      return getCanvasI18n('friendlyConditionBranch', 'If / else condition');
    }
    if (node && node.type === 'action_internal') {
      const channel = humanizeChannel(node.channel);
      const recipient = humanizeRecipient(node.recipient_type);
      return recipient ? channel + ' · ' + recipient : channel;
    }
    if (node && node.type === 'action_external') {
      return 'Webhook';
    }
    if (node && node.type === 'action_state_generic') {
      var stateTitle = getCustomActionLabel(node.state_variant, context && context.customActionsByType, getCanvasI18n('nodeTypeModuleState', 'Module state'));
      var targetStateTitle = compactText(humanizeStatus(node.target_state), 18);
      return targetStateTitle && targetStateTitle !== 'Herhangi biri' ? stateTitle + ' → ' + targetStateTitle : stateTitle;
    }
    if (node && node.type === 'action_order_cart_status_generic') {
      var orderStatusTitle = getCustomActionLabel(node.status_variant, context && context.customActionsByType, getCanvasI18n('nodeTypeOrderCartStatus', 'Status update'));
      var nextOrderStatus = compactText(humanizeStatus(node.target_status), 18);
      return nextOrderStatus && nextOrderStatus !== 'Herhangi biri' ? orderStatusTitle + ' → ' + nextOrderStatus : orderStatusTitle;
    }
    if (node && node.type === 'action_ticket_status_generic') {
      var ticketStatusTitle = getCustomActionLabel(node.status_variant, context && context.customActionsByType, 'Ticket durumu');
      var nextTicketStatus = compactText(humanizeStatus(node.target_status), 18);
      return nextTicketStatus && nextTicketStatus !== 'Herhangi biri' ? ticketStatusTitle + ' → ' + nextTicketStatus : ticketStatusTitle;
    }
    if (node && node.type === 'action_meta_generic') {
      var metaScopeTitle = String(node.meta_scope || 'order').toLowerCase() === 'customer' ? getCanvasI18n('customerAccountLabel', 'Customer account') : getCanvasI18n('orderLabel', 'Order');
      return String(node.meta_operation || 'set') === 'remove' ? metaScopeTitle + ' ' + getCanvasI18n('metaRemoveLabel', 'meta remove') : metaScopeTitle + ' ' + getCanvasI18n('metaUpdateLabel', 'meta update');
    }
    return meta && meta.title ? meta.title : (node && node.type ? String(node.type) : 'Node');
  }

  function toReactFlowNode(node, context) {
    node = normalizeMetaNodeToGeneric(node);
    node = normalizeStateNodeToGeneric(node, context.customActionsByType);
    node = normalizeStatusNodeToGeneric(node, context.customActionsByType);
    const meta = getNodeMeta(node.type, context.customActionsByType);
    const isDisabled = Number(node.enabled) === 0 || node.enabled === '0' || node.enabled === false || node.enabled === 'false' || Number(node.is_enabled) === 0 || node.is_enabled === '0' || node.is_enabled === false || node.is_enabled === 'false';
    const nodeType = String(node.type || '').toLowerCase();
    const nodeSource = String(node.source || '').toLowerCase();
    const isSeedTrigger = nodeType === 'trigger' && /^trigger_/.test(String(node.id || '')) && nodeSource !== 'canvas' && String(node.availability_source || '').toLowerCase() !== 'canvas';
    const isLegacySettingsManaged = (nodeType === 'trigger' || nodeType === 'filter' || nodeType === 'action_internal') && nodeSource !== '' && nodeSource !== 'canvas';
    const isSystemManaged = !!node.system_managed || String(node.availability_source || '') === 'settings' || isSeedTrigger || isLegacySettingsManaged;
    const isSettingsDisabled = !!node.locked_by_settings || (isSystemManaged && isDisabled);
    const isProtected = !!(isDisabled || node.locked || isSystemManaged);
    return {
      id: String(node.id),
      type: 'codelaNode',
      position: {
        x: Number(node.x || 0),
        y: Number(node.y || 0),
      },
      data: {
        backendNode: clone(node),
        meta: meta,
        title: getNodeDisplayTitle(node, meta, context),
        subtitle: buildActionSummary(node, context.customActionsByType, context),
        isProtected: isProtected,
        locked: !!node.locked,
        isSystemManaged: isSystemManaged,
        isSettingsDisabled: isSettingsDisabled,
        enabled: typeof node.enabled !== 'undefined' ? node.enabled : (typeof node.is_enabled !== 'undefined' ? node.is_enabled : 1),
        is_enabled: typeof node.is_enabled !== 'undefined' ? node.is_enabled : (typeof node.enabled !== 'undefined' ? node.enabled : 1),
      },
      draggable: true,
      selectable: true,
      connectable: !isProtected,
    };
  }

  function toReactFlowEdge(edge) {
    const sourceHandle = String(edge.source_handle || edge.sourceHandle || '');
    const targetHandle = String(edge.target_handle || edge.targetHandle || '');
    const branchLabel = sourceHandle === 'output-true'
      ? getCanvasI18n('trueBranchLabel', 'True')
      : (sourceHandle === 'output-false' ? getCanvasI18n('falseBranchLabel', 'False') : '');

    return {
      id: String(edge.id),
      type: 'codelaEdge',
      source: String(edge.from),
      target: String(edge.to),
      sourceHandle: sourceHandle || undefined,
      targetHandle: targetHandle || undefined,
      selectable: true,
      deletable: true,
      data: {
        sourceHandle: sourceHandle,
        targetHandle: targetHandle,
        branchLabel: branchLabel,
      },
    };
  }

  function toBackendNode(node, context) {
    context = context && typeof context === 'object' ? context : { customActionsByType: {} };
    const rawBackendNode = clone(node.data && node.data.backendNode ? node.data.backendNode : {});
    if (String(rawBackendNode.type || '') === 'action_state_generic' && !rawBackendNode.state_variant) {
      var availableStateVariants = Object.keys(context.customActionsByType || {}).filter(function (variantType) {
        var definition = context.customActionsByType[variantType];
        return isGenericStateSourceType(variantType, context.customActionsByType) &&
          isPrimaryModuleStateActionType(variantType) &&
          !(definition && definition.requires_pro && !(context && context.settings && context.settings.isPro));
      });
      if (availableStateVariants.length === 1) {
        rawBackendNode.state_variant = String(availableStateVariants[0] || '');
      }
    }
    if ((String(rawBackendNode.type || '') === 'action_order_cart_status_generic' || String(rawBackendNode.type || '') === 'action_ticket_status_generic') && !rawBackendNode.status_variant) {
      var wantsTicketVariant = String(rawBackendNode.type || '') === 'action_ticket_status_generic';
      var availableStatusVariants = Object.keys(context.customActionsByType || {}).filter(function (variantType) {
        var definition = context.customActionsByType[variantType];
        if (!isTargetStatusActionDefinition(definition)) {
          return false;
        }
        if (definition && definition.requires_pro && !(context && context.settings && context.settings.isPro)) {
          return false;
        }
        return wantsTicketVariant ? isTicketStatusSourceType(variantType, context.customActionsByType) : !isTicketStatusSourceType(variantType, context.customActionsByType);
      });
      if (availableStatusVariants.length === 1) {
        rawBackendNode.status_variant = String(availableStatusVariants[0] || '');
      }
    }
    const backendNode = denormalizeGenericStatusNode(denormalizeGenericStateNode(denormalizeGenericMetaNode(rawBackendNode), context.customActionsByType), context.customActionsByType);
    var hasParentGroup = !!(node && node.parentId);
    var absoluteX = node && node.positionAbsolute
      ? Number(node.positionAbsolute.x || 0)
      : Number(hasParentGroup ? (rawBackendNode.x || 0) : (node.position && typeof node.position.x !== 'undefined' ? node.position.x : (rawBackendNode.x || 0)));
    var absoluteY = node && node.positionAbsolute
      ? Number(node.positionAbsolute.y || 0)
      : Number(hasParentGroup ? (rawBackendNode.y || 0) : (node.position && typeof node.position.y !== 'undefined' ? node.position.y : (rawBackendNode.y || 0)));
    backendNode.id = String(node.id);
    backendNode.x = Math.round(absoluteX);
    backendNode.y = Math.round(absoluteY);
    backendNode.manual_position = 1;
    return backendNode;
  }

  function toBackendEdge(edge) {
    const backendEdge = {
      id: String(edge.id),
      from: String(edge.source),
      to: String(edge.target),
    };

    if (edge.sourceHandle) {
      backendEdge.source_handle = String(edge.sourceHandle);
    }

    if (edge.targetHandle) {
      backendEdge.target_handle = String(edge.targetHandle);
    }

    return backendEdge;
  }

  function indexCustomActions(customActions) {
    const result = {};
    (customActions || []).forEach(function (definition) {
      if (definition && definition.type) {
        result[String(definition.type)] = definition;
      }
    });
    return result;
  }

  function createContext() {
    const settings = window.CodelaCommerceToolkitCanvas || {};
    const events = settings.events || parseJsonScript('cdl-canvas-events', []);
    const state = settings.state || parseJsonScript('cdl-canvas-state', { nodes: [], edges: [] });
    const seed = settings.seed || parseJsonScript('cdl-canvas-seed', { nodes: [], edges: [] });
    const actionCatalog = settings.actionCatalog || parseJsonScript('cdl-canvas-action-catalog', {});
    const customActions = Array.isArray(settings.customActions) ? settings.customActions : [];

    return {
      settings: settings,
      events: events,
      state: state,
      seed: seed,
      actionCatalog: actionCatalog,
      customActions: customActions,
      customActionsByType: indexCustomActions(customActions),
    };
  }

  function isCanvasDecorationBackendNode(node) {
    if (!node || typeof node !== 'object') {
      return false;
    }
    const id = String(node.id || '');
    const type = String(node.type || '');
    return !!(
      (node.data && node.data.isDecoration) ||
      id.indexOf('cdl-cat-') === 0 ||
      type === 'cdlCategoryLabel' ||
      type === 'cdlCategoryHeader' ||
      type === 'cdlCategoryDivider'
    );
  }

  function backendToReactFlow(state, context) {
    const safeState = state && typeof state === 'object' ? state : { nodes: [], edges: [] };
    const backendNodes = (safeState.nodes || []).filter(function (node) {
      return !isCanvasDecorationBackendNode(node);
    });
    const realNodeIds = {};
    const protectedNodeIds = {};
    backendNodes.forEach(function (node) {
      realNodeIds[String(node.id)] = true;
      if (node.locked || Number(node.enabled) === 0) protectedNodeIds[String(node.id)] = true;
    });
    return {
      nodes: backendNodes.map(function (node) {
        const rfNode = toReactFlowNode(node, context);
        if (node.locked || Number(node.enabled) === 0 || rfNode.data.isSystemManaged) {
          rfNode.connectable = false;
          rfNode.draggable = false;
        }
        return rfNode;
      }),
      edges: (safeState.edges || []).map(function (edge) {
        const rfEdge = toReactFlowEdge(edge);
        if (!realNodeIds[rfEdge.source] || !realNodeIds[rfEdge.target]) {
          return null;
        }
        if (protectedNodeIds[rfEdge.target]) {
          rfEdge.deletable = false;
          rfEdge.data = Object.assign({}, rfEdge.data, { targetLocked: true, targetProtected: true, targetDisabled: true });
        }
        return rfEdge;
      }).filter(Boolean),
    };
  }

  function reactFlowToBackend(nodes, edges, context) {
    const cleanNodes = (nodes || []).filter(function (node) {
      return !isCanvasDecorationBackendNode(node);
    });
    const validNodeIds = {};
    cleanNodes.forEach(function (node) {
      validNodeIds[String(node.id)] = true;
    });
    return {
      nodes: cleanNodes.map(function (node) { return toBackendNode(node, context); }),
      edges: (edges || []).filter(function (edge) {
        return validNodeIds[String(edge.source)] && validNodeIds[String(edge.target)];
      }).map(toBackendEdge),
    };
  }

  function createNodeId(prefix) {
    return 'n_' + prefix + '_' + Math.random().toString(36).slice(2, 10);
  }

  function createEdgeId(source, target, sourceHandle) {
    const handlePart = sourceHandle ? '_' + String(sourceHandle).replace(/[^a-z0-9_-]/gi, '') : '';
    return 'e_' + source + '_' + target + handlePart + '_' + Math.random().toString(36).slice(2, 8);
  }

  function createDefaultNode(type, context, position) {
    const firstEventGroup = Array.isArray(context.events) && context.events.length ? context.events[0] : null;
    const firstEvent = firstEventGroup && Array.isArray(firstEventGroup.events) && firstEventGroup.events.length ? firstEventGroup.events[0] : null;
    const defaultEventKey = firstEvent && firstEvent.key ? String(firstEvent.key) : 'order.created';
    const defaultGroupKey = firstEventGroup && firstEventGroup.key ? String(firstEventGroup.key) : 'orders';

    const base = {
      id: createNodeId(type.replace(/[^a-z0-9_]/gi, '')),
      type: type,
      enabled: 1,
      x: Math.round(position.x),
      y: Math.round(position.y),
      group_key: defaultGroupKey,
      label: '',
      manual_position: 1,
      source: 'canvas',
      availability_source: 'canvas',
      system_managed: 0,
    };

    if (type === 'trigger') {
      return Object.assign(base, {
        event: defaultEventKey,
        label: '',
      });
    }

    if (type === 'filter') {
      return Object.assign(base, {
        kind: 'status_transition',
        from_status: '',
        to_status: '',
        field_path: '',
        operator: 'eq',
        comparison_value: '',
      });
    }

    if (type === 'condition') {
      return Object.assign(base, {
        field_path: 'order.total',
        operator: 'gt',
        comparison_value: '',
      });
    }

    if (type === 'action_internal') {
      return Object.assign(base, {
        channel: 'email',
        recipient_type: 'admin',
        template_key: '',
        subject: '',
        message: '',
      });
    }

    if (type === 'action_external') {
      return Object.assign(base, {
        url: '',
        secret: '',
        http_method: 'POST',
        custom_headers: [],
        body_mode: 'auto',
        body_template: '',
        timeout_seconds: 8,
        retry_max_attempts: 0,
        retry_backoff_seconds: 30,
      });
    }
    if (type === 'action_state_generic') {
      var stateDefs = context && context.customActionsByType ? context.customActionsByType : {};
      var defaultStateVariant = Object.keys(stateDefs).filter(function (variantType) {
        var definition = stateDefs[variantType];
        return isGenericStateSourceType(variantType, stateDefs) &&
          isPrimaryModuleStateActionType(variantType) &&
          !(definition && definition.requires_pro && !(context && context.settings && context.settings.isPro));
      }).sort(function (a, b) {
        return String(a || '').localeCompare(String(b || ''), 'tr');
      });
      return Object.assign(base, {
        state_variant: defaultStateVariant.length === 1 ? String(defaultStateVariant[0] || '') : '',
        target_state: '',
      });
    }

    if (type === 'action_order_cart_status_generic' || type === 'action_ticket_status_generic') {
      var desiredTicketFamily = type === 'action_ticket_status_generic';
      var statusDefs = context && context.customActionsByType ? context.customActionsByType : {};
      var defaultStatusVariant = Object.keys(statusDefs).filter(function (variantType) {
        var definition = statusDefs[variantType];
        if (!isTargetStatusActionDefinition(definition)) {
          return false;
        }
        if (definition && definition.requires_pro && !(context && context.settings && context.settings.isPro)) {
          return false;
        }
        return desiredTicketFamily ? isTicketStatusSourceType(variantType, statusDefs) : !isTicketStatusSourceType(variantType, statusDefs);
      }).sort(function (a, b) {
        return String(a || '').localeCompare(String(b || ''), 'tr');
      });
      return Object.assign(base, {
        status_variant: defaultStatusVariant.length === 1 ? String(defaultStatusVariant[0] || '') : '',
        target_status: '',
      });
    }

    if (type === 'action_meta_generic') {
      return Object.assign(base, {
        meta_scope: 'order',
        meta_operation: 'set',
        meta_key: '',
        meta_value: '',
      });
    }
    const definition = context.customActionsByType[type] || null;
    const customNode = Object.assign(base, {});
    if (definition && Array.isArray(definition.fields)) {
      definition.fields.forEach(function (field) {
        if (!field || !field.key) {
          return;
        }
        if (typeof field.default !== 'undefined') {
          customNode[field.key] = field.default;
          return;
        }
        customNode[field.key] = field.type === 'checkbox' ? 0 : '';
      });
    }
    return customNode;
  }

  function refreshNodePresentation(node, context) {
    return toReactFlowNode(toBackendNode(node, context), context);
  }

  window.CdlFlowReactAdapter = {
    createContext: createContext,
    backendToReactFlow: backendToReactFlow,
    reactFlowToBackend: reactFlowToBackend,
    createDefaultNode: createDefaultNode,
    refreshNodePresentation: refreshNodePresentation,
    createEdgeId: createEdgeId,
    parseJsonScript: parseJsonScript,
  };
})(window);
