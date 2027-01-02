<?php

/**
 * Burns decided regions into one PDF image XObject and builds its replacement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use ddn\sapp\PDFObject;
use GdImage;

/**
 * Decodes an image XObject, burns the regions into its raster and answers the
 * replacement object: 8-bit Flate samples in the image's own colour space,
 * under the same object id, keeping its decode, mask and rendering keys.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
class PdfImageReplacement {

	/**
	 * Constructor.
	 *
	 * @param ImageBurner $burner The burner of one raster.
	 */
	public function __construct(
		private readonly ImageBurner $burner,
	) {
	}//end __construct()

	/**
	 * Burn the regions into an image XObject and answer its replacement.
	 *
	 * @param PdfImageDecoder   $pdf     The PDF.
	 * @param PDFObject         $image   The image XObject.
	 * @param list<ImageRegion> $regions The regions, relative to the image.
	 *
	 * @throws ImageRegionNotBurnableException When the image's encoding or colour space cannot be burned.
	 *
	 * @return PDFObject The replacement under the same object id.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function burnedImage(PdfImageDecoder $pdf, PDFObject $image, array $regions): PDFObject {
		[$raster, $components] = $pdf->forRegion(region: $regions[0], read: static fn (PdfImageDecoder $pdf): array => $pdf->raster(image: $image));

		$burned = $this->burnRaster(pdf: $pdf, raster: $raster, regions: $regions);
		$fields = $this->replacementFields(image: $image);
		$stream = (string)gzcompress($this->samples(image: $burned, components: $components));
		$fields['Length'] = strlen($stream);
		$replacement = new PDFObject($image->get_oid(), $fields);
		$replacement->set_stream($stream, true);

		return $replacement;
	}//end burnedImage()

	/**
	 * Burn the regions into a decoded raster and read the result back as an image.
	 *
	 * @param PdfImageDecoder $pdf     The document, for its file name.
	 * @param GdImage         $raster  The decoded raster.
	 * @param array           $regions The regions to burn.
	 *
	 * @return GdImage The burned raster.
	 *
	 * @throws ImageRegionNotBurnableException When the burned image cannot be read back.
	 *
	 * @spec exclude Private step of burnedImage(); the burn and the read-back.
	 */
	private function burnRaster(PdfImageDecoder $pdf, GdImage $raster, array $regions): GdImage {
		$burned = imagecreatefromstring(
			$this->burner->burn(
				image: new TypedImage(bytes: $this->png(image: $raster), mimeType: 'image/png'),
				regions: new FileRegions(regions: $regions, fileName: $pdf->fileName)
			)
		);
		if (($burned instanceof GdImage) === false) {
			throw new ImageRegionNotBurnableException(fileName: $pdf->fileName, reason: 'the burned image could not be read back.', region: $regions[0]);
		}

		return $burned;
	}//end burnRaster()

	/**
	 * The dictionary of a burned image's replacement: 8-bit Flate samples in the
	 * original colour space, keeping the original's decode, mask and rendering keys.
	 *
	 * @param PDFObject $image The original image XObject.
	 *
	 * @return array<string, mixed> The fields, without the stream length.
	 */
	private function replacementFields(PDFObject $image): array {
		$fields = [
			'Type' => '/XObject',
			'Subtype' => '/Image',
			'Width' => (int)(string)$image['Width'],
			'Height' => (int)(string)$image['Height'],
			'ColorSpace' => $image['ColorSpace'],
			'BitsPerComponent' => 8,
			'Filter' => '/FlateDecode',
		];

		return array_merge($fields, self::keptFields(image: $image));
	}//end replacementFields()

	/**
	 * The original's decode, mask and rendering keys that a replacement keeps, where present.
	 *
	 * @param PDFObject $image The original image XObject.
	 *
	 * @return array<string, mixed> The kept fields.
	 */
	private static function keptFields(PDFObject $image): array {
		$kept = [];
		foreach (['Decode', 'SMask', 'Interpolate', 'Intent'] as $key) {
			if (isset($image[$key]) === true) {
				$kept[$key] = $image[$key];
			}
		}

		return $kept;
	}//end keptFields()

	/**
	 * The samples of a raster, row by row, in the image's own component count.
	 *
	 * @param GdImage $image      The raster.
	 * @param int     $components 1 or 3.
	 *
	 * @return string The samples.
	 */
	private function samples(GdImage $image, int $components): string {
		$samples = '';
		$width = imagesx($image);
		$height = imagesy($image);
		for ($y = 0; $y < $height; $y++) {
			for ($x = 0; $x < $width; $x++) {
				$samples .= self::sample(colour: (int)imagecolorat($image, $x, $y), components: $components);
			}
		}

		return $samples;
	}//end samples()

	/**
	 * One pixel's sample: its red channel for grey, else red, green and blue.
	 *
	 * @param int $colour     The truecolour pixel.
	 * @param int $components 1 or 3.
	 *
	 * @return string The sample bytes.
	 */
	private static function sample(int $colour, int $components): string {
		$red = chr((($colour >> 16) & 0xFF));
		if ($components === 1) {
			return $red;
		}

		return $red . chr((($colour >> 8) & 0xFF)) . chr(($colour & 0xFF));
	}//end sample()

	/**
	 * Encode a raster as PNG.
	 *
	 * @param GdImage $image The raster.
	 *
	 * @return string The PNG bytes.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function png(GdImage $image): string {
		ob_start();
		imagepng($image);

		return (string)ob_get_clean();
	}//end png()
}//end class
