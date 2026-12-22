/* Zamy.Labs CuotaFlow — Frontend Interactive Modal & Variations Sync */
(function ($) {
  'use strict';

  var methodsCache = null;
  var planCache = {};

  function formatMoney(amount) {
    var cfg = window.ZamyLabsCF || {};
    var dec = typeof cfg.decimals === 'number' ? cfg.decimals : 2;
    var num = Number(amount || 0).toFixed(dec).split('.');
    var intPart = num[0].replace(/\B(?=(\d{3})+(?!\d))/g, cfg.thousandSep || '.');
    var formatted = dec > 0 ? intPart + (cfg.decimalSep || ',') + num[1] : intPart;
    return (cfg.currencySymbol || '$') + ' ' + formatted;
  }

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  // Sincronización en vivo con productos variables de WooCommerce
  $(document).on('found_variation', 'form.variations_form', function (event, variation) {
    if (!window.ZamyLabsCF.supportVariations) return;
    if (variation && typeof variation.display_price !== 'undefined') {
      $('.zl-cf-widget').attr('data-price', variation.display_price);
    }
  });

  function categorizeMethods(methods) {
    return {
      credit_card: methods.filter(function (m) { return m.payment_type_id === 'credit_card'; }),
      debit_card: methods.filter(function (m) { return m.payment_type_id === 'debit_card'; }),
      cash_wallet: methods.filter(function (m) {
        return m.payment_type_id !== 'credit_card' && m.payment_type_id !== 'debit_card';
      })
    };
  }

  function openModal(price, productName, preset) {
    $('.zl-cf-modal-backdrop').remove();
    var isDark = (preset || window.ZamyLabsCF.preset) === 'fintech_dark';

    var $backdrop = $(
      '<div class="zl-cf-modal-backdrop" role="dialog" aria-modal="true">' +
        '<div class="zl-cf-modal ' + (isDark ? 'zl-cf-modal-dark' : '') + '">' +
          '<div class="zl-cf-modal-header">' +
            '<div>' +
              '<h3>' + escapeHtml(window.ZamyLabsCF.modalTitle) + '</h3>' +
              '<p class="zl-cf-modal-meta">' + escapeHtml(productName) + ' · <strong>' + formatMoney(price) + '</strong></p>' +
            '</div>' +
            '<button type="button" class="zl-cf-close" aria-label="Cerrar">&times;</button>' +
          '</div>' +
          '<div class="zl-cf-modal-tabs"></div>' +
          '<div class="zl-cf-modal-body"><p style="font-size:13px;color:#64748b;">Consultando medios habilitados en Mercado Pago...</p></div>' +
          '<div class="zl-cf-modal-footer">' +
            '<span>Pagos procesados de forma segura por Mercado Pago</span>' +
            '<span>CuotaFlow · Zamy.Labs</span>' +
          '</div>' +
        '</div>' +
      '</div>'
    );

    $backdrop.on('click', function (e) { if (e.target === this) $backdrop.remove(); });
    $backdrop.find('.zl-cf-close').on('click', function () { $backdrop.remove(); });
    $('body').append($backdrop);

    fetchMethods(price, $backdrop);
  }

  function fetchMethods(price, $backdrop) {
    if (methodsCache) {
      initTabsAndBody(price, methodsCache, $backdrop);
      return;
    }

    $.post(window.ZamyLabsCF.ajaxUrl, {
      action: 'zamylabs_cf_get_plan',
      nonce: window.ZamyLabsCF.nonce,
      amount: price
    }).done(function (res) {
      if (!res || !res.success || !res.data.methods) {
        var errMsg = (res && res.data && res.data.message) ? res.data.message : 'No se pudieron obtener los medios de pago.';
        $backdrop.find('.zl-cf-modal-body').html('<p style="font-size:13px;">' + escapeHtml(errMsg) + '</p>');
        return;
      }
      methodsCache = res.data.methods;
      initTabsAndBody(price, methodsCache, $backdrop);
    }).fail(function () {
      $backdrop.find('.zl-cf-modal-body').html('<p style="font-size:13px;">Error de comunicación con el servidor.</p>');
    });
  }

  function initTabsAndBody(price, methods, $backdrop) {
    var groups = categorizeMethods(methods);
    var tabs = [
      { key: 'credit_card', label: 'Crédito (' + groups.credit_card.length + ')', list: groups.credit_card }
    ];
    if (window.ZamyLabsCF.showDebit && groups.debit_card.length) {
      tabs.push({ key: 'debit_card', label: 'Débito (' + groups.debit_card.length + ')', list: groups.debit_card });
    }
    if (window.ZamyLabsCF.showCashWallet && groups.cash_wallet.length) {
      tabs.push({ key: 'cash_wallet', label: 'Efectivo y Saldo (' + groups.cash_wallet.length + ')', list: groups.cash_wallet });
    }

    var $tabsEl = $backdrop.find('.zl-cf-modal-tabs').empty();
    tabs.forEach(function (t, index) {
      var $btn = $('<button type="button" class="zl-cf-modal-tab">' + escapeHtml(t.label) + '</button>');
      if (index === 0) $btn.addClass('is-active');
      $btn.on('click', function () {
        $tabsEl.find('.zl-cf-modal-tab').removeClass('is-active');
        $btn.addClass('is-active');
        renderCategory(price, t.key, t.list, $backdrop);
      });
      $tabsEl.append($btn);
    });

    renderCategory(price, tabs[0].key, tabs[0].list, $backdrop);
  }

  function renderCategory(price, categoryKey, list, $backdrop) {
    var $body = $backdrop.find('.zl-cf-modal-body').empty();
    if (!list.length) {
      $body.html('<p style="font-size:13px;color:#64748b;">No hay medios habilitados en esta categoría.</p>');
      return;
    }

    var html =
      '<div>' +
        '<div class="zl-cf-step-label">1. Elegí tu medio de pago</div>' +
        '<div class="zl-cf-cards-grid"></div>' +
      '</div>' +
      '<div class="zl-cf-issuers-slot"></div>' +
      '<div class="zl-cf-table-slot"></div>';
    $body.html(html);

    var $grid = $body.find('.zl-cf-cards-grid');
    list.forEach(function (pm, idx) {
      var $card = $(
        '<button type="button" class="zl-cf-card-item">' +
          (pm.secure_thumbnail ? '<img src="' + escapeHtml(pm.secure_thumbnail) + '" alt="" />' : '') +
          '<span>' + escapeHtml(pm.name) + '</span>' +
        '</button>'
      );
      $card.on('click', function () {
        $grid.find('.zl-cf-card-item').removeClass('is-selected');
        $card.addClass('is-selected');
        if (categoryKey === 'credit_card') {
          loadInstallments(price, pm.id, '', $body, true);
        } else {
          $body.find('.zl-cf-issuers-slot').empty();
          renderSinglePaymentTable(price, pm.name, $body);
        }
      });
      $grid.append($card);
      if (idx === 0) $card.trigger('click');
    });
  }

  function renderSinglePaymentTable(price, methodName, $body) {
    var html =
      '<div class="zl-cf-step-label">Condición de pago</div>' +
      '<div class="zl-cf-table-container">' +
        '<table class="zl-cf-table">' +
          '<thead><tr><th>Cuotas</th><th style="text-align:right;">Importe</th><th style="text-align:right;">Total</th><th style="text-align:right;">Condición</th></tr></thead>' +
          '<tbody>' +
            '<tr class="is-zero"><td><strong>1 pago</strong> (' + escapeHtml(methodName) + ')</td><td class="zl-num"><strong>' + formatMoney(price) + '</strong></td><td class="zl-num">' + formatMoney(price) + '</td><td class="zl-num"><span class="zl-zero-text">Sin interés</span></td></tr>' +
          '</tbody>' +
        '</table>' +
      '</div>';
    $body.find('.zl-cf-table-slot').html(html);
  }

  function loadInstallments(price, methodId, issuerId, $body, refreshIssuers) {
    var cacheKey = [price, methodId, issuerId].join('|');
    if (planCache[cacheKey]) {
      renderPlanData(price, methodId, planCache[cacheKey], $body, refreshIssuers);
      return;
    }

    $body.find('.zl-cf-table-slot').html('<p style="font-size:13px;color:#64748b;">Calculando cuotas disponibles...</p>');

    $.post(window.ZamyLabsCF.ajaxUrl, {
      action: 'zamylabs_cf_get_plan',
      nonce: window.ZamyLabsCF.nonce,
      amount: price,
      method_id: methodId,
      issuer_id: issuerId
    }).done(function (res) {
      if (!res || !res.success) {
        $body.find('.zl-cf-table-slot').html('<p style="font-size:13px;">No hay planes disponibles para esta selección.</p>');
        return;
      }
      planCache[cacheKey] = res.data;
      renderPlanData(price, methodId, res.data, $body, refreshIssuers);
    });
  }

  function renderPlanData(price, methodId, data, $body, refreshIssuers) {
    var issuers = data.issuers || [];
    if (refreshIssuers) {
      var $issSlot = $body.find('.zl-cf-issuers-slot').empty();
      if (issuers.length) {
        $issSlot.append('<div class="zl-cf-step-label">2. Elegí el banco emisor</div>');
        var $issGrid = $('<div class="zl-cf-issuers-grid"></div>');
        issuers.slice(0, 12).forEach(function (iss, i) {
          var $b = $('<button type="button" class="zl-cf-issuer-btn">' + escapeHtml(iss.name) + '</button>');
          if (i === 0) $b.addClass('is-selected');
          $b.on('click', function () {
            $issGrid.find('.zl-cf-issuer-btn').removeClass('is-selected');
            $b.addClass('is-selected');
            loadInstallments(price, methodId, iss.id, $body, false);
          });
          $issGrid.append($b);
        });
        $issSlot.append($issGrid);
      }
    }

    var instArr = data.installments || [];
    var payerCosts = (instArr[0] && instArr[0].payer_costs) ? instArr[0].payer_costs : [];
    if (!payerCosts.length) {
      $body.find('.zl-cf-table-slot').html('<p style="font-size:13px;">No se informaron cuotas para este banco.</p>');
      return;
    }

    var rowsHtml = '';
    payerCosts.forEach(function (pc) {
      if (pc.installments > window.ZamyLabsCF.maxInstallments) return;
      var isZero = Number(pc.installment_rate) === 0;
      var cftLabel = '';
      if (!isZero && window.ZamyLabsCF.showLegalRates && Array.isArray(pc.labels)) {
        var rateLbl = pc.labels.find(function (l) { return String(l).indexOf('CFT') !== -1 || String(l).indexOf('TEA') !== -1; });
        cftLabel = rateLbl ? String(rateLbl).replace(/\|/g, ' · ').replace(/_/g, ' ') : ('+' + Number(pc.installment_rate).toFixed(1) + '%');
      } else if (!isZero) {
        cftLabel = '+' + Number(pc.installment_rate).toFixed(1) + '%';
      }

      rowsHtml +=
        '<tr class="' + (isZero && pc.installments > 1 ? 'is-zero' : '') + '">' +
          '<td><strong>' + (pc.installments === 1 ? '1 pago' : pc.installments + ' cuotas') + '</strong></td>' +
          '<td class="zl-num"><strong>' + formatMoney(pc.installment_amount) + '</strong></td>' +
          '<td class="zl-num" style="color:#64748b;">' + formatMoney(pc.total_amount) + '</td>' +
          '<td class="zl-num">' + (isZero ? '<span class="zl-zero-text">Sin interés</span>' : '<span style="font-size:11.5px;color:#64748b;">' + escapeHtml(cftLabel) + '</span>') + '</td>' +
        '</tr>';
    });

    var tableHtml =
      '<div class="zl-cf-step-label">3. Plan de cuotas disponible</div>' +
      '<div class="zl-cf-table-container">' +
        '<table class="zl-cf-table">' +
          '<thead><tr><th>Cuotas</th><th style="text-align:right;">Valor cuota</th><th style="text-align:right;">Total</th><th style="text-align:right;">Condición</th></tr></thead>' +
          '<tbody>' + rowsHtml + '</tbody>' +
        '</table>' +
      '</div>' +
      (window.ZamyLabsCF.showLegalRates ? '<p class="zl-cf-legal-note">' + escapeHtml(window.ZamyLabsCF.legalDisclaimer) + '</p>' : '');

    $body.find('.zl-cf-table-slot').html(tableHtml);
  }

  $(document).on('click', '.zl-cf-trigger', function () {
    var $widget = $(this).closest('.zl-cf-widget');
    openModal(
      parseFloat($widget.attr('data-price')) || 0,
      $widget.attr('data-product-name') || '',
      $widget.attr('data-preset') || ''
    );
  });

  $(document).on('keydown', function (e) {
    if (e.key === 'Escape') {
      $('.zl-cf-modal-backdrop').remove();
    }
  });
})(jQuery);
