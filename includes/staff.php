<?php
/**
 * Stránka pro obsluhu (/obsluha/<tajny-kod>/) a její REST API:
 * načtení karty, odečet položky, vydání permanentky (QR nebo e-mail, i jako dárek).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'template_redirect',
	function () {
		$token = get_query_var( 'kkp_staff_token' );
		if ( ! $token ) {
			return;
		}
		$owner = kkp_owner_by_staff_token( $token );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		if ( ! $owner ) {
			status_header( 404 );
			kkp_render_simple_page( 'Neplatný odkaz', 'Tento odkaz pro obsluhu neplatí. Požádejte majitele kavárny o nový.' );
			exit;
		}
		status_header( 200 );
		include KKP_DIR . 'templates/staff.php';
		exit;
	},
	1
);

/** Jednoduchá samostatná stránka s hláškou. */
function kkp_render_simple_page( $title, $text ) {
	?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title ); ?></title>
<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0b0b0b;color:#fff;font:16px/1.6 system-ui,sans-serif;padding:24px;text-align:center}h1{font-weight:400;font-size:28px;margin:0 0 8px}p{color:#a29d96;max-width:420px;margin:0 auto}</style>
</head>
<body><div><h1><?php echo esc_html( $title ); ?></h1><p><?php echo esc_html( $text ); ?></p></div></body>
</html>
	<?php
}

/** Data karty pro stránku obsluhy. */
function kkp_card_for_staff( array $card ) {
	$pass  = kkp_card_pass( $card );
	$state = kkp_card_state( $card );
	$today = $card['one_per_day'] && $card['last_used_at'] && wp_date( 'Y-m-d', strtotime( $card['last_used_at'] . ' UTC' ) ) === wp_date( 'Y-m-d' );
	return array(
		'id'         => $card['id'],
		'code'       => $card['code'],
		'name'       => $pass['name'],
		'remaining'  => $card['remaining'],
		'total'      => $card['total'],
		'items'      => $card['items'],
		'state'      => $state,
		'stateLabel' => kkp_state_label( $state ),
		'canRedeem'  => in_array( $state, array( 'active', 'unused' ), true ) && ! $today,
		'blocked'    => $today ? 'Dnes už byla položka odečtena. Tato permanentka platí jen na jednu položku denně.' : '',
		'validity'   => kkp_card_validity_text( $card ),
		'lastUsed'   => $card['last_used_at'] ? kkp_when( $card['last_used_at'] ) : '',
		'customer'   => $card['customer_name'] ? $card['customer_name'] : '',
	);
}

/* ---------------------------------------------------------------------
 * REST API
 * ------------------------------------------------------------------- */

