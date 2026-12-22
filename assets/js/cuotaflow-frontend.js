/* Zamy.Labs CuotaFlow — Frontend Modal & WooCommerce Variations Listener */
(function ($) {
  'use strict';

  var methodsCache = null;

  function formatMoney(val) {
    return (window.ZamyLabsCF.currencySymbol || '$') + ' ' + Number(val).toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  // Sincroniza automáticamente el precio cuando el cliente elige una variación en WooCommerce
  $(document).on('found_variation', 'form.variations_form', function (event, variation) {
    if (variation && typeof variation.display_price !== 'undefined') {
      $('.zl-cf-widget').attr('data-price', variation.display_price);
    }
  });

  function openModal(price, productName) {
    $('.zl-cf-modal-backdrop').remove();

    var $backdrop = $(
      '<div class="zl-cf-modal-backdrop" role="dialog" aria-modal="true">' +
        '<div class="zl-cf-modal">' +
          '<div style="display:flex;justify-content:space-between;align-items:center;padding:18px 22px;border-bottom:1px solid #e2e8f0;">' +
            '<div><h3 style="margin:0;font-size:17px;">' + window.ZamyLabsCF.modalTitle + '</h3>' +
            '<small style="color:#64748b;">' + productName + ' · ' + formatMoney(price) + '</small></div>' +
            '<button type="button" class="zl-cf-close" aria-label="Cerrar" style="background:none;border:0;font-size:22px;cursor:pointer;">&times;</button>' +
          '</div>' +
          '<div class="zl-cf-modal-body" style="padding:20px 22px;">Cargando medios de pago habilitados...</div>' +
        '</div>' +
      '</div>'
    );

    $backdrop.on('click', function (e) {
      if (e.target === this) $backdrop.remove();
    });
    $backdrop.find('.zl-cf-close').on('click', function () {
      $backdrop.remove();
    });
    $('body').append($backdrop);

    fetchMethods(price, $backdrop.find('.zl-cf-modal-body'));
  }

  function fetchMethods(price, $container) {
    if (methodsCache) {
      renderMethods(price, methodsCache, $container);
      return;
    }

    $.post(window.ZamyLabsCF.ajaxUrl, {
      action: 'zamylabs_cf_get_plan',
      nonce: window.ZamyLabsCF.nonce,
      amount: price
    }).done(function (res) {
      if (!res || !res.success) {
        $container.html('<p>No fue posible consultar los medios de pago de Mercado Pago.</p>');
        return;
      }
      methodsCache = res.data.methods || [];
      renderMethods(price, methodsCache, $container);
    });
  }

  function renderMethods(price, methods, $container) {
    var html = '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;margin-bottom:16px;">';
    methods.forEach(function (m) {
      html += '<button type="button" class="zl-cf-card-item" data-method="' + m.id + '" style="display:flex;align-items:center;gap:8px;padding:8px;border:1px solid #e2e8f0;border-radius:6px;background:#fff;cursor:pointer;">' +
        '<img src="' + (m.secure_thumbnail || '') + '" alt="" style="height:20px;max-width:34px;object-fit:contain;" />' +
        '<span style="font-size:12px;text-align:left;">' + m.name + '</span>' +
      '</button>';
    });
    html += '</div><div class="zl-cf-issuers-slot"></div><div class="zl-cf-table-slot">Seleccioná una tarjeta para ver tus cuotas.</div>';

    $container.html(html);
    $container.find('.zl-cf-card-item').on('click', function () {
      var methodId = $(this).data('method');
      loadInstallments(price, methodId, '', $container);
    });
  }

  function loadInstallments(price, methodId, issuerId, $container) {
    $container.find('.zl-cf-table-slot').html('Calculando cuotas...');
    $.post(window.ZamyLabsCF.ajaxUrl, {
      action: 'zamylabs_cf_get_plan',
      nonce: window.ZamyLabsCF.nonce,
      amount: price,
      method_id: methodId,
      issuer_id: issuerId
    }).done(function (res) {
      if (!res || !res.success || !res.data.installments || !res.data.installments.length) {
        $container.find('.zl-cf-table-slot').html('<p>No hay cuotas disponibles para esta selección.</p>');
        return;
      }

      var issuers = res.data.issuers || [];
      if (issuers.length && !issuerId) {
        var selectHtml = '<label style="display:block;font-size:12px;font-weight:600;margin-bottom:6px;">Banco emisor</label>' +
          '<select class="zl-cf-issuer-select" style="width:100%;padding:8px;margin-bottom:14px;border:1px solid #cbd5e1;border-radius:6px;">';
        issuers.forEach(function (iss) {
          selectHtml += '<option value="' + iss.id + '">' + iss.name + '</option>';
        });
        selectHtml += '</select>';
        $container.find('.zl-cf-issuers-slot').html(selectHtml);
        $container.find('.zl-cf-issuer-select').on('change', function () {
          loadInstallments(price, methodId, $(this).val(), $container);
        });
      }

      var payerCosts = res.data.installments[0].payer_costs || [];
      var rows = '<table class="zl-cf-table"><thead><tr><th style="text-align:left;padding:8px;">Cuotas</th><th style="text-align:right;padding:8px;">Cuota</th><th style="text-align:right;padding:8px;">Total</th></tr></thead><tbody>';
      payerCosts.forEach(function (pc) {
        if (pc.installments > window.ZamyLabsCF.maxInstallments) return;
        var zero = Number(pc.installment_rate) === 0;
        rows += '<tr style="border-top:1px solid #f1f5f9;">' +
          '<td style="padding:9px 8px;font-weight:600;">' + pc.installments + 'x ' + (zero ? '<span class="zl-cf-zero-interest">Sin interés</span>' : '') + '</td>' +
          '<td style="padding:9px 8px;text-align:right;">' + formatMoney(pc.installment_amount) + '</td>' +
          '<td style="padding:9px 8px;text-align:right;color:#64748b;">' + formatMoney(pc.total_amount) + '</td>' +
        '</tr>';
      });
      rows += '</tbody></table>';
      $container.find('.zl-cf-table-slot').html(rows);
    });
  }

  $(document).on('click', '.zl-cf-trigger', function () {
    var $widget = $(this).closest('.zl-cf-widget');
    openModal(parseFloat($widget.attr('data-price')) || 0, $widget.attr('data-product-name') || '');
  });

  $(document).on('keydown', function (e) {
    if (e.key === 'Escape') {
      $('.zl-cf-modal-backdrop').remove();
    }
  });
})(jQuery);
