(function (window) {
  'use strict';

  function toFormData(payload) {
    const formData = new window.FormData();
    Object.keys(payload).forEach(function (key) {
      formData.append(key, payload[key]);
    });
    return formData;
  }

  async function post(payload) {
    const settings = window.CodelaCommerceToolkitCanvas || {};
    const response = await window.fetch(settings.ajaxurl, {
      method: 'POST',
      credentials: 'same-origin',
      body: toFormData(payload),
    });
    const json = await response.json();
    if (!json || !json.success) {
      throw new Error(json && json.data && json.data.message ? json.data.message : 'Request failed.');
    }
    return json.data || {};
  }

  function saveState(state) {
    const settings = window.CodelaCommerceToolkitCanvas || {};
    var stateJson = JSON.stringify(state);
    return post({ action: 'codela_canvas_save_state', nonce: settings.nonce, state: stateJson });
  }

  function resetState() {
    const settings = window.CodelaCommerceToolkitCanvas || {};
    return post({
      action: 'codela_canvas_reset_state',
      nonce: settings.nonce,
    });
  }

  function testNode(nodeId) {
    const settings = window.CodelaCommerceToolkitCanvas || {};
    return post({
      action: 'codela_canvas_test_node',
      nonce: settings.testNonce,
      node_id: nodeId,
    });
  }

  window.CdlFlowReactAjax = {
    saveState: saveState,
    resetState: resetState,
    testNode: testNode,
  };
})(window);
