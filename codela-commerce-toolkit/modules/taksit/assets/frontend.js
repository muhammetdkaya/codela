(function (window, document) {
  'use strict';

  var labels = window.CodelaInstallments || {};

  function formatMinor(container, minor) {
    var decimals = parseInt(container.dataset.priceDecimals || '2', 10);
    var decimalSeparator = container.dataset.decimalSeparator || '.';
    var thousandSeparator = container.dataset.thousandSeparator || ',';
    var symbol = container.dataset.currencySymbol || '';
    var position = container.dataset.currencyPosition || 'left';
    var factor = Math.pow(10, decimals);
    var value = Math.abs(minor || 0) / factor;
    var fixed = value.toFixed(decimals).split('.');
    fixed[0] = fixed[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandSeparator);
    var amount = fixed[0] + (decimals > 0 ? decimalSeparator + fixed[1] : '');
    if ((minor || 0) < 0) amount = '-' + amount;
    if (position === 'right') return amount + symbol;
    if (position === 'right_space') return amount + ' ' + symbol;
    if (position === 'left_space') return symbol + ' ' + amount;
    return symbol + amount;
  }

  function calculate(amountMinor, months, rate) {
    var rateBasisPoints = Math.max(0, Math.round((parseFloat(rate) || 0) * 100));
    var totalMinor = Math.round(amountMinor * (10000 + rateBasisPoints) / 10000);
    return { totalMinor: totalMinor, monthlyMinor: Math.floor(totalMinor / Math.max(1, months)) };
  }

  function updateTable(container, amountMinor) {
    container.dataset.currentMinor = String(amountMinor);
    container.querySelectorAll('[data-installment-row]').forEach(function (row) {
      if (row.dataset.installmentRow === 'full') {
        var fullTotal = row.querySelector('[data-price-role="total"]');
        if (fullTotal) fullTotal.textContent = formatMinor(container, amountMinor);
        return;
      }
      var months = parseInt(row.dataset.months || '1', 10);
      var calculation = calculate(amountMinor, months, row.dataset.rate || '0');
      var monthly = row.querySelector('[data-price-role="monthly"]');
      var total = row.querySelector('[data-price-role="total"]');
      if (monthly) monthly.textContent = (labels.approx || '') + ' ' + formatMinor(container, calculation.monthlyMinor) + ' / ' + (labels.month || '');
      if (total) total.textContent = formatMinor(container, calculation.totalMinor);
    });
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest('.cdl-tab-btn');
    if (!button) return;
    var container = button.closest('.cdl-taksit-container');
    var target = document.getElementById(button.dataset.target || '');
    if (!container || !target || !container.contains(target)) return;
    container.querySelectorAll('.cdl-tab-btn').forEach(function (item) { item.classList.remove('is-active'); });
    container.querySelectorAll('.cdl-tab-content').forEach(function (item) { item.classList.remove('is-active'); });
    button.classList.add('is-active');
    target.classList.add('is-active');
  });

  if (window.jQuery) {
    window.jQuery(document.body).on('found_variation', 'form.variations_form', function (event, variation) {
      if (!variation || !variation.variation_id) return;
      var product = event.currentTarget.closest('.product');
      var container = product ? product.querySelector('.cdl-taksit-container[data-variation-amounts]') : document.querySelector('.cdl-taksit-container[data-variation-amounts]');
      if (!container) return;
      var amounts = {};
      try { amounts = JSON.parse(container.dataset.variationAmounts || '{}'); } catch (_error) { amounts = {}; }
      var amountMinor = parseInt(amounts[variation.variation_id] || '0', 10);
      if (amountMinor > 0) updateTable(container, amountMinor);
    });
    window.jQuery(document.body).on('reset_data', 'form.variations_form', function (event) {
      var product = event.currentTarget.closest('.product');
      var container = product ? product.querySelector('.cdl-taksit-container[data-base-minor]') : document.querySelector('.cdl-taksit-container[data-base-minor]');
      if (!container) return;
      var amountMinor = parseInt(container.dataset.originalBaseMinor || container.dataset.baseMinor || '0', 10);
      if (amountMinor > 0) updateTable(container, amountMinor);
    });
  }
})(window, document);
