<?php
/**
 * Adresy pluginu a stránka permanentky zákazníka (/permanentka/<tajny-kod>/)
 * s tlačítky pro Google Wallet a Apple Wallet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'init', 'kkp_add_rewrites' );

function kkp_add_rewrites() {
	$staff = preg_quote( KKP_STAFF_SLUG, '#' );
	$card  = preg_quote( KKP_CARD_SLUG, '#' );
	add_rewrite_rule( '^' . $staff . '/([A-Za-z0-9]{20,64})/?$', 'index.php?kkp_staff_token=$matches[1]', 'top' );
	add_rewrite_rule( '^' . $card . '/([A-Za-z0-9]{20,64})/?$', 'index.php?kkp_card_token=$matches[1]', 'top' );
	add_rewrite_rule( '^' . $card . '/([A-Za-z0-9]{20,64})/(google|apple)/?$', 'index.php?kkp_card_token=$matches[1]&kkp_wallet_type=$matches[2]', 'top' );
}

add_filter(
	'query_vars',
	function ( $vars ) {
		$vars[] = 'kkp_staff_token';
		$vars[] = 'kkp_card_token';
		$vars[] = 'kkp_wallet_type';
		return $vars;
	}
);

add_action(
	'template_redirect',
	function () {
		$token = get_query_var( 'kkp_card_token' );
		if ( ! $token ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		$card = kkp_get_card_by_token( $token );
		if ( ! $card ) {
			status_header( 404 );
			kkp_render_simple_page( 'Permanentka nenalezena', 'Odkaz je neplatný. Zkontrolujte, že jste ho zkopírovali celý.' );
			exit;
		}

		$wallet = get_query_var( 'kkp_wallet_type' );
		if ( 'google' === $wallet ) {
			$url = kkp_google_wallet_ready() ? kkp_google_save_url( $card ) : '';
			if ( $url ) {
				if ( ! $card['wallet_google'] ) {
					global $wpdb;
					$wpdb->update( kkp_table( 'cards' ), array( 'wallet_google' => 1 ), array( 'id' => $card['id'] ) ); // phpcs:ignore WordPress.DB
				}
				wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect
				exit;
			}
			wp_safe_redirect( kkp_card_url( $card ) );
			exit;
		}
		if ( 'apple' === $wallet ) {
			$pkpass = kkp_apple_wallet_ready() ? kkp_apple_pkpass( $card ) : new WP_Error( 'apple', '' );
			if ( is_wp_error( $pkpass ) ) {
				wp_safe_redirect( kkp_card_url( $card ) );
				exit;
			}
			header( 'Content-Type: application/vnd.apple.pkpass' );
			header( 'Content-Disposition: attachment; filename="permanentka-' . $card['code'] . '.pkpass"' );
			header( 'Content-Length: ' . strlen( $pkpass ) );
			echo $pkpass; // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		}

		status_header( 200 );
		include KKP_DIR . 'templates/card.php';
		exit;
	},
	1
);
