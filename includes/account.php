<?php
/**
 * WooCommerce → Můj účet → Moje permanentky.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'init',
	function () {
		add_rewrite_endpoint( KKP_ENDPOINT, EP_ROOT | EP_PAGES );
	}
);

add_filter(
	'woocommerce_get_query_vars',
	function ( $vars ) {
		$vars[ KKP_ENDPOINT ] = KKP_ENDPOINT;
		return $vars;
	}
);

/** Položka v menu účtu – před „Odhlásit“. */
add_filter(
	'woocommerce_account_menu_items',
	function ( $items ) {
		$new = array();
		foreach ( $items as $key => $label ) {
			if ( 'customer-logout' === $key ) {
				$new[ KKP_ENDPOINT ] = 'Moje permanentky';
			}
			$new[ $key ] = $label;
		}
		if ( ! isset( $new[ KKP_ENDPOINT ] ) ) {
			$new[ KKP_ENDPOINT ] = 'Moje permanentky';
		}
		return $new;
	}
);

add_filter(
	'woocommerce_endpoint_' . KKP_ENDPOINT . '_title',
	function () {
		return 'Moje permanentky';
	}
);

add_action( 'woocommerce_account_' . KKP_ENDPOINT . '_endpoint', 'kkp_account_page' );

function kkp_account_url( $args = array() ) {
	$url = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( KKP_ENDPOINT ) : home_url( '/' );
	return $args ? add_query_arg( $args, $url ) : $url;
}

function kkp_enqueue_account() {
	wp_enqueue_style( 'kkp-account', KKP_URL . 'assets/account.css', array(), KKP_VERSION );
	wp_enqueue_script( 'kkp-account', KKP_URL . 'assets/account.js', array(), KKP_VERSION, true );
}

/* ---------------------------------------------------------------------
 * Akce (POST)
 * ------------------------------------------------------------------- */

add_action( 'template_redirect', 'kkp_handle_account_actions', 5 );

function kkp_redirect( $args ) {
	wp_safe_redirect( kkp_account_url( $args ) );
	exit;
}

