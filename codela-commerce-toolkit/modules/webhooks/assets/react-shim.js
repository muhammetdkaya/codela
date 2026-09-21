(function (window) {
  'use strict';

  if (!window.wp || !window.wp.element) return;

  var element = window.wp.element;
  window.React = window.React || element;

  if (!window.ReactDOM) {
    var reactDomShim = {
      createPortal: typeof element.createPortal === 'function' ? element.createPortal : function (children) { return children; },
      render: typeof element.render === 'function' ? element.render : function () {}
    };
    if (typeof element.createRoot === 'function') {
      reactDomShim.createRoot = element.createRoot;
    }
    window.ReactDOM = reactDomShim;
  }

  if (!window.jsxRuntime) {
    var createNode = function (type, props, key) {
      var finalProps = props ? Object.assign({}, props) : {};
      if (typeof key !== 'undefined') finalProps.key = key;
      return element.createElement(type, finalProps);
    };
    window.jsxRuntime = {
      Fragment: element.Fragment,
      jsx: createNode,
      jsxs: createNode
    };
  }
})(window);
