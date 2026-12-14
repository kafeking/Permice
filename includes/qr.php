<?php
/**
 * QR kódy (chillerlan/php-qrcode).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\Common\EccLevel;

/**
 * @param string $data   Obsah QR kódu.
 * @param string $format 'png' | 'svg' | 'png-datauri' | 'svg-inline'
 */
function kkp_qr( $data, $format = 'png' ) {
	$svg  = in_array( $format, array( 'svg', 'svg-inline' ), true );
	$opts = new QROptions(
		array(
			'outputType'      => $svg ? QROutputInterface::MARKUP_SVG : QROutputInterface::GDIMAGE_PNG,
			'outputBase64'    => 'png-datauri' === $format,
			'eccLevel'        => EccLevel::M,
			'scale'           => 'png' === $format ? 20 : 10,
			'quietzoneSize'   => 2,
			'svgAddXmlHeader' => 'svg' === $format,
		)
	);
	return ( new QRCode( $opts ) )->render( $data );
}