function kkp_handle_account_actions() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['kkp_action'] ) ) {
		return;
	}
	if ( ! is_user_logged_in() ) {
		return;
	}
	$action = sanitize_key( wp_unslash( $_POST['kkp_action'] ) );
	if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'kkp_' . $action ) ) {
		kkp_redirect( array( 'kkp_msg' => 'error' ) );
	}
	$user_id = get_current_user_id();

	switch ( $action ) {
		case 'save_pass':
			$id = isset( $_POST['kkp_id'] ) ? absint( $_POST['kkp_id'] ) : 0;
			if ( $id && ! kkp_user_owns_pass( $id, $user_id ) ) {
				kkp_redirect( array( 'kkp_msg' => 'error' ) );
			}
			if ( ! $id && count( kkp_user_passes( $user_id ) ) >= KKP_MAX_PASSES ) {
				kkp_redirect( array( 'kkp_msg' => 'limit' ) );
			}
			$raw  = isset( $_POST['kkp'] ) ? wp_unslash( $_POST['kkp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$data = kkp_sanitize_pass( $raw );
			if ( '' === $data['name'] ) {
				$data['name'] = 'Permanentka';
			}
			$id = kkp_save_pass( $id, $user_id, $data );
			kkp_redirect( array( 'kkp_msg' => $id ? 'saved' : 'error' ) );
			break;

		case 'delete_pass':
			$id = isset( $_POST['kkp_id'] ) ? absint( $_POST['kkp_id'] ) : 0;
			if ( ! kkp_user_owns_pass( $id, $user_id ) ) {
				kkp_redirect( array( 'kkp_msg' => 'error' ) );
			}
			list( $active ) = kkp_pass_counts( $id );
			if ( $active > 0 ) {
				kkp_redirect( array( 'kkp_msg' => 'hasactive' ) );
			}
			wp_trash_post( $id );
			kkp_redirect( array( 'kkp_msg' => 'deleted' ) );
			break;

		case 'regen_staff':
			kkp_regenerate_staff_token( $user_id );
			kkp_redirect( array( 'kkp_msg' => 'newlink' ) );
			break;

		case 'save_cafe':
			$name = isset( $_POST['kkp_cafe'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['kkp_cafe'] ) ), 0, 80 ) : '';
			update_user_meta( $user_id, '_kkp_cafe_name', $name );
			kkp_redirect( array( 'kkp_msg' => 'saved' ) );
			break;

		case 'card_adjust':
		case 'card_resend':
		case 'card_void':
			$card = isset( $_POST['kkp_card'] ) ? kkp_get_card( absint( $_POST['kkp_card'] ) ) : null;
			if ( ! $card || (int) $card['owner_id'] !== $user_id ) {
				kkp_redirect( array( 'kkp_msg' => 'error' ) );
			}
			$back = array(
				'kkp_cards' => $card['pass_id'],
				'kkp_card'  => $card['id'],
			);
			if ( 'card_adjust' === $action ) {
				$remaining = isset( $_POST['kkp_remaining'] ) ? absint( $_POST['kkp_remaining'] ) : $card['remaining'];
				$note      = isset( $_POST['kkp_note'] ) ? sanitize_text_field( wp_unslash( $_POST['kkp_note'] ) ) : '';
				kkp_adjust_card( $card, $remaining, $note );
				$back['kkp_msg'] = 'saved';
			} elseif ( 'card_resend' === $action ) {
				$email = isset( $_POST['kkp_email'] ) ? sanitize_email( wp_unslash( $_POST['kkp_email'] ) ) : '';
				$email = $email ? $email : $card['email'];
				if ( ! is_email( $email ) ) {
					$back['kkp_msg'] = 'bademail';
				} else {
					if ( $email !== $card['email'] ) {
						global $wpdb;
						$wpdb->update( kkp_table( 'cards' ), array( 'email' => $email ), array( 'id' => $card['id'] ) ); // phpcs:ignore WordPress.DB
						$card['email'] = $email;
					}
					$sent = kkp_send_card_email( $card, $email );
					kkp_log( $card, 'resend', '', 0, $email, 'owner' );
					$back['kkp_msg'] = $sent ? 'sent' : 'mailfail';
				}
			} else {
				kkp_void_card( $card );
				$back['kkp_msg'] = 'voided';
			}
			kkp_redirect( $back );
			break;
	}
}

