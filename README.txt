=== Zamy.Labs CuotaFlow — Simulador de Cuotas Mercado Pago ===
Desarrollado por: Zamy.Labs
Requiere WordPress: 6.2+
Requiere WooCommerce: 7.0+ (Compatible con HPOS)
PHP: 7.4+

== Descripción ==
CuotaFlow muestra una calculadora y modal interactivo de cuotas con Mercado Pago
exclusivamente en la página de producto de WooCommerce. No interfiere con el carrito
ni el checkout, permitiéndote utilizar el plugin oficial de Mercado Pago para cobrar.

== Shortcode ==
Colocá el simulador en cualquier plantilla (Elementor, Divi, Bricks o Gutenberg):
  [zamylabs_cuotaflow]
  [zamylabs_cuotaflow label="Calcular cuotas" style="mercadopago"]
  [zamylabs_cuotaflow id="1042"]

== Cómo unificar TarifaFlow y CuotaFlow bajo el menú Zamy.Labs ==
1. Incluí el archivo includes/class-zamylabs-menu.php también en TarifaFlow (usa guard class_exists).
2. En TarifaFlow, reemplazá add_menu_page('Zamy.Labs', ...) por:
   ZamyLabs_Suite_Menu::init();
   add_action('admin_menu', function () {
       add_submenu_page(
           ZamyLabs_Suite_Menu::PARENT_SLUG,
           'TarifaFlow',
           'TarifaFlow',
           'manage_woocommerce',
           'zamylabs-tarifaflow',
           'tarifaflow_render_admin_page'
       );
   }, 20);
3. Así, "Zamy.Labs" pasará a ser un menú padre desplegable con Resumen Suite, TarifaFlow y CuotaFlow.
