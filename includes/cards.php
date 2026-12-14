<?php
/**
 * Vydané permanentky (karty zákazníků): vydání, odečet, úpravy a historie.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Kód karty ve tvaru KK-7F3Q-92 (bez snadno zaměnitelných znaků). */
function kkp_generate_code() {
	global $wpdb;
	$alpha = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	for ( $i = 0; $i < 20; $i++ ) {
		$mid = '';
		for ( $j = 0; $j < 4; $j++ ) {
			$mid .= $alpha[ random_int( 0, strlen( $alpha ) - 1 ) ];
		}
		$code = 'KK-' . $mid . '-' . str_pad( (string) random_int( 0, 99 ), 2, '0', STR_PAD_LEFT );
		$hit  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . kkp_table( 'cards' ) . ' WHERE code = %s', $code ) ); // phpcs:ignore WordPress.DB
		if ( ! $hit ) {
			return $code;
		}
	}
	return 'KK-' . strtoupper( wp_generate_password( 8, false, false ) );
}

/** Normalizuje kód zadaný ručně („kk7f3q92“ → „KK-7F3Q-92“). */
function kkp_normalize_code( $code ) {
	$c = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
	if ( preg_match( '/^KK([A-Z0-9]{4})(\d{2})$/', $c, $m ) ) {
		return 'KK-' . $m[1] . '-' . $m[2];
	}
	return strtoupper( trim( (string) $code ) );
}

/**
 * Vydá novou kartu.
 *
 * @param array $pass Druh permanentky (kkp_get_pass).
 * @param array $args email, customer_name, gift, gift_from, gift_message, paid.
 * @return array|null Řádek karty.
 */
function kkp_create_card( array $pass, array $args = array() ) {
	global $wpdb;
	$total = kkp_pass_total( $pass );
	$row   = array(
		'pass_id'       => (int) $pass['id'],
		'owner_id'      => (int) $pass['owner_id'],
		'code'          => kkp_generate_code(),
		'token'         => wp_generate_password( 32, false, false ),
		'pass_name'     => $pass['name'],
		'items'         => wp_json_encode( array_values( $pass['items'] ) ),
		'total'         => $total,
		'remaining'     => $total,
		'validity_days' => 'none' === $pass['validity'] ? 0 : (int) $pass['days'],
		'one_per_day'   => $pass['one_per_day'] ? 1 : 0,
		'status'        => 'active',
		'paid'          => empty( $args['paid'] ) ? 0 : 1,
		'price'         => (float) $pass['price'],
		'email'         => isset( $args['email'] ) ? sanitize_email( $args['email'] ) : '',
		'customer_name' => isset( $args['customer_name'] ) ? mb_substr( sanitize_text_field( $args['customer_name'] ), 0, 120 ) : '',
		'gift'          => empty( $args['gift'] ) ? 0 : 1,
		'gift_from'     => isset( $args['gift_from'] ) ? mb_substr( sanitize_text_field( $args['gift_from'] ), 0, 120 ) : '',
		'gift_message'  => isset( $args['gift_message'] ) ? mb_substr( sanitize_textarea_field( $args['gift_message'] ), 0, 500 ) : '',
		'created_at'    => kkp_now(),
	);
	if ( ! $wpdb->insert( kkp_table( 'cards' ), $row ) ) { // phpcs:ignore WordPress.DB
		return null;
	}
	$card = kkp_get_card( (int) $wpdb->insert_id );
	$note = $row['paid'] ? 'zaplaceno ' . kkp_price( $row['price'] ) : 'nezaplaceno';
	if ( $row['email'] ) {
		$note .= ', e-mailem na ' . $row['email'] . ( $row['gift'] ? ' (dárek)' : '' );
	}
	kkp_log( $card, 'issue', '', 0, $note, isset( $args['actor'] ) ? $args['actor'] : 'staff' );
	return $card;
}

function kkp_prepare_card( $row ) {
	if ( ! $row ) {
		return null;
	}
	$row          = (array) $row;
	$row['items'] = json_decode( (string) $row['items'], true );
	$row['items'] = is_array( $row['items'] ) ? $row['items'] : array();
	foreach ( array( 'id', 'pass_id', 'owner_id', 'total', 'remaining', 'validity_days', 'one_per_day', 'paid', 'gift', 'wallet_google' ) as $k ) {
		$row[ $k ] = (int) $row[ $k ];
	}
	return $row;
}

