<?php
/**
 * Stránka permanentky pro zákazníka.
 *
 * @var array $card
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$kkp_pass   = kkp_card_pass( $card );
$kkp_look   = kkp_look( $kkp_pass['look'] );
$kkp_state  = kkp_card_state( $card );
$kkp_cafe   = kkp_cafe_name( $card['owner_id'] );
$kkp_used   = $card['total'] - $card['remaining'];
$kkp_ok     = in_array( $kkp_state, array( 'active', 'unused' ), true );
$kkp_google = $kkp_ok && kkp_google_wallet_ready();
$kkp_apple  = $kkp_ok && kkp_apple_wallet_ready();
$kkp_ua     = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
$kkp_ios    = (bool) preg_match( '/iPhone|iPad|iPod|Macintosh/', $kkp_ua );
$kkp_log    = array_filter(
	kkp_card_log( $card['id'], 30 ),
	function ( $e ) {
		return in_array( $e['type'], array( 'issue', 'redeem', 'adjust', 'void' ), true );
	}
);
?>
<!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#0b0b0b">
<title><?php echo esc_html( $kkp_pass['name'] . ' – ' . $kkp_cafe ); ?></title>
<style>
*{box-sizing:border-box}
html,body{margin:0;background:#0b0b0b;color:#fff}
body{font:16px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;-webkit-text-size-adjust:100%}
.page{max-width:480px;margin:0 auto;padding:max(24px,env(safe-area-inset-top)) 20px max(32px,env(safe-area-inset-bottom))}
.gift{border:1px solid rgba(201,162,126,.5);background:rgba(201,162,126,.12);padding:16px 18px;margin:0 0 20px}
.gift b{display:block;font-weight:600;margin:0 0 4px}
.gift p{margin:0;color:#e9dccd}
.card{border-radius:16px;padding:22px;box-shadow:0 20px 50px rgba(0,0,0,.6);margin:0 0 24px}
.top{display:flex;justify-content:space-between;gap:12px}
.cafe{font-size:12px;letter-spacing:.3em;font-weight:600;text-transform:uppercase}
.name{font-size:26px;line-height:1.1;margin-top:6px}
.qr{background:#fff;border-radius:10px;padding:10px;width:220px;max-width:70%;margin:22px auto 10px}
.qr svg{display:block;width:100%;height:auto}
.code{text-align:center;letter-spacing:.18em;font-weight:600;font-size:18px}
.dots{display:flex;flex-wrap:wrap;gap:6px;margin:18px 0 0;justify-content:center}
.dots i{width:18px;height:18px;border-radius:50%;border:1.5px solid currentColor}
.dots i.u{background:currentColor;opacity:.35}
.left{text-align:center;margin-top:14px;font-size:15px}
.left strong{font-size:30px;font-weight:500;display:block;line-height:1.1}
.muted{color:#a29d96}
.state{text-align:center;margin:0 0 20px}
.state.bad{color:#e08a7e}
.btn{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;min-height:54px;margin:0 0 12px;padding:0 18px;border-radius:12px;background:#000;border:1px solid rgba(255,255,255,.4);color:#fff;text-decoration:none;font-weight:600;font-size:16px}
.btn:hover{border-color:#fff}
h2{font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.2em;margin:28px 0 8px}
ul{list-style:none;margin:0;padding:0}
li{display:flex;justify-content:space-between;gap:12px;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.14);font-size:15px}
li time{color:#a29d96;white-space:nowrap;font-size:14px}
p.note{font-size:14px;color:#a29d96;text-align:center;margin:0 0 8px}
</style>
</head>
<body>
<div class="page">
	<?php if ( $card['gift'] ) : ?>
		<div class="gift">
			<b>Dárek pro vás<?php echo $card['gift_from'] ? ' · od: ' . esc_html( $card['gift_from'] ) : ''; ?></b>
			<?php if ( $card['gift_message'] ) : ?>
				<p>„<?php echo esc_html( $card['gift_message'] ); ?>“</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<div class="card" style="background:<?php echo esc_attr( $kkp_look['bg'] ); ?>;color:<?php echo esc_attr( $kkp_look['ink'] ); ?>">
		<div class="top">
			<div>
				<div class="cafe"><?php echo esc_html( $kkp_cafe ); ?></div>
				<div class="name"><?php echo esc_html( $kkp_pass['name'] ); ?></div>
			</div>
		</div>
		<div class="qr"><?php echo kkp_qr( $card['code'], 'svg-inline' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
		<div class="code"><?php echo esc_html( $card['code'] ); ?></div>
		<div class="dots" aria-hidden="true">
			<?php for ( $i = 0; $i < min( $card['total'], 40 ); $i++ ) : ?>
				<i class="<?php echo $i < $kkp_used ? 'u' : ''; ?>"></i>
			<?php endfor; ?>
		</div>
		<div class="left"><strong><?php echo (int) $card['remaining']; ?> z <?php echo (int) $card['total']; ?></strong>zbývá · <?php echo esc_html( kkp_card_validity_text( $card ) ); ?></div>
	</div>

	<?php if ( ! $kkp_ok ) : ?>
		<p class="state bad"><?php echo esc_html( kkp_state_label( $kkp_state ) ); ?></p>
	<?php else : ?>
		<p class="note">Při placení ukažte obsluze QR kód.</p>
	<?php endif; ?>

	<?php
	$kkp_buttons = array();
	if ( $kkp_apple ) {
		$kkp_buttons['apple'] = '<a class="btn" href="' . esc_url( trailingslashit( kkp_card_url( $card ) ) . 'apple/' ) . '">Přidat do Apple Wallet</a>';
	}
	if ( $kkp_google ) {
		$kkp_buttons['google'] = '<a class="btn" href="' . esc_url( trailingslashit( kkp_card_url( $card ) ) . 'google/' ) . '">Uložit do Google Wallet</a>';
	}
	if ( $kkp_ios && isset( $kkp_buttons['apple'] ) ) {
		$kkp_buttons = array_merge( array( 'apple' => $kkp_buttons['apple'] ), $kkp_buttons );
	}
	echo implode( '', $kkp_buttons ); // phpcs:ignore WordPress.Security.EscapeOutput
	?>
	<?php if ( $kkp_buttons ) : ?>
		<p class="note">Žádnou aplikaci stahovat nemusíte. Aktuální zůstatek najdete vždy na této stránce, uložte si ji do záložek.</p>
	<?php else : ?>
		<p class="note">Uložte si tuto stránku do záložek, ať ji máte vždy po ruce.</p>
	<?php endif; ?>

	<?php if ( $kkp_pass['description'] ) : ?>
		<p class="note"><?php echo esc_html( $kkp_pass['description'] ); ?></p>
	<?php endif; ?>

	<?php if ( $kkp_log ) : ?>
		<h2>Historie</h2>
		<ul>
			<?php foreach ( $kkp_log as $e ) : ?>
				<li><span><?php echo esc_html( kkp_log_text( array_merge( $e, array( 'note' => 'issue' === $e['type'] ? '' : $e['note'] ) ) ) ); ?></span><time><?php echo esc_html( kkp_when( $e['created_at'] ) ); ?></time></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
</body>
</html>
