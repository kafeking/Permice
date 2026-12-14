<?php
/**
 * Google Wallet: odkaz „Uložit do Google Wallet“ (podepsaný JWT)
 * a aktualizace zůstatku přes Google Wallet API po každém odečtu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function kkp_google_sa() {
	$s = kkp_wallet_settings();
	if ( ! $s['google_issuer_id'] || ! $s['google_sa_json'] ) {
		return null;
	}
	$sa = json_decode( $s['google_sa_json'], true );
	return is_array( $sa ) && ! empty( $sa['client_email'] ) && ! empty( $sa['private_key'] ) ? $sa : null;
}

function kkp_google_wallet_ready() {
	return (bool) kkp_google_sa() && function_exists( 'openssl_sign' );
}

function kkp_b64url( $data ) {
	return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
}

/** Podepíše JWT (RS256) klíčem servisního účtu. */
function kkp_google_jwt( array $claims, array $sa ) {
	$head  = kkp_b64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
	$body  = kkp_b64url( wp_json_encode( $claims ) );
	$input = $head . '.' . $body;
	$sig   = '';
	if ( ! openssl_sign( $input, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256 ) ) {
		return '';
	}
	return $input . '.' . kkp_b64url( $sig );
}

function kkp_google_ids( array $card ) {
	$s      = kkp_wallet_settings();
	$issuer = preg_replace( '/[^0-9]/', '', $s['google_issuer_id'] );
	$suffix = substr( md5( home_url() ), 0, 8 );
	return array(
		'class'  => $issuer . '.kkp_' . $suffix . '_' . $card['pass_id'],
		'object' => $issuer . '.kkp_' . $suffix . '_card_' . $card['id'],
	);
}

function kkp_google_text( $value ) {
	return array(
		'defaultValue' => array(
			'language' => 'cs',
			'value'    => (string) $value,
		),
	);
}

function kkp_google_object( array $card ) {
	$pass  = kkp_card_pass( $card );
	$look  = kkp_look( $pass['look'] );
	$ids   = kkp_google_ids( $card );
	$state = kkp_card_state( $card );
	$obj   = array(
		'id'                 => $ids['object'],
		'classId'            => $ids['class'],
		'state'              => in_array( $state, array( 'active', 'unused' ), true ) ? 'ACTIVE' : ( 'expired' === $state ? 'EXPIRED' : 'COMPLETED' ),
		'cardTitle'          => kkp_google_text( kkp_cafe_name( $card['owner_id'] ) ),
		'header'             => kkp_google_text( $pass['name'] ),
		'subheader'          => kkp_google_text( 'Permanentka' ),
		'hexBackgroundColor' => $look['bg'],
		'barcode'            => array(
			'type'          => 'QR_CODE',
			'value'         => $card['code'],
			'alternateText' => $card['code'],
		),
		'textModulesData'    => array(
			array(
				'id'     => 'zbyva',
				'header' => 'Zbývá',
				'body'   => $card['remaining'] . ' z ' . $card['total'],
			),
			array(
				'id'     => 'platnost',
				'header' => 'Platnost',
				'body'   => kkp_card_validity_text( $card ),
			),
		),
		'linksModuleData'    => array(
			'uris' => array(
				array(
					'id'          => 'karta',
					'uri'         => kkp_card_url( $card ),
					'description' => 'Permanentka a historie',
				),
			),
		),
	);
	$logo = get_site_icon_url( 192 );
	if ( $logo ) {
		$obj['logo'] = array( 'sourceUri' => array( 'uri' => $logo ) );
	}
	return $obj;
}

/** Adresa „Uložit do Google Wallet“. */
function kkp_google_save_url( array $card ) {
	$sa = kkp_google_sa();
	if ( ! $sa ) {
		return '';
	}
	$ids = kkp_google_ids( $card );
	$jwt = kkp_google_jwt(
		array(
			'iss'     => $sa['client_email'],
			'aud'     => 'google',
			'typ'     => 'savetowallet',
			'iat'     => time(),
			'origins' => array( home_url() ),
			'payload' => array(
				'genericClasses' => array( array( 'id' => $ids['class'] ) ),
				'genericObjects' => array( kkp_google_object( $card ) ),
			),
		),
		$sa
	);
	return $jwt ? 'https://pay.google.com/gp/v/save/' . $jwt : '';
}

/** OAuth token servisního účtu (uložený na 50 minut). */
function kkp_google_access_token() {
	$cached = get_transient( 'kkp_google_token' );
	if ( $cached ) {
		return $cached;
	}
	$sa = kkp_google_sa();
	if ( ! $sa ) {
		return '';
	}
	$now       = time();
	$assertion = kkp_google_jwt(
		array(
			'iss'   => $sa['client_email'],
			'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
			'aud'   => 'https://oauth2.googleapis.com/token',
			'iat'   => $now,
			'exp'   => $now + 3600,
		),
		$sa
	);
	$res = wp_remote_post(
		'https://oauth2.googleapis.com/token',
		array(
			'timeout' => 8,
			'body'    => array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $assertion,
			),
		)
	);
	$data = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $data['access_token'] ) ) {
		return '';
	}
	set_transient( 'kkp_google_token', $data['access_token'], 50 * MINUTE_IN_SECONDS );
	return $data['access_token'];
}

/** Po odečtu nebo úpravě přepíše kartu v Google Wallet (jen u karet, které si zákazník uložil). */
add_action(
	'kkp_card_changed',
	function ( $card ) {
		if ( empty( $card['wallet_google'] ) || ! kkp_google_wallet_ready() ) {
			return;
		}
		$token = kkp_google_access_token();
		if ( ! $token ) {
			return;
		}
		$obj = kkp_google_object( $card );
		wp_remote_request(
			'https://walletobjects.googleapis.com/walletobjects/v1/genericObject/' . rawurlencode( $obj['id'] ),
			array(
				'method'  => 'PATCH',
				'timeout' => 5,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'state'           => $obj['state'],
						'header'          => $obj['header'],
						'textModulesData' => $obj['textModulesData'],
					)
				),
			)
		);
	}
);
