<?php
/**
 * Druhy permanentek (typ obsahu), jejich data, vzhledy karet,
 * databázové tabulky a tajný odkaz pro obsluhu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------------
 * Databáze
 * ------------------------------------------------------------------- */

function kkp_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'kkp_' . $name;
}

function kkp_install_db() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$cards   = kkp_table( 'cards' );
	$log     = kkp_table( 'log' );

	dbDelta(
		"CREATE TABLE {$cards} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			pass_id bigint(20) unsigned NOT NULL,
			owner_id bigint(20) unsigned NOT NULL,
			code varchar(20) NOT NULL,
			token varchar(64) NOT NULL,
			pass_name varchar(120) NOT NULL DEFAULT '',
			items text NULL,
			total int(11) NOT NULL DEFAULT 0,
			remaining int(11) NOT NULL DEFAULT 0,
			validity_days int(11) NOT NULL DEFAULT 0,
			one_per_day tinyint(1) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			paid tinyint(1) NOT NULL DEFAULT 0,
			price decimal(10,2) NOT NULL DEFAULT 0,
			email varchar(190) NOT NULL DEFAULT '',
			customer_name varchar(120) NOT NULL DEFAULT '',
			gift tinyint(1) NOT NULL DEFAULT 0,
			gift_from varchar(120) NOT NULL DEFAULT '',
			gift_message varchar(500) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			first_used_at datetime NULL,
			last_used_at datetime NULL,
			expires_at datetime NULL,
			wallet_google tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			UNIQUE KEY token (token),
			KEY pass_id (pass_id),
			KEY owner_id (owner_id)
		) {$charset};"
	);

	dbDelta(
		"CREATE TABLE {$log} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			card_id bigint(20) unsigned NOT NULL,
			owner_id bigint(20) unsigned NOT NULL,
			type varchar(20) NOT NULL,
			item varchar(120) NOT NULL DEFAULT '',
			delta int(11) NOT NULL DEFAULT 0,
			note varchar(255) NOT NULL DEFAULT '',
			actor varchar(20) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY card_id (card_id),
			KEY owner_created (owner_id,created_at)
		) {$charset};"
	);

	update_option( 'kkp_db_version', KKP_DB_VERSION );
}

/* ---------------------------------------------------------------------
 * Typ obsahu „permanentka“ (druh permanentky)
 * ------------------------------------------------------------------- */

add_action( 'init', 'kkp_register_post_type' );

