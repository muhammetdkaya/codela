(function ($) {
  'use strict';

  if (typeof codelaAddress === 'undefined') return;

  var ajaxUrl = codelaAddress.ajaxUrl;
  var nonce   = codelaAddress.nonce;
  var i18n    = codelaAddress.i18n || {};

  var inflightDistrict = { billing: 0, shipping: 0 };
  var inflightNeigh    = { billing: 0, shipping: 0 };
  var districtCache    = {};
  var neighborhoodCache = {};
  var hydrationPending = 0;
  var _settingOptions  = false;

  window.codelaAddressModuleReady = false;

  // ─── Helpers ──────────────────────────────────────────────────────────

  function escHtml(str) {
    return $('<div>').text(str).html();
  }

  function getField(name) {
    var $checkout = $('form.checkout').first();
    var $all = $checkout.length
      ? $checkout.find('[name="' + name + '"]')
      : $('[name="' + name + '"]');
    if (!$all.length && $checkout.length) {
      $all = $('[name="' + name + '"]');
    }
    if ($all.length <= 1) return $all;

    var $enabled = $all.filter(':enabled');
    var $visible = $enabled.filter(function () {
      var $field = $(this);
      if ('hidden' === String($field.attr('type') || '').toLowerCase()) return false;
      return this.offsetParent !== null
        || (typeof this.getClientRects === 'function' && this.getClientRects().length > 0);
    });
    var $visibleWithValue = $visible.filter(function () {
      return String($(this).val() || '').trim() !== '';
    });
    if ($visibleWithValue.length) return $visibleWithValue.first();

    var $byId = $all.filter('#' + name);
    var $byIdWithValue = $byId.filter(function () {
      return String($(this).val() || '').trim() !== '';
    });
    if ($byIdWithValue.length) return $byIdWithValue.first();

    var $enabledWithValue = $enabled.filter(function () {
      return String($(this).val() || '').trim() !== '';
    });
    if ($enabledWithValue.length) return $enabledWithValue.first();

    if ($visible.length) return $visible.first();
    if ($byId.length) return $byId.first();
    return ($enabled.length ? $enabled : $all).first();
  }

  function setHydrationBusy($fields, busy) {
    if (busy) {
      hydrationPending++;
      $fields.attr('aria-busy', 'true').addClass('codela-address-is-loading');
      return;
    }

    hydrationPending = Math.max(0, hydrationPending - 1);
    $fields.removeAttr('aria-busy').removeClass('codela-address-is-loading');
    if (!hydrationPending) {
      $(document.body).trigger('codela_address_hydrated');
    }
  }

  function setOptions($sel, placeholder, items, selected) {
    if (!$sel || !$sel.length) return;

    function normTr(s) {
      if (s === undefined || s === null) return '';
      s = String(s).trim();
      try { return s.toLocaleUpperCase('tr-TR'); } catch (e) { return s.toUpperCase(); }
    }

    items = Array.isArray(items) ? items.slice() : [];
    var selectedNorm = (selected !== undefined && selected !== null) ? normTr(selected) : '';
    var selectedResolved = selected;
    var selectedFound = false;
    if (selectedNorm && Array.isArray(items) && items.length) {
      for (var i = 0; i < items.length; i++) {
        if (normTr(items[i]) === selectedNorm) {
          selectedResolved = items[i];
          selectedFound = true;
          break;
        }
      }
    }
    // Never drop a previously saved value merely because a lookup request
    // failed or an older spelling is no longer present in the current dataset.
    if (selectedNorm && !selectedFound) {
      items.unshift(String(selected));
      selectedResolved = String(selected);
    }

    var html = '<option value="">' + escHtml(placeholder || '') + '</option>';
    $.each(items || [], function (_, val) {
      var isSel = (selectedResolved && String(selectedResolved) === String(val));
      html += '<option value="' + escHtml(val) + '"' + (isSel ? ' selected' : '') + '>' + escHtml(val) + '</option>';
    });
    $sel.html(html);
    if (selectedResolved) { $sel.val(selectedResolved); }

    if ($.fn.select2 && $sel.hasClass('select2-hidden-accessible')) {
      try {
        var s2opts = ($sel.data('select2') && $sel.data('select2').options)
                     ? $sel.data('select2').options.options : {};
        $sel.select2('destroy');
        $sel.html(html);
        if (selectedResolved) { $sel.val(selectedResolved); }
        $sel.select2(s2opts);
        _settingOptions = true;
        $sel.trigger('change.select2');
        _settingOptions = false;
      } catch (e) {
        $sel.html(html);
        if (selectedResolved) { $sel.val(selectedResolved); }
      }
    }
    $sel.trigger('chosen:updated');
  }

  function ajaxPost(action, params) {
    var dfd = $.Deferred();
    $.ajax({
      url:      ajaxUrl,
      method:   'POST',
      data:     $.extend({ action: action, nonce: nonce }, params || {}),
      dataType: 'json',
      success: function (resp) {
        dfd.resolve((resp && resp.success && resp.data && resp.data.items) ? resp.data.items : []);
      },
      error: function () { dfd.reject(); }
    });
    return dfd.promise();
  }

  // ─── Core ──────────────────────────────────────────────────────────────

  function loadDistricts(prefix, savedNeighborhood, resetSelection) {
    var $state    = getField(prefix + '_state');
    var $district = getField(prefix + '_city');
    var $neigh    = getField(prefix + '_neighborhood');

    if (!$state.length || !$district.length) return;

    var state           = $state.val() || '';
    var desiredDistrict = resetSelection ? '' : ($district.attr('data-codela-selected') || $district.data('codela-selected') || $district.val() || '');
    var desiredNeighborhood = resetSelection ? '' : (savedNeighborhood || ($neigh.length ? ($neigh.attr('data-codela-selected') || $neigh.data('codela-selected') || $neigh.val()) : ''));

    if (state === '') {
      setOptions($district, i18n.selectDistrict || 'Select district', [], '');
      if ($neigh.length) setOptions($neigh, i18n.selectNeighborhood || 'Select neighborhood', [], '');
      return;
    }

    if (resetSelection) {
      setOptions($district, i18n.selectDistrict || 'Select district', [], '');
      if ($neigh.length) setOptions($neigh, i18n.selectNeighborhood || 'Select neighborhood', [], '');
    }

    var cacheKey = String(state);
    if (Object.prototype.hasOwnProperty.call(districtCache, cacheKey)) {
      setOptions($district, i18n.selectDistrict || 'Select district', districtCache[cacheKey], desiredDistrict);
      $district.removeAttr('data-codela-selected').removeData('codela-selected');
      $district.attr('data-codela-loaded-state', state);
      if ($district.val()) loadNeighborhoods(prefix, desiredNeighborhood, resetSelection);
      return;
    }

    var token = ++inflightDistrict[prefix];
    setHydrationBusy($district.add($neigh), true);

    ajaxPost('codela_address_get_districts', { state: state }).done(function (items) {
      if (token !== inflightDistrict[prefix]) return;
      districtCache[cacheKey] = Array.isArray(items) ? items.slice() : [];
      var $d = getField(prefix + '_city');
      setOptions($d, i18n.selectDistrict || 'Select district', items, desiredDistrict);
      $d.removeAttr('data-codela-selected').removeData('codela-selected');
      $d.attr('data-codela-loaded-state', state);
      if ($d.val()) {
        loadNeighborhoods(prefix, desiredNeighborhood, resetSelection);
      }
    }).always(function () {
      setHydrationBusy($district.add($neigh), false);
    });
  }

  function loadNeighborhoods(prefix, desiredNeighborhood, resetSelection) {
    var $state    = getField(prefix + '_state');
    var $district = getField(prefix + '_city');
    var $neigh    = getField(prefix + '_neighborhood');

    if (!$state.length || !$district.length || !$neigh.length) return;

    var state    = $state.val()    || '';
    var district = $district.val() || '';
    var desired  = resetSelection ? '' : (desiredNeighborhood || $neigh.attr('data-codela-selected') || $neigh.data('codela-selected') || $neigh.val() || '');

    if (state === '' || district === '') {
      setOptions($neigh, i18n.selectNeighborhood || 'Select neighborhood', [], '');
      return;
    }

    if (resetSelection) {
      setOptions($neigh, i18n.selectNeighborhood || 'Select neighborhood', [], '');
    }

    var cacheKey = String(state) + '|' + String(district);
    if (Object.prototype.hasOwnProperty.call(neighborhoodCache, cacheKey)) {
      setOptions($neigh, i18n.selectNeighborhood || 'Select neighborhood', neighborhoodCache[cacheKey], desired);
      $neigh.removeAttr('data-codela-selected').removeData('codela-selected');
      $neigh.attr('data-codela-loaded-for', cacheKey);
      return;
    }

    var token = ++inflightNeigh[prefix];
    setHydrationBusy($neigh, true);

    ajaxPost('codela_address_get_neighborhoods', { state: state, district: district }).done(function (items) {
      if (token !== inflightNeigh[prefix]) return;
      neighborhoodCache[cacheKey] = Array.isArray(items) ? items.slice() : [];
      var $n = getField(prefix + '_neighborhood');
      setOptions($n, i18n.selectNeighborhood || 'Select neighborhood', items, desired);
      $n.removeAttr('data-codela-selected').removeData('codela-selected');
      $n.attr('data-codela-loaded-for', cacheKey);
    }).always(function () {
      setHydrationBusy($neigh, false);
    });
  }

  function setEveryFieldValue($form, name, value) {
    var $all = $form.find('[name="' + name + '"]');
    $all.each(function () {
      var $field = $(this);
      if (this.tagName === 'SELECT' && value && !$field.find('option').filter(function () {
        return String(this.value) === String(value);
      }).length) {
        $field.append($('<option></option>').attr('value', value).text(value));
      }
      $field.val(value);
    });
  }

  function syncCheckoutAddressFields() {
    var $form = $('form.checkout').first();
    if (!$form.length) return;

    $.each(['billing', 'shipping'], function (_, prefix) {
      $.each(['city', 'neighborhood'], function (_, field) {
        var name = prefix + '_' + field;
        var value = getField(name).val() || '';
        setEveryFieldValue($form, name, value);

        var fallbackName = 'codela_address_' + name;
        var $fallback = $form.find('input[name="' + fallbackName + '"]');
        if (!$fallback.length) {
          $fallback = $('<input type="hidden">').attr('name', fallbackName).appendTo($form);
        }
        $fallback.val(value);
      });
    });
  }

  window.codelaAddressWhenReady = function (callback) {
    if (typeof callback !== 'function') return;
    if (!hydrationPending) {
      callback();
      return;
    }
    $(document.body).one('codela_address_hydrated.codelaReady', callback);
  };
  window.codelaAddressSyncCheckoutFields = syncCheckoutAddressFields;

  // ─── Event binding ─────────────────────────────────────────────────────

  function bindEvents() {
    $(document.body)
      .off('change.codelaAddr')
      .on('change.codelaAddr', '[name="billing_state"]',  function () {
        if (_settingOptions) return;
        var preserve = $(this).attr('data-codela-preserve-selection') === '1';
        loadDistricts('billing', '', !preserve);
        $(this).removeAttr('data-codela-preserve-selection');
      })
      .on('change.codelaAddr', '[name="shipping_state"]', function () {
        if (_settingOptions) return;
        var preserve = $(this).attr('data-codela-preserve-selection') === '1';
        loadDistricts('shipping', '', !preserve);
        $(this).removeAttr('data-codela-preserve-selection');
      })
      .on('change.codelaAddr', '[name="billing_city"]', function () {
        if (_settingOptions) return;
        if ($(this).val()) { loadNeighborhoods('billing', '', true); }
        else { setOptions(getField('billing_neighborhood'), i18n.selectNeighborhood || 'Select neighborhood', [], ''); }
      })
      .on('change.codelaAddr', '[name="shipping_city"]', function () {
        if (_settingOptions) return;
        if ($(this).val()) { loadNeighborhoods('shipping', '', true); }
        else { setOptions(getField('shipping_neighborhood'), i18n.selectNeighborhood || 'Select neighborhood', [], ''); }
      });

    window.codelaAddressModuleReady = true;
  }

  // ─── Hydration ─────────────────────────────────────────────────────────

  function tryHydrate() {
    $.each(['billing', 'shipping'], function (_, prefix) {
      var $state = getField(prefix + '_state');
      if (!$state.length || !$state.val()) return;
      var $neigh = getField(prefix + '_neighborhood');
      var savedNeighborhood = $neigh.length ? ($neigh.attr('data-codela-selected') || $neigh.data('codela-selected') || $neigh.val() || '') : '';
      loadDistricts(prefix, savedNeighborhood, false);
    });
  }

  // ─── WooCommerce lifecycle ─────────────────────────────────────────────

  $(document.body).on('updated_checkout', function () {
    tryHydrate();
    syncCheckoutAddressFields();
  });
  $(document.body).on('country_to_state_changed', function () { tryHydrate(); });
  function guardAddressHydration() {
    syncCheckoutAddressFields();
    if (!hydrationPending) return;

    var $notice = $('.codela-address-hydration-notice');
    if (!$notice.length) {
      $notice = $('<div class="woocommerce-error codela-address-hydration-notice" role="alert"></div>');
      $notice.text(i18n.waitForAddress || 'Address options are still loading. Please try again in a moment.');
      var $target = $('.woocommerce-NoticeGroup-checkout').first();
      if ($target.length) $target.html($notice);
      else $('form.checkout').first().prepend($notice);
    }
    return false;
  }
  $(document.body).on('codela_address_hydrated', function () {
    syncCheckoutAddressFields();
    $('.codela-address-hydration-notice').remove();
  });

  // ─── Bootstrap ────────────────────────────────────────────────────────

  $(function () {
    bindEvents();
    tryHydrate();
    $('form.checkout').off('checkout_place_order.codelaAddr')
      .on('checkout_place_order.codelaAddr', guardAddressHydration);
    syncCheckoutAddressFields();
  });

}(jQuery));