function kkp_get_card( $id ) {
	global $wpdb;
	return kkp_prepare_card( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . kkp_table( 'cards' ) . ' WHERE id = %d', $id ) ) ); // phpcs:ignore WordPress.DB
}

function kkp_get_card_by_token( $token ) {
	global $wpdb;
	if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{20,64}$/', $token ) ) {
		return null;
	}
	return kkp_prepare_card( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . kkp_table( 'cards' ) . ' WHERE token = %s', $token ) ) ); // phpcs:ignore WordPress.DB
}

/** Karta podle kódu, jen v rámci jednoho majitele. */
function kkp_get_card_by_code( $code, $owner_id ) {
	global $wpdb;
	return kkp_prepare_card(
		$wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . kkp_table( 'cards' ) . ' WHERE code = %s AND owner_id = %d', kkp_normalize_code( $code ), $owner_id ) ) // phpcs:ignore WordPress.DB
	);
}

/**
 * Najde kartu z toho, co obsluha načetla nebo napsala:
 * kód karty, nebo odkaz na stránku permanentky.
 */
function kkp_find_card( $input, $owner_id ) {
	$input = trim( (string) $input );
	if ( preg_match( '#/' . preg_quote( KKP_CARD_SLUG, '#' ) . '/([A-Za-z0-9]{20,64})#', $input, $m ) ) {
		$card = kkp_get_card_by_token( $m[1] );
		return $card && (int) $card['owner_id'] === (int) $owner_id ? $card : null;
	}
	if ( preg_match( '/KK-?[A-Z0-9]{4}-?\d{2}/i', $input, $m ) ) {
		$input = $m[0];
	}
	return kkp_get_card_by_code( $input, $owner_id );
}

function kkp_card_url( array $card ) {
	return home_url( user_trailingslashit( KKP_CARD_SLUG . '/' . $card['token'] ) );
}

/** Stav karty: active | unused (aktivní, dosud nepoužitá) | used | expired | void */
function kkp_card_state( array $card ) {
	if ( 'void' === $card['status'] ) {
		return 'void';
	}
	if ( $card['remaining'] <= 0 ) {
		return 'used';
	}
	if ( $card['expires_at'] && strtotime( $card['expires_at'] . ' UTC' ) < time() ) {
		return 'expired';
	}
	return $card['first_used_at'] ? 'active' : 'unused';
}

function kkp_state_label( $state ) {
	$labels = array(
		'active'  => 'Aktivní',
		'unused'  => 'Aktivní, zatím nepoužitá',
		'used'    => 'Vyčerpaná',
		'expired' => 'Prošlá',
		'void'    => 'Zneplatněná',
	);
	return isset( $labels[ $state ] ) ? $labels[ $state ] : $state;
}

/** Text o platnosti, např. „platí do 3. 6. 2027“. */
function kkp_card_validity_text( array $card ) {
	if ( ! $card['validity_days'] ) {
		return 'bez omezení platnosti';
	}
	if ( ! $card['expires_at'] ) {
		return $card['validity_days'] . ' dní od prvního použití';
	}
	$prefix = strtotime( $card['expires_at'] . ' UTC' ) < time() ? 'platila do ' : 'platí do ';
	return $prefix . kkp_date( $card['expires_at'] );
}

/** Název druhu permanentky (živý, nebo uložený při vydání). */
function kkp_card_pass( array $card ) {
	$pass = kkp_get_pass( $card['pass_id'] );
	if ( ! $pass ) {
		$pass         = kkp_pass_defaults();
		$pass['id']   = $card['pass_id'];
		$pass['name'] = $card['pass_name'];
	}
	return $pass;
}

/**
 * Odečte jednu položku.
 *
 * @return array|WP_Error Aktualizovaná karta.
 */