add_action(
	'rest_api_init',
	function () {
		$base = '/staff/(?P<token>[A-Za-z0-9]{20,64})';
		register_rest_route(
			'kkp/v1',
			$base . '/lookup',
			array(
				'methods'             => 'POST',
				'callback'            => 'kkp_rest_lookup',
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'kkp/v1',
			$base . '/redeem',
			array(
				'methods'             => 'POST',
				'callback'            => 'kkp_rest_redeem',
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'kkp/v1',
			$base . '/issue',
			array(
				'methods'             => 'POST',
				'callback'            => 'kkp_rest_issue',
				'permission_callback' => '__return_true',
			)
		);
	}
);

/** Ověří odkaz obsluhy; vrací ID majitele nebo WP_Error. */
function kkp_rest_owner( WP_REST_Request $req, $bucket, $max ) {
	// Hádání odkazu: po 30 neplatných pokusech z jedné IP adresy hodinu nic.
	$bad_key = 'kkp_rl_' . md5( 'bad|' . kkp_client_ip() );
	if ( (int) get_transient( $bad_key ) >= 30 ) {
		return new WP_Error( 'limit', 'Příliš mnoho pokusů. Zkuste to později.', array( 'status' => 429 ) );
	}
	$owner = kkp_owner_by_staff_token( $req['token'] );
	if ( ! $owner ) {
		set_transient( $bad_key, (int) get_transient( $bad_key ) + 1, HOUR_IN_SECONDS );
		return new WP_Error( 'token', 'Odkaz pro obsluhu neplatí. Požádejte majitele o nový.', array( 'status' => 403 ) );
	}
	if ( kkp_rate_limited( $bucket . '|' . $req['token'], $max ) ) {
		return new WP_Error( 'limit', 'Příliš mnoho požadavků za hodinu. Zkuste to později.', array( 'status' => 429 ) );
	}
	return $owner;
}

function kkp_rest_lookup( WP_REST_Request $req ) {
	$owner = kkp_rest_owner( $req, 'lookup', 600 );
	if ( is_wp_error( $owner ) ) {
		return $owner;
	}
	$card = kkp_find_card( (string) $req->get_param( 'code' ), $owner );
	if ( ! $card ) {
		return new WP_Error( 'notfound', 'Karta nenalezena. Zkontrolujte kód.', array( 'status' => 404 ) );
	}
	return array( 'card' => kkp_card_for_staff( $card ) );
}

function kkp_rest_redeem( WP_REST_Request $req ) {
	$owner = kkp_rest_owner( $req, 'redeem', 600 );
	if ( is_wp_error( $owner ) ) {
		return $owner;
	}
	$card = kkp_get_card( absint( $req->get_param( 'card' ) ) );
	if ( ! $card || (int) $card['owner_id'] !== $owner ) {
		return new WP_Error( 'notfound', 'Karta nenalezena.', array( 'status' => 404 ) );
	}
	$res = kkp_redeem( $card, (string) $req->get_param( 'item' ), 'staff' );
	if ( is_wp_error( $res ) ) {
		$res->add_data( array( 'status' => 409 ) );
		return $res;
	}
	return array( 'card' => kkp_card_for_staff( $res ) );
}

function kkp_rest_issue( WP_REST_Request $req ) {
	$owner = kkp_rest_owner( $req, 'issue', 120 );
	if ( is_wp_error( $owner ) ) {
		return $owner;
	}
	$pass = kkp_get_pass( absint( $req->get_param( 'pass' ) ) );
	if ( ! $pass || (int) $pass['owner_id'] !== $owner || ! $pass['active'] ) {
		return new WP_Error( 'pass', 'Tuto permanentku nejde vydat.', array( 'status' => 404 ) );
	}
	$mode  = 'email' === $req->get_param( 'mode' ) ? 'email' : 'qr';
	$email = sanitize_email( (string) $req->get_param( 'email' ) );
	if ( 'email' === $mode && ! is_email( $email ) ) {
		return new WP_Error( 'email', 'Zadejte platný e-mail příjemce.', array( 'status' => 400 ) );
	}
	$gift = 'email' === $mode && rest_sanitize_boolean( $req->get_param( 'gift' ) );
	$card = kkp_create_card(
		$pass,
		array(
			'email'         => 'email' === $mode ? $email : '',
			'customer_name' => (string) $req->get_param( 'name' ),
			'gift'          => $gift,
			'gift_from'     => $gift ? (string) $req->get_param( 'from' ) : '',
			'gift_message'  => $gift ? (string) $req->get_param( 'message' ) : '',
			'paid'          => rest_sanitize_boolean( $req->get_param( 'paid' ) ),
			'actor'         => 'staff',
		)
	);
	if ( ! $card ) {
		return new WP_Error( 'db', 'Permanentku se nepodařilo vydat.', array( 'status' => 500 ) );
	}
	$sent = false;
	if ( 'email' === $mode ) {
		$sent = kkp_send_card_email( $card );
	}
	$url = kkp_card_url( $card );
	return array(
		'card' => kkp_card_for_staff( $card ),
		'url'  => $url,
		'qr'   => 'qr' === $mode ? kkp_qr( $url, 'png-datauri' ) : '',
		'sent' => $sent,
		'mail' => 'email' === $mode ? $email : '',
	);
}