function kkp_register_post_type() {
	register_post_type(
		KKP_POST_TYPE,
		array(
			'labels'          => array(
				'name'          => 'Permanentky',
				'singular_name' => 'Permanentka',
				'menu_name'     => 'Permanentky',
				'all_items'     => 'Všechny permanentky',
				'edit_item'     => 'Upravit permanentku',
				'search_items'  => 'Hledat permanentky',
				'not_found'     => 'Žádné permanentky',
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => true,
			'show_in_rest'    => false,
			'menu_icon'       => 'dashicons-tickets-alt',
			'supports'        => array( 'title', 'author' ),
			'capability_type' => 'post',
			'capabilities'    => array( 'create_posts' => 'do_not_allow' ),
			'map_meta_cap'    => true,
		)
	);
}

/** Vzhledy karty: pozadí a barva písma. */
function kkp_looks() {
	return array(
		'kava'   => array( 'label' => 'Káva', 'bg' => '#2a1d14', 'ink' => '#f3e6d6' ),
		'zlata'  => array( 'label' => 'Zlatá', 'bg' => '#c9a27e', 'ink' => '#0b0b0b' ),
		'noc'    => array( 'label' => 'Noc', 'bg' => '#151515', 'ink' => '#ffffff' ),
		'mleko'  => array( 'label' => 'Mléko', 'bg' => '#f4efe8', 'ink' => '#1b1410' ),
		'salvej' => array( 'label' => 'Šalvěj', 'bg' => '#3d4a3a', 'ink' => '#eef2e6' ),
		'bordo'  => array( 'label' => 'Bordó', 'bg' => '#4a1f24', 'ink' => '#f6e2e0' ),
	);
}

function kkp_look( $key ) {
	$looks = kkp_looks();
	return isset( $looks[ $key ] ) ? $looks[ $key ] : $looks['kava'];
}

function kkp_pass_defaults() {
	return array(
		'name'        => '',
		'description' => '',
		'items'       => array(),
		'count'       => 10,
		'bonus'       => 0,
		'price'       => 0,
		'validity'    => 'days',
		'days'        => 180,
		'one_per_day' => false,
		'look'        => 'kava',
		'active'      => true,
	);
}

function kkp_sanitize_pass( $raw ) {
	$d   = kkp_pass_defaults();
	$raw = is_array( $raw ) ? $raw : array();

	$d['name']        = isset( $raw['name'] ) ? mb_substr( sanitize_text_field( $raw['name'] ), 0, 80 ) : '';
	$d['description'] = isset( $raw['description'] ) ? mb_substr( sanitize_text_field( $raw['description'] ), 0, 200 ) : '';

	$items = isset( $raw['items'] ) ? $raw['items'] : array();
	if ( is_string( $items ) ) {
		$items = preg_split( '/[\r\n]+/', $items );
	}
	$clean = array();
	foreach ( (array) $items as $it ) {
		$it = mb_substr( sanitize_text_field( $it ), 0, 60 );
		if ( '' !== $it && ! in_array( $it, $clean, true ) ) {
			$clean[] = $it;
		}
	}
	$d['items'] = array_slice( $clean, 0, 30 );

	$d['count']       = isset( $raw['count'] ) ? max( 1, min( 500, absint( $raw['count'] ) ) ) : 10;
	$d['bonus']       = isset( $raw['bonus'] ) ? max( 0, min( 100, absint( $raw['bonus'] ) ) ) : 0;
	$d['price']       = isset( $raw['price'] ) ? max( 0, round( (float) str_replace( ',', '.', (string) $raw['price'] ), 2 ) ) : 0;
	$d['validity']    = isset( $raw['validity'] ) && 'none' === $raw['validity'] ? 'none' : 'days';
	$d['days']        = isset( $raw['days'] ) ? max( 1, min( 3650, absint( $raw['days'] ) ) ) : 180;
	$d['one_per_day'] = ! empty( $raw['one_per_day'] );
	$d['look']        = isset( $raw['look'] ) && array_key_exists( $raw['look'], kkp_looks() ) ? $raw['look'] : 'kava';
	$d['active']      = ! empty( $raw['active'] );
	return $d;
}

function kkp_get_pass( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post || KKP_POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
		return null;
	}
	$data = get_post_meta( $post_id, KKP_META, true );
	$data = array_merge( kkp_pass_defaults(), is_array( $data ) ? $data : array() );
	$data['id']       = (int) $post_id;
	$data['owner_id'] = (int) $post->post_author;
	if ( '' === $data['name'] ) {
		$data['name'] = $post->post_title;
	}
	return $data;
}

function kkp_pass_total( array $pass ) {
	return (int) $pass['count'] + (int) $pass['bonus'];
}

/** Popis obsahu permanentky, např. „11× Espresso, Cappuccino nebo Flat white“. */
function kkp_pass_summary( array $pass ) {
	$n     = kkp_pass_total( $pass );
	$items = $pass['items'];
	if ( ! $items ) {
		return $n . '× položka';
	}
	if ( count( $items ) > 1 ) {
		$last = array_pop( $items );
		return $n . '× ' . implode( ', ', $items ) . ' nebo ' . $last;
	}
	return $n . '× ' . $items[0];
}

function kkp_pass_validity_text( array $pass ) {
	return 'none' === $pass['validity'] ? 'bez omezení platnosti' : $pass['days'] . ' dní od prvního použití';
}

/** Druhy permanentek uživatele. */
function kkp_user_passes( $user_id, $only_active = false ) {
	$posts = get_posts(
		array(
			'post_type'      => KKP_POST_TYPE,
			'post_status'    => 'publish',
			'author'         => (int) $user_id,
			'posts_per_page' => KKP_MAX_PASSES,
			'orderby'        => 'menu_order date',
			'order'          => 'ASC',
		)
	);
	$out = array();
	foreach ( $posts as $p ) {
		$pass = kkp_get_pass( $p->ID );
		if ( $pass && ( ! $only_active || $pass['active'] ) ) {
			$out[] = $pass;
		}
	}
	return $out;
}