function kkp_redeem( array $card, $item = '', $actor = 'staff' ) {
	global $wpdb;
	$state = kkp_card_state( $card );
	if ( 'void' === $state ) {
		return new WP_Error( 'void', 'Karta byla zneplatněna.' );
	}
	if ( 'used' === $state ) {
		return new WP_Error( 'used', 'Na kartě už nic nezbývá.' );
	}
	if ( 'expired' === $state ) {
		return new WP_Error( 'expired', 'Platnost karty skončila ' . kkp_date( $card['expires_at'] ) . '.' );
	}
	if ( $card['one_per_day'] && $card['last_used_at'] && wp_date( 'Y-m-d', strtotime( $card['last_used_at'] . ' UTC' ) ) === wp_date( 'Y-m-d' ) ) {
		return new WP_Error( 'today', 'Dnes už byla položka odečtena. Tato permanentka platí jen na jednu položku denně.' );
	}
	$item = mb_substr( sanitize_text_field( (string) $item ), 0, 120 );
	if ( $card['items'] && '' !== $item && ! in_array( $item, $card['items'], true ) ) {
		return new WP_Error( 'item', 'Tuto položku permanentka nezahrnuje.' );
	}
	if ( '' === $item && 1 === count( $card['items'] ) ) {
		$item = $card['items'][0];
	}

	$now   = kkp_now();
	$table = kkp_table( 'cards' );
	// Atomický odečet: dvě souběžná načtení neodečtou víc, než na kartě zbývá.
	$done = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET remaining = remaining - 1, last_used_at = %s WHERE id = %d AND remaining > 0 AND status = 'active'", $now, $card['id'] ) ); // phpcs:ignore WordPress.DB
	if ( ! $done ) {
		return new WP_Error( 'used', 'Na kartě už nic nezbývá.' );
	}
	if ( ! $card['first_used_at'] ) {
		if ( $card['validity_days'] ) {
			$expires = gmdate( 'Y-m-d H:i:s', time() + $card['validity_days'] * DAY_IN_SECONDS );
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET first_used_at = %s, expires_at = %s WHERE id = %d AND first_used_at IS NULL", $now, $expires, $card['id'] ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET first_used_at = %s WHERE id = %d AND first_used_at IS NULL", $now, $card['id'] ) ); // phpcs:ignore WordPress.DB
		}
	}
	$card = kkp_get_card( $card['id'] );
	kkp_log( $card, 'redeem', $item, -1, '', $actor );
	do_action( 'kkp_card_changed', $card );
	return $card;
}

/** Majitel ručně nastaví zůstatek. */
function kkp_adjust_card( array $card, $remaining, $note = '' ) {
	global $wpdb;
	$remaining = max( 0, min( 1000, (int) $remaining ) );
	$delta     = $remaining - $card['remaining'];
	if ( 0 === $delta ) {
		return $card;
	}
	$wpdb->update( kkp_table( 'cards' ), array( 'remaining' => $remaining ), array( 'id' => $card['id'] ) ); // phpcs:ignore WordPress.DB
	$card = kkp_get_card( $card['id'] );
	kkp_log( $card, 'adjust', '', $delta, $note ? $note : 'zůstatek nastaven na ' . $remaining, 'owner' );
	do_action( 'kkp_card_changed', $card );
	return $card;
}

function kkp_void_card( array $card ) {
	global $wpdb;
	$wpdb->update( kkp_table( 'cards' ), array( 'status' => 'void' ), array( 'id' => $card['id'] ) ); // phpcs:ignore WordPress.DB
	$card = kkp_get_card( $card['id'] );
	kkp_log( $card, 'void', '', 0, '', 'owner' );
	do_action( 'kkp_card_changed', $card );
	return $card;
}

function kkp_log( array $card, $type, $item = '', $delta = 0, $note = '', $actor = 'staff' ) {
	global $wpdb;
	$wpdb->insert( // phpcs:ignore WordPress.DB
		kkp_table( 'log' ),
		array(
			'card_id'    => $card['id'],
			'owner_id'   => $card['owner_id'],
			'type'       => $type,
			'item'       => (string) $item,
			'delta'      => (int) $delta,
			'note'       => mb_substr( (string) $note, 0, 255 ),
			'actor'      => $actor,
			'created_at' => kkp_now(),
		)
	);
}