function kkp_render_message() {
	$msg  = isset( $_GET['kkp_msg'] ) ? sanitize_key( $_GET['kkp_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$list = array(
		'saved'     => array( 'ok', 'Uloženo.' ),
		'deleted'   => array( 'ok', 'Permanentka byla smazána.' ),
		'newlink'   => array( 'ok', 'Odkaz pro obsluhu je nový. Starý přestal platit, pošlete obsluze nový.' ),
		'sent'      => array( 'ok', 'Odkaz na permanentku byl odeslán.' ),
		'voided'    => array( 'ok', 'Karta byla zneplatněna.' ),
		'limit'     => array( 'error', 'Dosáhli jste maximálního počtu permanentek (' . (int) KKP_MAX_PASSES . ').' ),
		'hasactive' => array( 'error', 'Permanentku nejde smazat, zákazníci ji ještě mají aktivní. Místo smazání ji v úpravách přestaňte vydávat.' ),
		'bademail'  => array( 'error', 'Zadejte platný e-mail.' ),
		'mailfail'  => array( 'error', 'E-mail se nepodařilo odeslat.' ),
		'error'     => array( 'error', 'Něco se nepovedlo. Zkuste to prosím znovu.' ),
	);
	if ( ! isset( $list[ $msg ] ) ) {
		return '';
	}
	return '<div class="kkp-notice kkp-notice-' . esc_attr( $list[ $msg ][0] ) . '">' . esc_html( $list[ $msg ][1] ) . '</div>';
}

/* ---------------------------------------------------------------------
 * Stránky
 * ------------------------------------------------------------------- */

function kkp_account_page() {
	kkp_enqueue_account();
	$user_id = get_current_user_id();
	// phpcs:disable WordPress.Security.NonceVerification
	echo '<div class="kkp-wrap">';
	echo kkp_render_message(); // phpcs:ignore WordPress.Security.EscapeOutput
	if ( isset( $_GET['kkp_edit'] ) ) {
		$id = 'new' === $_GET['kkp_edit'] ? 0 : absint( $_GET['kkp_edit'] );
		if ( $id && ! kkp_user_owns_pass( $id, $user_id ) ) {
			echo '<div class="kkp-notice kkp-notice-error">Tato permanentka nebyla nalezena.</div>';
		} else {
			kkp_render_editor( $id, $user_id );
		}
	} elseif ( isset( $_GET['kkp_cards'] ) ) {
		$id = absint( $_GET['kkp_cards'] );
		if ( ! kkp_user_owns_pass( $id, $user_id ) ) {
			echo '<div class="kkp-notice kkp-notice-error">Tato permanentka nebyla nalezena.</div>';
		} else {
			kkp_render_cards( $id, $user_id );
		}
	} else {
		kkp_render_list( $user_id );
	}
	echo '</div>';
	// phpcs:enable
}

function kkp_form_open( $action ) {
	return '<form method="post" action="' . esc_url( kkp_account_url() ) . '"><input type="hidden" name="kkp_action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( 'kkp_' . $action, '_wpnonce', true, false );
}

/** Seznam permanentek + odkaz pro obsluhu. */
function kkp_render_list( $user_id ) {
	$passes    = kkp_user_passes( $user_id );
	$staff_url = kkp_staff_url( $user_id );
	$stats     = kkp_owner_stats( $user_id );
	$qr        = kkp_qr( $staff_url, 'png-datauri' );
	$mailto    = 'mailto:?subject=' . rawurlencode( 'Stránka pro obsluhu – permanentky' ) . '&body=' . rawurlencode( "Uložte si tuto stránku do záložek v mobilu:\n" . $staff_url );
	?>
	<p class="kkp-lead">Vytvořte permanentky pro svou kavárnu. Obsluha je na mobilu vydává zákazníkům a po načtení karty z nich odečítá položky. Zákazníci nemusí stahovat žádnou aplikaci: permanentka se jim uloží do Google Wallet nebo Apple Wallet, které už v telefonu mají.</p>

	<section class="kkp-panel">
		<div class="kkp-panel-main">
			<div class="kkp-label">Odkaz pro obsluhu</div>
			<p class="kkp-hint">Pošlete ho obsluze a ať si ho uloží do mobilu jako záložku. Na této stránce může obsluha vydat zákazníkovi po běžném zaplacení permanentku prostřednictvím QR kódu, nebo ji odeslat na e-mail, aby ji mohl zákazník darovat. Stránka samozřejmě slouží také pro načítání rozdaných karet – jejich načtením se vždy umaže jedna položka z karty.</p>
			<input type="text" readonly class="kkp-url" value="<?php echo esc_url( $staff_url ); ?>" aria-label="Odkaz pro obsluhu" data-kkp-copy-src>
			<div class="kkp-btns">
				<button type="button" class="kkp-btn kkp-btn-primary kkp-btn-small" data-kkp-copy>Kopírovat odkaz</button>
				<a class="kkp-btn kkp-btn-ghost kkp-btn-small" href="<?php echo esc_url( $staff_url ); ?>" target="_blank" rel="noopener">Otevřít</a>
				<a class="kkp-btn kkp-btn-ghost kkp-btn-small" href="<?php echo esc_attr( $mailto ); ?>">Poslat e-mailem</a>
			</div>
		</div>
		<div class="kkp-panel-qr">
			<img src="<?php echo esc_attr( $qr ); ?>" width="132" height="132" alt="QR kód odkazu pro obsluhu">
			<div>
				<div class="kkp-label">Nebo QR kód</div>
				<p class="kkp-hint">Obsluha ho naskenuje telefonem a stránka se jí otevře.</p>
				<a href="<?php echo esc_attr( $qr ); ?>" download="odkaz-pro-obsluhu.png">Stáhnout PNG</a>
			</div>
		</div>
		<div class="kkp-panel-foot">
			<?php echo kkp_form_open( 'save_cafe' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<label class="kkp-inline"><span>Název kavárny na kartách</span>
					<input type="text" name="kkp_cafe" maxlength="80" value="<?php echo esc_attr( kkp_cafe_name( $user_id ) ); ?>">
					<button type="submit" class="kkp-btn kkp-btn-ghost kkp-btn-small">Uložit</button>
				</label>
			</form>
			<?php echo kkp_form_open( 'regen_staff' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<button type="submit" class="kkp-link-danger" data-kkp-confirm="Starý odkaz přestane fungovat a obsluze budete muset poslat nový. Pokračovat?">Vytvořit nový odkaz (starý přestane platit)</button>
			</form>
		</div>
	</section>

	<div class="kkp-stats">
		<div><strong><?php echo (int) count( $passes ); ?></strong><span>druhy permanentek</span></div>
		<div><strong><?php echo (int) $stats['active']; ?></strong><span>aktivních u zákazníků</span></div>
		<div><strong><?php echo (int) $stats['redeemed']; ?></strong><span>odečtů tento měsíc</span></div>
		<div><strong><?php echo (int) $stats['issued']; ?></strong><span>vydáno tento měsíc</span></div>
	</div>

	<div class="kkp-head-row">
		<div class="kkp-label">Permanentky</div>
		<?php if ( count( $passes ) < KKP_MAX_PASSES ) : ?>
			<a class="kkp-btn kkp-btn-primary" href="<?php echo esc_url( kkp_account_url( array( 'kkp_edit' => 'new' ) ) ); ?>">+ Nová permanentka</a>
		<?php endif; ?>
	</div>
	<?php if ( ! $passes ) : ?>
		<p class="kkp-hint">Zatím nemáte žádnou permanentku. Vytvořte první, například „Kávová 10+1“.</p>
		<?php
		return;
	endif;
	?>
	<table class="kkp-list shop_table shop_table_responsive">
		<thead><tr><th>Permanentka</th><th>Cena</th><th>Aktivní</th><th>Stav</th><th></th></tr></thead>
		<tbody>
		<?php
		foreach ( $passes as $p ) :
			list( $active, $issued ) = kkp_pass_counts( $p['id'] );
			?>
			<tr>
				<td data-title="Permanentka"><strong><?php echo esc_html( $p['name'] ); ?></strong><br><small><?php echo esc_html( kkp_pass_summary( $p ) ); ?></small></td>
				<td data-title="Cena" class="kkp-nowrap"><?php echo esc_html( kkp_price( $p['price'] ) ); ?></td>
				<td data-title="Aktivní"><?php echo (int) $active; ?> <small>z <?php echo (int) $issued; ?></small></td>
				<td data-title="Stav"><span class="kkp-state <?php echo $p['active'] ? 'is-on' : ''; ?>"><?php echo $p['active'] ? 'Vydává se' : 'Pozastaveno'; ?></span></td>
				<td class="kkp-list-actions">
					<a class="kkp-btn kkp-btn-ghost kkp-btn-small" href="<?php echo esc_url( kkp_account_url( array( 'kkp_cards' => $p['id'] ) ) ); ?>">Vydané</a>
					<a class="kkp-btn kkp-btn-ghost kkp-btn-small" href="<?php echo esc_url( kkp_account_url( array( 'kkp_edit' => $p['id'] ) ) ); ?>">Upravit</a>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Úprava / nová permanentka. */
function kkp_render_editor( $id, $user_id ) {
	$p     = $id ? kkp_get_pass( $id ) : kkp_pass_defaults();
	$looks = kkp_looks();
	$look  = kkp_look( $p['look'] );
	$total = kkp_pass_total( $p );
	?>
	<p><a href="<?php echo esc_url( kkp_account_url() ); ?>">← Zpět na seznam permanentek</a></p>
	<h2 class="kkp-title"><?php echo $id ? esc_html( $p['name'] ) : 'Nová permanentka'; ?></h2>
	<div class="kkp-cols">
		<div class="kkp-col-form">
			<?php echo kkp_form_open( 'save_pass' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<input type="hidden" name="kkp_id" value="<?php echo (int) $id; ?>">
			<fieldset class="kkp-box">
				<legend>Základ</legend>
				<label class="kkp-field"><span>Název permanentky</span><input type="text" name="kkp[name]" maxlength="80" required value="<?php echo esc_attr( $p['name'] ); ?>" placeholder="např. Kávová 10+1" data-kkp-bind="name"></label>
				<label class="kkp-field"><span>Popis pro zákazníka</span><input type="text" name="kkp[description]" maxlength="200" value="<?php echo esc_attr( $p['description'] ); ?>" placeholder="např. Desátá káva od nás, jedenáctá na nás."></label>
			</fieldset>

			<fieldset class="kkp-box">
				<legend>Co se odečítá</legend>
				<div class="kkp-chips" data-kkp-chips>
					<?php foreach ( $p['items'] as $it ) : ?>
						<span class="kkp-chip"><?php echo esc_html( $it ); ?><button type="button" aria-label="Odebrat položku" data-kkp-chip-del>×</button></span>
					<?php endforeach; ?>
				</div>
				<textarea name="kkp[items]" class="kkp-items-raw" rows="3" data-kkp-items placeholder="Jedna položka na řádek"><?php echo esc_textarea( implode( "\n", $p['items'] ) ); ?></textarea>
				<div class="kkp-add-row" data-kkp-add-row hidden>
					<input type="text" maxlength="60" placeholder="Přidat položku, např. Latte" aria-label="Nová položka" data-kkp-new-item>
					<button type="button" class="kkp-btn kkp-btn-ghost" data-kkp-add-item>Přidat</button>
				</div>
				<div class="kkp-row3">
					<label class="kkp-field"><span>Počet položek</span><input type="number" min="1" max="500" name="kkp[count]" value="<?php echo (int) $p['count']; ?>" data-kkp-bind="count"></label>
					<label class="kkp-field"><span>Navíc zdarma</span><input type="number" min="0" max="100" name="kkp[bonus]" value="<?php echo (int) $p['bonus']; ?>" data-kkp-bind="bonus"></label>
					<label class="kkp-field"><span>Cena (Kč)</span><input type="text" inputmode="decimal" name="kkp[price]" value="<?php echo esc_attr( (string) ( 0 + $p['price'] ) ); ?>"></label>
				</div>
				<p class="kkp-hint">Zákazník dostane celkem <strong data-kkp-total><?php echo (int) $total; ?></strong> položek. Obsluha při odečtu vybere, kterou z nich si dal. Když nevyplníte žádnou položku, odečítá se prostě „1 položka“.</p>
			</fieldset>

			<fieldset class="kkp-box">
				<legend>Platnost</legend>
				<div class="kkp-seg">
					<label><input type="radio" name="kkp[validity]" value="days" <?php checked( 'days', $p['validity'] ); ?> data-kkp-validity><span>Omezená počtem dní</span></label>
					<label><input type="radio" name="kkp[validity]" value="none" <?php checked( 'none', $p['validity'] ); ?> data-kkp-validity><span>Bez omezení</span></label>
				</div>
				<label class="kkp-field kkp-days" data-kkp-days><span>Platnost ve dnech od prvního použití</span>
					<span class="kkp-days-row"><input type="number" min="1" max="3650" name="kkp[days]" value="<?php echo (int) $p['days']; ?>" data-kkp-bind="days"> dní</span>
					<small>Odpočet začne, až obsluha poprvé odečte položku. Do té doby karta neprošlá.</small>
				</label>
				<label class="kkp-check"><input type="checkbox" name="kkp[one_per_day]" value="1" <?php checked( $p['one_per_day'] ); ?>> Nejvýš jeden odečet za den</label>
			</fieldset>

			<fieldset class="kkp-box">
				<legend>Vzhled karty</legend>
				<div class="kkp-looks">
					<?php foreach ( $looks as $key => $l ) : ?>
						<label class="kkp-look">
							<input type="radio" name="kkp[look]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $key, $p['look'] ); ?> data-kkp-look data-bg="<?php echo esc_attr( $l['bg'] ); ?>" data-ink="<?php echo esc_attr( $l['ink'] ); ?>">
							<span class="kkp-look-swatch" style="background:<?php echo esc_attr( $l['bg'] ); ?>"></span>
							<span class="kkp-look-name"><?php echo esc_html( $l['label'] ); ?></span>
						</label>
					<?php endforeach; ?>
				</div>
				<label class="kkp-check"><input type="checkbox" name="kkp[active]" value="1" <?php checked( $p['active'] ); ?>> Permanentku vydávat (obsluha ji uvidí v nabídce)</label>
			</fieldset>

			<div class="kkp-btns kkp-actions">
				<button type="submit" class="kkp-btn kkp-btn-primary">Uložit permanentku</button>
				<a class="kkp-btn kkp-btn-ghost" href="<?php echo esc_url( kkp_account_url() ); ?>">Zrušit</a>
			</div>
			</form>
			<?php if ( $id ) : ?>
				<?php echo kkp_form_open( 'delete_pass' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="kkp_id" value="<?php echo (int) $id; ?>">
					<button type="submit" class="kkp-link-danger" data-kkp-confirm="Opravdu smazat tuto permanentku?">Smazat permanentku</button>
				</form>
			<?php endif; ?>
		</div>

		<div class="kkp-col-preview">
			<div class="kkp-label">Náhled karty <span>jak ji uvidí zákazník</span></div>
			<div class="kkp-card" data-kkp-card style="background:<?php echo esc_attr( $look['bg'] ); ?>;color:<?php echo esc_attr( $look['ink'] ); ?>">
				<div class="kkp-card-top">
					<div><div class="kkp-card-cafe"><?php echo esc_html( kkp_cafe_name( $user_id ) ); ?></div><div class="kkp-card-name" data-kkp-out="name"><?php echo esc_html( $p['name'] ? $p['name'] : 'Název permanentky' ); ?></div></div>
					<img class="kkp-card-qr" src="<?php echo esc_attr( kkp_qr( 'KK-7F3Q-92', 'png-datauri' ) ); ?>" width="64" height="64" alt="">
				</div>
				<div class="kkp-dots" data-kkp-dots data-used="3"></div>
				<div class="kkp-card-bottom">
					<div><div class="kkp-card-small">Kód</div><div class="kkp-card-code">KK-7F3Q-92</div></div>
					<div class="kkp-right"><div class="kkp-card-small">Zbývá</div><div class="kkp-card-code"><span data-kkp-left></span> z <span data-kkp-total><?php echo (int) $total; ?></span></div></div>
				</div>
			</div>
			<p class="kkp-hint">Zákazník dostane kód a odkaz na svou kartu, kterou si uloží do Google Wallet nebo Apple Wallet. Obsluha kartu načte z QR kódu nebo zadá kód ručně. <span data-kkp-validity-text></span></p>
		</div>
	</div>
	<?php
}

/** Vydané karty jednoho druhu + detail vybrané karty. */
function kkp_render_cards( $pass_id, $user_id ) {
	// phpcs:disable WordPress.Security.NonceVerification
	$pass   = kkp_get_pass( $pass_id );
	$filter = isset( $_GET['kkp_f'] ) ? sanitize_key( $_GET['kkp_f'] ) : 'active';
	$search = isset( $_GET['kkp_q'] ) ? sanitize_text_field( wp_unslash( $_GET['kkp_q'] ) ) : '';
	$cards  = kkp_list_cards( $pass_id, $user_id, $filter, $search );
	$sel    = isset( $_GET['kkp_card'] ) ? kkp_get_card( absint( $_GET['kkp_card'] ) ) : null;
	// phpcs:enable
	if ( $sel && ( (int) $sel['owner_id'] !== $user_id || (int) $sel['pass_id'] !== $pass_id ) ) {
		$sel = null;
	}
	if ( ! $sel && $cards ) {
		$sel = $cards[0];
	}
	list( $active, $issued ) = kkp_pass_counts( $pass_id );
	$tabs = array(
		'active'  => 'Aktivní',
		'used'    => 'Vyčerpané',
		'expired' => 'Prošlé',
		'void'    => 'Zneplatněné',
		'all'     => 'Všechny',
	);
	$base = array( 'kkp_cards' => $pass_id );
	?>
	<p><a href="<?php echo esc_url( kkp_account_url() ); ?>">← Zpět na seznam permanentek</a></p>
	<h2 class="kkp-title"><?php echo esc_html( $pass['name'] ); ?>: vydané</h2>
	<p class="kkp-lead"><?php echo (int) $active; ?> aktivních z <?php echo (int) $issued; ?> vydaných. Kliknutím na kód uvidíte jeho historii.</p>

	<form method="get" action="<?php echo esc_url( kkp_account_url() ); ?>" class="kkp-filter">
		<input type="hidden" name="kkp_cards" value="<?php echo (int) $pass_id; ?>">
		<input type="hidden" name="kkp_f" value="<?php echo esc_attr( $filter ); ?>">
		<input type="search" name="kkp_q" value="<?php echo esc_attr( $search ); ?>" placeholder="Hledat kód, jméno nebo e-mail" aria-label="Hledat">
		<?php foreach ( $tabs as $k => $label ) : ?>
			<a class="kkp-tab <?php echo $k === $filter ? 'is-on' : ''; ?>" href="<?php echo esc_url( kkp_account_url( array_merge( $base, array( 'kkp_f' => $k, 'kkp_q' => $search ) ) ) ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</form>

	<div class="kkp-cards-layout">
		<div class="kkp-cards-table">
			<?php if ( ! $cards ) : ?>
				<p class="kkp-hint">Žádné karty.</p>
			<?php else : ?>
			<table class="kkp-list shop_table shop_table_responsive">
				<thead><tr><th>Kód</th><th>Zákazník</th><th>Zbývá</th><th>Naposledy</th></tr></thead>
				<tbody>
				<?php
				foreach ( $cards as $c ) :
					$pct = $c['total'] ? round( $c['remaining'] / $c['total'] * 100 ) : 0;
					$who = $c['customer_name'] ? $c['customer_name'] : ( $c['email'] ? $c['email'] : 'bez jména' );
					?>
					<tr class="<?php echo $sel && $sel['id'] === $c['id'] ? 'is-sel' : ''; ?>">
						<td data-title="Kód" class="kkp-nowrap"><a class="kkp-code" href="<?php echo esc_url( kkp_account_url( array_merge( $base, array( 'kkp_f' => $filter, 'kkp_q' => $search, 'kkp_card' => $c['id'] ) ) ) ); ?>"><?php echo esc_html( $c['code'] ); ?></a></td>
						<td data-title="Zákazník"><?php echo esc_html( $who ); ?><?php echo $c['gift'] ? ' <small>(dárek)</small>' : ''; ?></td>
						<td data-title="Zbývá" class="kkp-nowrap"><span class="kkp-bar"><i style="width:<?php echo (int) $pct; ?>%"></i></span> <?php echo (int) $c['remaining']; ?> z <?php echo (int) $c['total']; ?></td>
						<td data-title="Naposledy"><small><?php echo esc_html( kkp_when( $c['last_used_at'] ) ); ?></small></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>

		<?php if ( $sel ) : ?>
		<aside class="kkp-detail">
			<?php
			$state = kkp_card_state( $sel );
			$who   = $sel['customer_name'] ? $sel['customer_name'] : ( $sel['email'] ? $sel['email'] : 'bez jména' );
			?>
			<div class="kkp-label">Karta <?php echo esc_html( $sel['code'] ); ?></div>
			<p class="kkp-hint"><?php echo esc_html( $who ); ?> · vydáno <?php echo esc_html( kkp_date( $sel['created_at'] ) ); ?> · <?php echo esc_html( kkp_card_validity_text( $sel ) ); ?> · <?php echo esc_html( kkp_state_label( $state ) ); ?></p>
			<?php if ( $sel['gift'] ) : ?>
				<p class="kkp-hint">Dárek<?php echo $sel['gift_from'] ? ' · od: ' . esc_html( $sel['gift_from'] ) : ''; ?><?php echo $sel['gift_message'] ? ': „' . esc_html( $sel['gift_message'] ) . '“' : ''; ?></p>
			<?php endif; ?>
			<div class="kkp-big"><?php echo (int) $sel['remaining']; ?> <span>z <?php echo (int) $sel['total']; ?> zbývá</span></div>

			<div class="kkp-label">Historie</div>
			<ul class="kkp-log">
				<?php foreach ( kkp_card_log( $sel['id'] ) as $e ) : ?>
					<li><div><?php echo esc_html( kkp_log_text( $e ) ); ?><small><?php echo esc_html( kkp_actor_label( $e['actor'] ) ); ?></small></div><time><?php echo esc_html( kkp_when( $e['created_at'] ) ); ?></time></li>
				<?php endforeach; ?>
			</ul>

			<?php if ( 'void' !== $state ) : ?>
			<details class="kkp-more">
				<summary>Upravit zůstatek</summary>
				<?php echo kkp_form_open( 'card_adjust' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="kkp_card" value="<?php echo (int) $sel['id']; ?>">
					<label class="kkp-field"><span>Nový zůstatek</span><input type="number" min="0" max="1000" name="kkp_remaining" value="<?php echo (int) $sel['remaining']; ?>"></label>
					<label class="kkp-field"><span>Důvod (nepovinné)</span><input type="text" name="kkp_note" maxlength="120" placeholder="např. reklamace"></label>
					<button type="submit" class="kkp-btn kkp-btn-ghost kkp-btn-small">Uložit zůstatek</button>
				</form>
			</details>
			<details class="kkp-more">
				<summary>Poslat odkaz na permanentku e-mailem</summary>
				<?php echo kkp_form_open( 'card_resend' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<input type="hidden" name="kkp_card" value="<?php echo (int) $sel['id']; ?>">
					<label class="kkp-field"><span>E-mail</span><input type="email" name="kkp_email" value="<?php echo esc_attr( $sel['email'] ); ?>" required></label>
					<button type="submit" class="kkp-btn kkp-btn-ghost kkp-btn-small">Odeslat</button>
				</form>
			</details>
			<p class="kkp-hint"><a href="<?php echo esc_url( kkp_card_url( $sel ) ); ?>" target="_blank" rel="noopener">Otevřít stránku permanentky</a></p>
			<?php echo kkp_form_open( 'card_void' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<input type="hidden" name="kkp_card" value="<?php echo (int) $sel['id']; ?>">
				<button type="submit" class="kkp-link-danger" data-kkp-confirm="Kartu už nepůjde použít. Pokračovat?">Zneplatnit kartu</button>
			</form>
			<?php endif; ?>
		</aside>
		<?php endif; ?>
	</div>
	<?php
}
