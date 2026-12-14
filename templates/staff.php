<?php
/**
 * Stránka pro obsluhu (mobil). Proměnné: $owner, $token.
 *
 * @var int    $owner
 * @var string $token
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kkp_passes = array();
foreach ( kkp_user_passes( $owner, true ) as $p ) {
	$kkp_passes[] = array(
		'id'       => $p['id'],
		'name'     => $p['name'],
		'summary'  => kkp_pass_summary( $p ),
		'price'    => kkp_price( $p['price'] ),
		'validity' => kkp_pass_validity_text( $p ),
	);
}
$kkp_config = array(
	'api'    => esc_url_raw( rest_url( 'kkp/v1/staff/' . $token ) ),
	'passes' => $kkp_passes,
);
$kkp_cafe = kkp_cafe_name( $owner );
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0b0b0b">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<title>Obsluha – <?php echo esc_html( $kkp_cafe ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( KKP_URL . 'assets/staff.css?ver=' . KKP_VERSION ); ?>">
</head>
<body>
<div class="app">
	<header class="top">
		<div class="brand"><?php echo esc_html( $kkp_cafe ); ?></div>
		<div class="role">Obsluha</div>
	</header>
	<nav class="tabs" role="tablist">
		<button type="button" role="tab" class="tab is-on" data-tab="scan" aria-selected="true">Načíst kartu</button>
		<button type="button" role="tab" class="tab" data-tab="issue" aria-selected="false">Vydat</button>
	</nav>

	<main class="body">
		<!-- Načíst kartu -->
		<section data-view="scan">
			<div class="camera" data-camera>
				<video playsinline muted data-video></video>
				<canvas hidden data-canvas></canvas>
				<div class="camera-frame" aria-hidden="true"></div>
				<button type="button" class="camera-start" data-camera-start>Zapnout fotoaparát a načíst QR kód</button>
				<p class="camera-msg" data-camera-msg></p>
			</div>
			<form class="manual" data-manual>
				<label for="kkp-code">Nebo zadejte kód ručně</label>
				<div class="row">
					<input id="kkp-code" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="KK-XXXX-00" data-code>
					<button type="submit" class="btn btn-ghost">Najít</button>
				</div>
			</form>
		</section>

		<section data-view="card" hidden>
			<div class="card-head">
				<div class="card-name" data-c-name></div>
				<div class="muted" data-c-meta></div>
			</div>
			<div class="big"><span data-c-remaining></span> <small>z <span data-c-total></span> zbývá</small></div>
			<div class="state" data-c-state></div>
			<div data-c-items-wrap>
				<div class="label">Co si zákazník dal?</div>
				<div class="items" data-c-items></div>
			</div>
			<button type="button" class="btn btn-primary btn-big" data-redeem>Odečíst 1 položku</button>
			<button type="button" class="btn btn-ghost btn-big" data-next>Načíst další kartu</button>
		</section>

		<section data-view="redeemed" hidden>
			<div class="done">
				<div class="tick" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12l5 5L20 7"/></svg></div>
				<div class="done-title">Odečteno</div>
				<div class="muted" data-r-text></div>
				<div class="big"><span data-r-remaining></span> <small>z <span data-r-total></span> zbývá</small></div>
			</div>
			<button type="button" class="btn btn-primary btn-big" data-next>Načíst další kartu</button>
		</section>

		<!-- Vydat -->
		<section data-view="issue" hidden>
			<div class="label">Kterou permanentku vydáváte?</div>
			<div data-pass-list></div>
			<p class="muted" data-no-passes hidden>Majitel zatím nemá žádnou permanentku, kterou by šlo vydat.</p>
		</section>

		<section data-view="issue-form" hidden>
			<button type="button" class="back" data-back>← Jiná permanentka</button>
			<div class="card-name" data-i-name></div>
			<div class="muted" data-i-meta></div>
			<form data-issue-form>
				<div class="label">Jak ji předat?</div>
				<div class="modes">
					<label><input type="radio" name="mode" value="qr" checked><span>Ukázat QR kód</span></label>
					<label><input type="radio" name="mode" value="email"><span>Poslat e-mailem (i jako dárek)</span></label>
				</div>
				<div class="mail-fields">
					<label class="field"><span>E-mail příjemce</span><input type="email" name="email" autocomplete="off" inputmode="email"></label>
					<label class="check"><input type="checkbox" name="gift" value="1"> Je to dárek</label>
					<div class="gift-fields">
						<label class="field"><span>Od koho (nepovinné)</span><input type="text" name="from" maxlength="120"></label>
						<label class="field"><span>Vzkaz (nepovinné)</span><textarea name="message" rows="2" maxlength="500"></textarea></label>
					</div>
					<p class="muted small">Příjemce dostane e-mail s odkazem. Jedním klepnutím si permanentku uloží do Google Wallet nebo Apple Wallet.</p>
				</div>
				<label class="check"><input type="checkbox" name="paid" value="1" checked> <span>Zaplaceno <span data-i-price></span></span></label>
				<p class="error" data-i-error hidden></p>
				<button type="submit" class="btn btn-primary btn-big" data-issue-submit>Vydat permanentku</button>
			</form>
		</section>

		<section data-view="issued" hidden>
			<div class="done">
				<div class="tick" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 12l5 5L20 7"/></svg></div>
				<div class="done-title">Permanentka vydána</div>
				<div class="muted">Kód <strong class="code" data-d-code></strong></div>
				<div class="qr-box" data-d-qr-box hidden>
					<img alt="QR kód permanentky" width="220" height="220" data-d-qr>
					<p class="muted small">Ať zákazník naskenuje QR kód fotoaparátem a uloží si permanentku do Google Wallet nebo Apple Wallet.</p>
				</div>
				<p class="muted" data-d-text></p>
			</div>
			<button type="button" class="btn btn-primary btn-big" data-again>Vydat další</button>
		</section>

		<p class="error" data-error hidden></p>
	</main>
</div>
<script>window.KKP_STAFF = <?php echo wp_json_encode( $kkp_config ); ?>;</script>
<script src="<?php echo esc_url( KKP_URL . 'assets/vendor/jsQR.js?ver=1.4.0' ); ?>"></script>
<script src="<?php echo esc_url( KKP_URL . 'assets/staff.js?ver=' . KKP_VERSION ); ?>"></script>
</body>
</html>
