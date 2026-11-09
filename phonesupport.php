<?php
/**
 * Plugin Name:       PhoneSupport – AI Voice Assistant for WooCommerce
 * Plugin URI:        https://www.phonesupport.app/
 * Description:       A voice assistant that answers your store's visitors out loud about products, shipping and orders.
 * Version:           0.1.15
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Digital Innovation Studio PLT
 * Author URI:        https://innostudio.my/
 * Text Domain:       phonesupport-ai-voice-assistant-for-woocommerce
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'PHONESUPPORT_VERSION', '0.1.15' );
define( 'PHONESUPPORT_FILE', __FILE__ );
define( 'PHONESUPPORT_DIR', plugin_dir_path( __FILE__ ) );
define( 'PHONESUPPORT_URL', plugin_dir_url( __FILE__ ) );

// URL del backend PhoneSupport. Si può sovrascrivere in wp-config.php (es. per staging).
if ( ! defined( 'PHONESUPPORT_API_URL' ) ) {
	define( 'PHONESUPPORT_API_URL', 'https://api.phonesupport.app' );
}

/**
 * Versione di un file statico per la cache dei browser: cambia a ogni modifica del file,
 * così un aggiornamento del plugin non lascia in uso CSS/JS vecchi.
 */
function phonesupport_asset_version( $relative ) {
	$mtime = @filemtime( PHONESUPPORT_DIR . $relative ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return PHONESUPPORT_VERSION . ( $mtime ? '.' . $mtime : '' );
}

require_once PHONESUPPORT_DIR . 'includes/class-phonesupport-api.php';
require_once PHONESUPPORT_DIR . 'includes/class-phonesupport-admin.php';
require_once PHONESUPPORT_DIR . 'includes/class-phonesupport-rest.php';
require_once PHONESUPPORT_DIR . 'includes/class-phonesupport-widget.php';
require_once PHONESUPPORT_DIR . 'includes/class-phonesupport-knowledge.php';
require_once PHONESUPPORT_DIR . 'includes/class-phonesupport-customer.php';

register_deactivation_hook( __FILE__, static fn() => wp_clear_scheduled_hook( 'phonesupport_daily_knowledge_sync' ) );

// Compatibile con l'archivio ordini HPOS di WooCommerce (gli ordini si leggono solo con wc_get_orders).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

// Traduzione italiana inclusa nel plugin (languages/), utile finché non c'è il pacchetto di translate.wordpress.org,
// che comunque ha la precedenza perché viene caricato prima da WP_LANG_DIR.
add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'PhoneSupport requires WooCommerce to be active.', 'phonesupport-ai-voice-assistant-for-woocommerce' ) . '</p></div>';
				}
			);
			return;
		}
		PhoneSupport_Admin::init();
		PhoneSupport_Rest::init();
		PhoneSupport_Widget::init();
		PhoneSupport_Knowledge::init();
	}
);
