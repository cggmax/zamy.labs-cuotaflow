/* Zamy.Labs CuotaFlow — Admin Tabs, Live Preview, Shortcode Builder & Media Uploader */
(function ($) {
  'use strict';

  // 1. Navegación de pestañas con persistencia en hash
  function activateTab(tabName) {
    $('.zl-cf-tab').removeClass('is-active');
    $('.zl-cf-tab[data-tab="' + tabName + '"]').addClass('is-active');
    $('.zl-cf-panel').removeClass('is-active');
    $('.zl-cf-panel[data-panel="' + tabName + '"]').addClass('is-active');
  }

  $('.zl-cf-tab').on('click', function () {
    var tab = $(this).data('tab');
    activateTab(tab);
    if (window.history && window.history.replaceState) {
      window.history.replaceState(null, '', '#' + tab);
    }
  });

  var initialHash = (window.location.hash || '').replace('#', '');
  if (initialHash && $('.zl-cf-tab[data-tab="' + initialHash + '"]').length) {
    activateTab(initialHash);
  }

  // 2. Generador interactivo de Shortcode
  function rebuildShortcode() {
    var parts = ['[zamylabs_cuotaflow'];
    var id = ($('#zl-sc-id').val() || '').trim();
    var lbl = ($('#zl-sc-label').val() || '').trim();
    var st = $('#zl-sc-style').val();
    if (id) parts.push('id="' + id + '"');
    if (lbl) parts.push('label="' + lbl + '"');
    if (st) parts.push('style="' + st + '"');
    $('#zl-sc-output').text(parts.join(' ') + ']');
  }
  $('#zl-sc-id, #zl-sc-label, #zl-sc-style').on('input change', rebuildShortcode);

  $('#zl-sc-copy').on('click', function () {
    var text = $('#zl-sc-output').text();
    var $btn = $(this);
    if (navigator.clipboard) {
      navigator.clipboard.writeText(text);
    }
    $btn.text('Copiado');
    setTimeout(function () { $btn.text('Copiar'); }, 1600);
  });

  // 3. Vista previa en vivo de estilos y presets
  function updateLivePreview() {
    var preset = $('input[name$="[preset]"]:checked').val() || 'minimal';
    var color = $('#zl-cf-accent').val() || '#0073E6';
    var radius = $('#zl-cf-radius').val() || '8';
    var btnLabel = $('#zl-cf-btn-label').val() || 'Ver medios de pago y cuotas';

    $('#zl-cf-radius-val').text(radius + 'px');
    $('#zl-cf-live-preview-stage').css({
      '--zl-cf-accent': color,
      '--zl-cf-radius': radius + 'px'
    });
    $('#zl-cf-preview-widget')
      .removeClass('zl-cf-preset-minimal zl-cf-preset-mercadopago zl-cf-preset-fintech_dark zl-cf-preset-boutique_line')
      .addClass('zl-cf-preset-' + preset);
    $('#zl-cf-preview-btn').text(btnLabel + ' ›');
  }

  $('.zl-cf-preset-card').on('click', function () {
    var c = $(this).data('color');
    var r = $(this).data('radius');
    if (c) {
      $('#zl-cf-accent').val(c);
      $('#zl-cf-accent-picker').val(c);
    }
    if (typeof r !== 'undefined') {
      $('#zl-cf-radius').val(r);
    }
    setTimeout(updateLivePreview, 20);
  });

  $('#zl-cf-accent-picker').on('input', function () {
    $('#zl-cf-accent').val($(this).val());
    updateLivePreview();
  });
  $('#zl-cf-accent, #zl-cf-radius, #zl-cf-btn-label').on('input change', updateLivePreview);

  // 4. Snippets rápidos de CSS
  $('.zl-cf-chip').on('click', function () {
    var snippet = $(this).data('css');
    var $ta = $('#zl-cf-custom-css');
    var cur = $ta.val();
    $ta.val((cur ? cur + '\n\n' : '') + snippet).focus();
  });

  // 5. Selector de medios de WordPress para íconos personalizados
  $(document).on('click', '.zl-cf-media-pick', function (e) {
    e.preventDefault();
    var $row = $(this).closest('tr');
    var $input = $row.find('.zl-cf-icon-input');
    var $img = $row.find('.zl-cf-icon-thumb img');

    var frame = wp.media({
      title: 'Elegir ícono personalizado para CuotaFlow',
      button: { text: 'Usar este ícono' },
      multiple: false
    });

    frame.on('select', function () {
      var attachment = frame.state().get('selection').first().toJSON();
      $input.val(attachment.url).trigger('change');
      $img.attr('src', attachment.url);
    });

    frame.open();
  });

  $(document).on('click', '.zl-cf-icon-reset', function () {
    var $row = $(this).closest('tr');
    var $img = $row.find('.zl-cf-icon-thumb img');
    $row.find('.zl-cf-icon-input').val('');
    $img.attr('src', $img.data('official') || '');
  });

  // 6. Prueba de conexión y limpieza de caché vía AJAX
  $('#zl-cf-test-btn').on('click', function () {
    var $status = $('#zl-cf-status-msg').show().text('Verificando conexión con api.mercadopago.com/v1/payment_methods...');
    $.post(window.ZamyLabsCFAdmin.ajaxUrl, {
      action: 'zamylabs_cf_test_connection',
      nonce: window.ZamyLabsCFAdmin.nonce
    }).done(function (res) {
      $status.text(res && res.data ? res.data.message : 'Error inesperado al consultar Mercado Pago.');
    }).fail(function () {
      $status.text('No se pudo conectar con el endpoint AJAX de WordPress.');
    });
  });

  $('#zl-cf-flush-btn').on('click', function () {
    var $status = $('#zl-cf-status-msg').show().text('Vaciando caché de Transients...');
    $.post(window.ZamyLabsCFAdmin.ajaxUrl, {
      action: 'zamylabs_cf_flush_cache',
      nonce: window.ZamyLabsCFAdmin.nonce
    }).done(function (res) {
      $status.text(res && res.data ? res.data.message : 'Error al limpiar caché.');
    });
  });
})(jQuery);
