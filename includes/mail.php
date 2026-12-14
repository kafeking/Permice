<?php
/**
 * E-maily: odkaz na permanentku (i jako dárek) a odkaz pro obsluhu.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function kkp_site_name() {
	return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
}

/** Odešle zákazníkovi (nebo obdarovanému) odkaz na jeho permanentku. */
function kkp_send_card_email( array $card, $email = '' ) {
	$email = $email ? $email : $card['email'];
	if ( ! is_email( $email ) ) {
		return false;
	}
	$pass  = kkp_card_pass( $card );
	$cafe  = kkp_cafe_name( $card['owner_id'] );
	$url   = kkp_card_url( $card );

	if ( $card['gift'] ) {
		$subject = sprintf( 'Dárek pro vás: permanentka %s', $pass['name'] ) . ( $card['gift_from'] ? ' (od: ' . $card['gift_from'] . ')' : '' );
	} else {
		$subject = sprintf( 'Vaše permanentka %s', $pass['name'] );
	}

	$body = "Dobrý den,\n\n";
	if ( $card['gift'] ) {
		$body .= ( $card['gift_from'] ? $card['gift_from'] . ' vám daroval(a)' : 'dostáváte darem' ) . ' permanentku „' . $pass['name'] . '“ do ' . $cafe . ".\n\n";
		if ( $card['gift_message'] ) {
			$body .= '„' . $card['gift_message'] . "“\n\n";
		}
	} else {
		$body .= 'posíláme vaši permanentku „' . $pass['name'] . '“ do ' . $cafe . ".\n\n";
	}
	$body .= 'Obsahuje: ' . kkp_pass_summary( array_merge( $pass, array( 'count' => $card['total'], 'bonus' => 0, 'items' => $card['items'] ) ) ) . "\n";
	$body .= 'Platnost: ' . kkp_card_validity_text( $card ) . "\n";
	$body .= 'Kód: ' . $card['code'] . "\n\n";
	$body .= "Permanentku otevřete tady a jedním klepnutím si ji uložte do Google Wallet nebo Apple Wallet:\n" . $url . "\n\n";
	$body .= "Žádnou aplikaci stahovat nemusíte. Při placení ukažte obsluze QR kód z permanentky.\n\n";
	$body .= $cafe . "\n";

	return wp_mail( $email, $subject, $body );
}