function kkp_user_owns_pass( $pass_id, $user_id = 0 ) {
	$user_id = $user_id ? $user_id : get_current_user_id();
	$pass    = kkp_get_pass( $pass_id );
	return $pass && $user_id && (int) $pass['owner_id'] === (int) $user_id;
}

function kkp_save_pass( $pass_id, $user_id, array $data ) {
	$args = array(
		'post_type'   => KKP_POST_TYPE,
		'post_status' => 'publish',
		'post_title'  => $data['name'],
		'post_author' => (int) $user_id,
	);
	if ( $pass_id ) {
		$args['ID'] = (int) $pass_id;
		$id         = wp_update_post( $args, true );
	} else {
		$id = wp_insert_post( $args, true );
	}
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	update_post_meta( $id, KKP_META, $data );
	return (int) $id;
}

/* ---------------------------------------------------------------------
 * Tajný odkaz pro obsluhu
 * ------------------------------------------------------------------- */

function kkp_staff_token( $user_id, $create = true ) {
	$token = (string) get_user_meta( $user_id, '_kkp_staff_token', true );
	if ( '' === $token && $create ) {
		$token = kkp_regenerate_staff_token( $user_id );
	}
	return $token;
}

function kkp_regenerate_staff_token( $user_id ) {
	$token = wp_generate_password( 24, false, false );
	update_user_meta( $user_id, '_kkp_staff_token', $token );
	return $token;
}

function kkp_staff_url( $user_id ) {
	return home_url( user_trailingslashit( KKP_STAFF_SLUG . '/' . kkp_staff_token( $user_id ) ) );
}

/** Majitel podle tajného kódu obsluhy (0 = neplatný odkaz). */
function kkp_owner_by_staff_token( $token ) {
	if ( ! is_string( $token ) || ! preg_match( '/^[A-Za-z0-9]{20,64}$/', $token ) ) {
		return 0;
	}
	$users = get_users(
		array(
			'meta_key'   => '_kkp_staff_token', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => $token, // phpcs:ignore WordPress.DB.SlowDBQuery
			'number'     => 1,
			'fields'     => 'ID',
		)
	);
	return $users ? (int) $users[0] : 0;
}

/** Název kavárny majitele (zobrazuje se na kartě a v e-mailech). */
function kkp_cafe_name( $user_id ) {
	$name = (string) get_user_meta( $user_id, '_kkp_cafe_name', true );
	if ( '' === $name ) {
		$name = (string) get_user_meta( $user_id, 'billing_company', true );
	}
	if ( '' === $name ) {
		$name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}
	return apply_filters( 'kkp_cafe_name', $name, $user_id );
}

/* ---------------------------------------------------------------------
 * Pomocné funkce
 * ------------------------------------------------------------------- */

function kkp_now() {
	return current_time( 'mysql', true );
}

/** Datum z UTC (DB) v časovém pásmu webu. */
function kkp_date( $utc, $format = 'j. n. Y' ) {
	if ( ! $utc ) {
		return '';
	}
	return wp_date( $format, strtotime( $utc . ' UTC' ) );
}

/** „dnes 9:14“, „včera 16:40“, jinak „5. 12. 15:30“. */
function kkp_when( $utc ) {
	if ( ! $utc ) {
		return '—';
	}
	$ts    = strtotime( $utc . ' UTC' );
	$day   = wp_date( 'Y-m-d', $ts );
	$today = wp_date( 'Y-m-d' );
	if ( $day === $today ) {
		return 'dnes ' . wp_date( 'G:i', $ts );
	}
	if ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $day ) {
		return 'včera ' . wp_date( 'G:i', $ts );
	}
	return wp_date( 'j. n. G:i', $ts );
}

function kkp_price( $amount ) {
	$amount = (float) $amount;
	$dec    = floor( $amount ) == $amount ? 0 : 2; // phpcs:ignore WordPress.PHP.StrictComparisons
	return number_format( $amount, $dec, ',', ' ' ) . ' Kč';
}

function kkp_client_ip() {
	return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
}

/** Jednoduchý limit počtu akcí za hodinu. */
function kkp_rate_limited( $bucket, $max ) {
	$key   = 'kkp_rl_' . md5( $bucket );
	$count = (int) get_transient( $key );
	if ( $count >= $max ) {
		return true;
	}
	set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	return false;
}
