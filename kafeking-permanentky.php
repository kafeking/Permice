<?php
/**
 * Plugin Name:       KafeKing – Moje permanentky
 * Description:       Majitel kavárny si v Můj účet (WooCommerce) vytvoří permanentky. Obsluha je na mobilu vydává zákazníkům (QR kód nebo e-mail, i jako dárek) a načtením karty z nich odečítá položky. Zákazník si permanentku uloží do Google Wallet nebo Apple Wallet.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            kafeking.cz
 * Author URI:        https://kafeking.cz
 * Text Domain:       kafeking-permanentky
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'KKP_VERSION', '1.0.0' );
define( 'KKP_DB_VERSION', '1' );
define( 'KKP_FILE', __FILE__ );
define( 'KKP_DIR', plugin_dir_path( __FILE__ ) );
define( 'KKP_URL', plugin_dir_url( __FILE__ ) );
define( 'KKP_POST_TYPE', 'kk_permanentka' );
define( 'KKP_ENDPOINT', 'moje-permanentky' );
define( 'KKP_META', '_kkp_data' );

/** Adresa stránky pro obsluhu: vasweb.cz/obsluha/<tajny-kod>/ */
if ( ! defined( 'KKP_STAFF_SLUG' ) ) {
	define( 'KKP_STAFF_SLUG', 'obsluha' );
}
/** Adresa permanentky zákazníka: vasweb.cz/permanentka/<tajny-kod>/ */
if ( ! defined( 'KKP_CARD_SLUG' ) ) {
	define( 'KKP_CARD_SLUG', 'permanentka' );
}
/** Maximální počet druhů permanentek na jeden účet. */
if ( ! defined( 'KKP_MAX_PASSES' ) ) {
	define( 'KKP_MAX_PASSES', 20 );
}

require_once KKP_DIR . 'vendor/autoload.php';
require_once KKP_DIR . 'includes/data.php';
require_once KKP_DIR . 'includes/cards.php';
require_once KKP_DIR . 'includes/qr.php';
require_once KKP_DIR . 'includes/mail.php';
require_once KKP_DIR . 'includes/wallet-google.php';
require_once KKP_DIR . 'includes/wallet-apple.php';
require_once KKP_DIR . 'includes/settings.php';
require_once KKP_DIR . 'includes/account.php';
require_once KKP_DIR . 'includes/staff.php';
require_once KKP_DIR . 'includes/public.php';

register_activation_hook( __FILE__, 'kkp_activate' );
register_deactivation_hook( __FILE__, 'flush_rewrite_rules' );

function kkp_activate() {
	kkp_install_db();
	kkp_register_post_type();
	kkp_add_rewrites();
	add_rewrite_endpoint( KKP_ENDPOINT, EP_ROOT | EP_PAGES );
	flush_rewrite_rules();
}

/** Po aktualizaci pluginu nebo změně adres doplní tabulky a obnoví trvalé odkazy. */
add_action(
	'init',
	function () {
		if ( get_option( 'kkp_db_version' ) !== KKP_DB_VERSION ) {
			kkp_install_db();
		}
		$sig = KKP_STAFF_SLUG . '|' . KKP_CARD_SLUG . '|' . KKP_VERSION;
		if ( get_option( 'kkp_rewrite_sig' ) !== $sig ) {
			flush_rewrite_rules( false );
			update_option( 'kkp_rewrite_sig', $sig );
		}
	},
	99
);