function kkp_card_log( $card_id, $limit = 50 ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . kkp_table( 'log' ) . ' WHERE card_id = %d ORDER BY id DESC LIMIT %d', $card_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
}

/** Lidský popis záznamu historie. */
function kkp_log_text( array $e ) {
	switch ( $e['type'] ) {
		case 'issue':
			return 'Vydáno' . ( $e['note'] ? ', ' . $e['note'] : '' );
		case 'redeem':
			return 'Odečteno' . ( $e['item'] ? ': ' . $e['item'] : ' 1 položka' );
		case 'adjust':
			return 'Upraven zůstatek (' . ( $e['delta'] > 0 ? '+' : '' ) . (int) $e['delta'] . ')' . ( $e['note'] ? ': ' . $e['note'] : '' );
		case 'void':
			return 'Karta zneplatněna';
		case 'resend':
			return 'Odkaz znovu odeslán' . ( $e['note'] ? ' na ' . $e['note'] : '' );
	}
	return $e['type'];
}

function kkp_actor_label( $actor ) {
	return 'owner' === $actor ? 'Majitel' : 'Obsluha';
}

/**
 * Karty jednoho druhu permanentky.
 *
 * @param string $filter active | used | expired | void | all
 */
function kkp_list_cards( $pass_id, $owner_id, $filter = 'active', $search = '', $limit = 200 ) {
	global $wpdb;
	$table = kkp_table( 'cards' );
	$where = $wpdb->prepare( 'pass_id = %d AND owner_id = %d', $pass_id, $owner_id );
	$now   = kkp_now();
	switch ( $filter ) {
		case 'used':
			$where .= " AND status = 'active' AND remaining <= 0";
			break;
		case 'expired':
			$where .= $wpdb->prepare( " AND status = 'active' AND remaining > 0 AND expires_at IS NOT NULL AND expires_at < %s", $now );
			break;
		case 'void':
			$where .= " AND status = 'void'";
			break;
		case 'all':
			break;
		default:
			$where .= $wpdb->prepare( " AND status = 'active' AND remaining > 0 AND (expires_at IS NULL OR expires_at >= %s)", $now );
	}
	if ( '' !== $search ) {
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$where .= $wpdb->prepare( ' AND (code LIKE %s OR email LIKE %s OR customer_name LIKE %s)', $like, $like, $like );
	}
	$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE {$where} ORDER BY COALESCE(last_used_at, created_at) DESC LIMIT " . (int) $limit ); // phpcs:ignore WordPress.DB
	return array_map( 'kkp_prepare_card', $rows );
}

/** Počty karet jednoho druhu: [aktivní, vydané celkem]. */
function kkp_pass_counts( $pass_id ) {
	global $wpdb;
	$table = kkp_table( 'cards' );
	$row   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS issued, SUM(status = 'active' AND remaining > 0 AND (expires_at IS NULL OR expires_at >= %s)) AS active FROM {$table} WHERE pass_id = %d", kkp_now(), $pass_id ) ); // phpcs:ignore WordPress.DB
	return array( (int) ( $row ? $row->active : 0 ), (int) ( $row ? $row->issued : 0 ) );
}

/** Souhrnná čísla majitele. */
function kkp_owner_stats( $owner_id ) {
	global $wpdb;
	$cards = kkp_table( 'cards' );
	$log   = kkp_table( 'log' );
	$now   = kkp_now();
	$month = get_gmt_from_date( wp_date( 'Y-m-01 00:00:00' ) );
	return array(
		'active'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cards} WHERE owner_id = %d AND status = 'active' AND remaining > 0 AND (expires_at IS NULL OR expires_at >= %s)", $owner_id, $now ) ), // phpcs:ignore WordPress.DB
		'redeemed' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$log} WHERE owner_id = %d AND type = 'redeem' AND created_at >= %s", $owner_id, $month ) ), // phpcs:ignore WordPress.DB
		'issued'   => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$cards} WHERE owner_id = %d AND created_at >= %s", $owner_id, $month ) ), // phpcs:ignore WordPress.DB
	);
}
