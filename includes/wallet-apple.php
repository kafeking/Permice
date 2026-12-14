<?php
/**
 * Apple Wallet: podepsaný soubor .pkpass.
 *
 * Zůstatek na kartě v Apple Wallet odpovídá okamžiku stažení. Aktuální
 * zůstatek je vždy na stránce permanentky (odkaz je na zadní straně karty).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Vrací text problému, nebo '' když je vše v pořádku. */
function kkp_apple_wallet_problem() {
	$s = kkp_wallet_settings();
	if ( ! $s['apple_pass_type_id'] || ! $s['apple_team_id'] || ! $s['apple_p12_path'] || ! $s['apple_wwdr_path'] ) {
		return 'Apple Wallet: vyplňte Pass Type ID, Team ID a cesty k oběma certifikátům.';
	}
	if ( ! function_exists( 'openssl_pkcs7_sign' ) || ! class_exists( 'ZipArchive' ) ) {
		return 'Apple Wallet: server potřebuje PHP rozšíření openssl a zip.';
	}
	if ( ! is_readable( $s['apple_p12_path'] ) ) {
		return 'Apple Wallet: soubor .p12 na zadané cestě nejde přečíst.';
	}
	if ( ! is_readable( $s['apple_wwdr_path'] ) ) {
		return 'Apple Wallet: certifikát WWDR na zadané cestě nejde přečíst.';
	}
	$certs = array();
	if ( ! openssl_pkcs12_read( (string) file_get_contents( $s['apple_p12_path'] ), $certs, $s['apple_p12_password'] ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		return 'Apple Wallet: soubor .p12 nejde otevřít. Zkontrolujte heslo.';
	}
	return '';
}

function kkp_apple_wallet_ready() {
	static $ready = null;
	if ( null === $ready ) {
		$ready = '' === kkp_apple_wallet_problem();
	}
	return $ready;
}

function kkp_rgb( $hex ) {
	$hex = ltrim( $hex, '#' );
	return sprintf( 'rgb(%d, %d, %d)', hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
}

/** Jednoduchá ikona karty (kroužek v barvách vzhledu). */
function kkp_apple_icon( $size, array $look ) {
	$img = imagecreatetruecolor( $size, $size );
	$bg  = ltrim( $look['bg'], '#' );
	$ink = ltrim( $look['ink'], '#' );
	$cb  = imagecolorallocate( $img, hexdec( substr( $bg, 0, 2 ) ), hexdec( substr( $bg, 2, 2 ) ), hexdec( substr( $bg, 4, 2 ) ) );
	$ci  = imagecolorallocate( $img, hexdec( substr( $ink, 0, 2 ) ), hexdec( substr( $ink, 2, 2 ) ), hexdec( substr( $ink, 4, 2 ) ) );
	imagefilledrectangle( $img, 0, 0, $size, $size, $cb );
	imagesetthickness( $img, max( 2, (int) round( $size / 14 ) ) );
	imageellipse( $img, (int) ( $size / 2 ), (int) ( $size / 2 ), (int) ( $size * 0.62 ), (int) ( $size * 0.62 ), $ci );
	imagefilledellipse( $img, (int) ( $size / 2 ), (int) ( $size / 2 ), (int) ( $size * 0.22 ), (int) ( $size * 0.22 ), $ci );
	ob_start();
	imagepng( $img );
	imagedestroy( $img );
	return ob_get_clean();
}

function kkp_apple_pass_json( array $card ) {
	$s    = kkp_wallet_settings();
	$pass = kkp_card_pass( $card );
	$look = kkp_look( $pass['look'] );
	$cafe = kkp_cafe_name( $card['owner_id'] );
	$json = array(
		'formatVersion'      => 1,
		'passTypeIdentifier' => $s['apple_pass_type_id'],
		'teamIdentifier'     => $s['apple_team_id'],
		'serialNumber'       => $card['code'],
		'organizationName'   => $cafe,
		'description'        => 'Permanentka ' . $pass['name'],
		'logoText'           => $cafe,
		'backgroundColor'    => kkp_rgb( $look['bg'] ),
		'foregroundColor'    => kkp_rgb( $look['ink'] ),
		'labelColor'         => kkp_rgb( $look['ink'] ),
		'barcodes'           => array(
			array(
				'format'          => 'PKBarcodeFormatQR',
				'message'         => $card['code'],
				'messageEncoding' => 'iso-8859-1',
				'altText'         => $card['code'],
			),
		),
		'storeCard'          => array(
			'primaryFields'   => array(
				array(
					'key'   => 'zbyva',
					'label' => 'ZBÝVÁ',
					'value' => $card['remaining'] . ' z ' . $card['total'],
				),
			),
			'secondaryFields' => array(
				array(
					'key'   => 'nazev',
					'label' => 'PERMANENTKA',
					'value' => $pass['name'],
				),
			),
			'auxiliaryFields' => array(
				array(
					'key'   => 'platnost',
					'label' => 'PLATNOST',
					'value' => kkp_card_validity_text( $card ),
				),
			),
			'backFields'      => array(
				array(
					'key'   => 'odkaz',
					'label' => 'Aktuální zůstatek a historie',
					'value' => kkp_card_url( $card ),
				),
				array(
					'key'   => 'kod',
					'label' => 'Kód',
					'value' => $card['code'],
				),
			),
		),
	);
	if ( $card['expires_at'] ) {
		$json['expirationDate'] = gmdate( 'c', strtotime( $card['expires_at'] . ' UTC' ) );
	}
	if ( in_array( kkp_card_state( $card ), array( 'used', 'void', 'expired' ), true ) ) {
		$json['voided'] = true;
	}
	return $json;
}

/** Vytvoří obsah souboru .pkpass, nebo vrátí WP_Error. */
function kkp_apple_pkpass( array $card ) {
	$problem = kkp_apple_wallet_problem();
	if ( $problem ) {
		return new WP_Error( 'apple', $problem );
	}
	$s     = kkp_wallet_settings();
	$pass  = kkp_card_pass( $card );
	$look  = kkp_look( $pass['look'] );
	$files = array(
		'pass.json'    => wp_json_encode( kkp_apple_pass_json( $card ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
		'icon.png'     => kkp_apple_icon( 29, $look ),
		'icon@2x.png'  => kkp_apple_icon( 58, $look ),
		'icon@3x.png'  => kkp_apple_icon( 87, $look ),
	);
	$manifest = array();
	foreach ( $files as $name => $content ) {
		$manifest[ $name ] = sha1( $content );
	}
	$manifest_json = wp_json_encode( $manifest );

	$certs = array();
	openssl_pkcs12_read( (string) file_get_contents( $s['apple_p12_path'] ), $certs, $s['apple_p12_password'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	if ( ! function_exists( 'wp_tempnam' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	$tmp_manifest = wp_tempnam( 'kkp-manifest' );
	$tmp_sig      = wp_tempnam( 'kkp-sig' );
	$tmp_zip      = wp_tempnam( 'kkp-pass' );
	file_put_contents( $tmp_manifest, $manifest_json ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	$ok = openssl_pkcs7_sign( $tmp_manifest, $tmp_sig, $certs['cert'], $certs['pkey'], array(), PKCS7_BINARY | PKCS7_DETACHED, $s['apple_wwdr_path'] );
	$signature = '';
	if ( $ok ) {
		// Výstup je S/MIME, Apple chce čistý DER podpis.
		$smime = (string) file_get_contents( $tmp_sig ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$start = strpos( $smime, 'filename="smime.p7s"' );
		if ( false !== $start ) {
			$part      = substr( $smime, $start + strlen( 'filename="smime.p7s"' ) );
			$part      = substr( $part, 0, (int) strpos( $part, '------' ) );
			$signature = base64_decode( trim( $part ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		}
	}
	$out = '';
	if ( $signature ) {
		$zip = new ZipArchive();
		if ( true === $zip->open( $tmp_zip, ZipArchive::OVERWRITE ) ) {
			foreach ( $files as $name => $content ) {
				$zip->addFromString( $name, $content );
			}
			$zip->addFromString( 'manifest.json', $manifest_json );
			$zip->addFromString( 'signature', $signature );
			$zip->close();
			$out = (string) file_get_contents( $tmp_zip ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}
	foreach ( array( $tmp_manifest, $tmp_sig, $tmp_zip ) as $f ) {
		if ( file_exists( $f ) ) {
			wp_delete_file( $f );
		}
	}
	return $out ? $out : new WP_Error( 'apple', 'Apple Wallet: podepsání karty se nepodařilo.' );
}
