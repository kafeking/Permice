<?php
/**
 * Administrace webu → Nastavení → Permanentky: přístupy ke Google Wallet a Apple Wallet.
 * Vyplňuje správce webu (kafeking.cz), ne majitelé kaváren.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function kkp_wallet_settings() {
	$defaults = array(
		'google_issuer_id'   => '',
		'google_sa_json'     => '',
		'apple_pass_type_id' => '',
		'apple_team_id'      => '',
		'apple_p12_path'     => '',
		'apple_p12_password' => '',
		'apple_wwdr_path'    => '',
	);
	$opt = get_option( 'kkp_wallet', array() );
	return array_merge( $defaults, is_array( $opt ) ? $opt : array() );
}

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Permanentky', 'Permanentky', 'manage_options', 'kkp-settings', 'kkp_settings_page' );
	}
);

add_action( 'admin_post_kkp_save_settings', 'kkp_save_settings' );

function kkp_save_settings() {
	if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'kkp_settings' ) ) {
		wp_die( 'Nemáte oprávnění.' );
	}
	$s = kkp_wallet_settings();
	foreach ( array( 'google_issuer_id', 'apple_pass_type_id', 'apple_team_id', 'apple_p12_path', 'apple_wwdr_path' ) as $k ) {
		$s[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : '';
	}
	// Tajné údaje: prázdné pole = ponechat uložené.
	if ( ! empty( $_POST['google_sa_json'] ) ) {
		$json = trim( wp_unslash( $_POST['google_sa_json'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$data = json_decode( $json, true );
		if ( is_array( $data ) && ! empty( $data['client_email'] ) && ! empty( $data['private_key'] ) ) {
			$s['google_sa_json'] = $json;
		}
	}
	if ( ! empty( $_POST['google_sa_clear'] ) ) {
		$s['google_sa_json'] = '';
	}
	if ( isset( $_POST['apple_p12_password'] ) && '' !== $_POST['apple_p12_password'] ) {
		$s['apple_p12_password'] = wp_unslash( $_POST['apple_p12_password'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}
	update_option( 'kkp_wallet', $s, false );
	wp_safe_redirect( add_query_arg( array( 'page' => 'kkp-settings', 'updated' => 1 ), admin_url( 'options-general.php' ) ) );
	exit;
}

function kkp_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$s        = kkp_wallet_settings();
	$sa       = $s['google_sa_json'] ? json_decode( $s['google_sa_json'], true ) : null;
	$google   = kkp_google_wallet_ready();
	$apple    = kkp_apple_wallet_ready();
	$apple_ok = $apple ? true : kkp_apple_wallet_problem();
	?>
	<div class="wrap">
		<h1>Permanentky</h1>
		<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
			<div class="notice notice-success"><p>Uloženo.</p></div>
		<?php endif; ?>
		<p>Majitelé kaváren spravují permanentky v Můj účet → Moje permanentky. Tady nastavíte, aby si zákazníci mohli permanentku uložit do Google Wallet a Apple Wallet. Bez nastavení permanentky fungují dál, jen bez tlačítek pro Wallet.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="kkp_save_settings">
			<?php wp_nonce_field( 'kkp_settings' ); ?>

			<h2>Google Wallet <?php echo $google ? '<span style="color:#008a20">✓ připraveno</span>' : ''; ?></h2>
			<p>V <a href="https://pay.google.com/business/console" target="_blank" rel="noopener">Google Pay &amp; Wallet Console</a> získejte Issuer ID. V Google Cloud vytvořte servisní účet s povoleným Google Wallet API, stáhněte jeho klíč (JSON) a servisní účet přidejte v konzoli Wallet jako uživatele.</p>
			<table class="form-table">
				<tr><th><label for="kkp-gi">Issuer ID</label></th><td><input id="kkp-gi" class="regular-text" name="google_issuer_id" value="<?php echo esc_attr( $s['google_issuer_id'] ); ?>"></td></tr>
				<tr><th><label for="kkp-gs">Klíč servisního účtu (JSON)</label></th><td>
					<?php if ( $sa ) : ?>
						<p>Uložen klíč pro <code><?php echo esc_html( $sa['client_email'] ); ?></code>. Nový vložte jen pro změnu.</p>
						<label><input type="checkbox" name="google_sa_clear" value="1"> Smazat uložený klíč</label><br>
					<?php endif; ?>
					<textarea id="kkp-gs" name="google_sa_json" rows="5" class="large-text code" autocomplete="off" placeholder='{"type": "service_account", ...}'></textarea>
				</td></tr>
			</table>

			<h2>Apple Wallet <?php echo $apple ? '<span style="color:#008a20">✓ připraveno</span>' : ''; ?></h2>
			<p>Potřebujete účet Apple Developer. Vytvořte Pass Type ID, k němu certifikát, exportujte ho jako .p12 a nahrajte na server mimo veřejnou složku webu. Stáhněte i certifikát Apple WWDR (G4) ve formátu .pem.</p>
			<?php if ( true !== $apple_ok && ( $s['apple_pass_type_id'] || $s['apple_p12_path'] ) ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html( $apple_ok ); ?></p></div>
			<?php endif; ?>
			<table class="form-table">
				<tr><th><label for="kkp-at">Pass Type ID</label></th><td><input id="kkp-at" class="regular-text" name="apple_pass_type_id" value="<?php echo esc_attr( $s['apple_pass_type_id'] ); ?>" placeholder="pass.cz.kafeking.permanentky"></td></tr>
				<tr><th><label for="kkp-tm">Team ID</label></th><td><input id="kkp-tm" class="regular-text" name="apple_team_id" value="<?php echo esc_attr( $s['apple_team_id'] ); ?>"></td></tr>
				<tr><th><label for="kkp-p12">Cesta k certifikátu .p12</label></th><td><input id="kkp-p12" class="large-text" name="apple_p12_path" value="<?php echo esc_attr( $s['apple_p12_path'] ); ?>" placeholder="/home/web/certs/pass.p12"></td></tr>
				<tr><th><label for="kkp-pw">Heslo k .p12</label></th><td><input id="kkp-pw" type="password" class="regular-text" name="apple_p12_password" value="" autocomplete="new-password" placeholder="<?php echo $s['apple_p12_password'] ? 'uloženo, vyplňte jen pro změnu' : ''; ?>"></td></tr>
				<tr><th><label for="kkp-ww">Cesta k certifikátu WWDR (.pem)</label></th><td><input id="kkp-ww" class="large-text" name="apple_wwdr_path" value="<?php echo esc_attr( $s['apple_wwdr_path'] ); ?>" placeholder="/home/web/certs/AppleWWDRCAG4.pem"></td></tr>
			</table>
			<?php submit_button( 'Uložit' ); ?>
		</form>
	</div>
	<?php
}
