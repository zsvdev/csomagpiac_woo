<?php
/**
 * Több címke PDF egyesítése: A4 lapra 4 db A6 címke, vagy címkénként külön oldal.
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Labels;

use setasign\Fpdi\Fpdi;

defined( 'ABSPATH' ) || exit;

final class LabelMerger {

	/**
	 * A6 címkék helye az A4 lapon (x, y mm-ben), 100 mm szélességgel.
	 */
	private const SLOTS = array(
		array( 2, 2 ),
		array( 106, 2 ),
		array( 2, 150 ),
		array( 106, 150 ),
	);

	/**
	 * @param array<int, string> $paths
	 * @param string             $layout 4up (4 címke egy A4 lapon) | single (címkénként egy oldal)
	 */
	public function merge( array $paths, string $layout = '4up' ): string {
		$pdf = new Fpdi( 'P', 'mm', 'A4' );
		$pdf->SetAutoPageBreak( false );
		$pdf->SetMargins( 0, 0 );

		$slot = 0;

		foreach ( $paths as $path ) {
			$pages = $pdf->setSourceFile( $path );

			for ( $page = 1; $page <= $pages; $page++ ) {
				$template = $pdf->importPage( $page );

				$size = $pdf->getTemplateSize( $template );

				// Címkénként külön oldal, illetve az A6-nál nagyobb (pl. A4-es) oldalak változatlanul.
				if ( 'single' === $layout || $size['width'] > 150 ) {
					$pdf->AddPage( $size['orientation'], array( $size['width'], $size['height'] ) );
					$pdf->useTemplate( $template );
					$slot = 0;
					continue;
				}

				if ( 0 === $slot % 4 ) {
					$pdf->AddPage();
				}

				[ $x, $y ] = self::SLOTS[ $slot % 4 ];
				$pdf->useTemplate( $template, $x, $y, 100 );
				++$slot;
			}
		}

		return $pdf->Output( 'S' );
	}
}
