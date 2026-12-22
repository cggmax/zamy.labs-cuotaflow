/* Zamy.Labs CuotaFlow — Admin Media Picker & Connection Test */
(function ($) {
  'use strict';

  $(document).on('click', '.zl-cf-media-pick', function (e) {
    e.preventDefault();
    var $input = $(this).siblings('.zl-cf-icon-input');
    var frame = wp.media({
      title: 'Elegir ícono personalizado para CuotaFlow',
      button: { text: 'Usar este ícono' },
      multiple: false
    });

    frame.on('select', function () {
      var attachment = frame.state().get('selection').first().toJSON();
      $input.val(attachment.url).trigger('change');
    });

    frame.open();
  });

  $('#zl-cf-test-btn').on('click', function () {
    var $status = $('#zl-cf-status-msg').text('Verificando con Mercado Pago...');
    $.post(window.ZamyLabsCFAdmin.ajaxUrl, {
      action: 'zamylabs_cf_test_connection',
      nonce: window.ZamyLabsCFAdmin.nonce
    }).done(function (res) {
      $status.text(res && res.data ? res.data.message : 'Error de respuesta.');
    });
  });

  $('#zl-cf-flush-btn').on('click', function () {
    var $status = $('#zl-cf-status-msg').text('Limpiando caché...');
    $.post(window.ZamyLabsCFAdmin.ajaxUrl, {
      action: 'zamylabs_cf_flush_cache',
      nonce: window.ZamyLabsCFAdmin.nonce
    }).done(function (res) {
      $status.text(res && res.data ? res.data.message : 'Error al limpiar caché.');
    });
  });
})(jQuery);
