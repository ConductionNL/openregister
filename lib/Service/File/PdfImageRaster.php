<?php

/**
 * Decodes one PDF image XObject into a GD raster for the PDF image burner.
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
use RuntimeException;

/**
 * Decodes an image XObject's stream (JPEG, ASCII85-wrapped JPEG, or raw / Flate
 * samples) into a true-colour GD raster. Holds no state; split from
 * PdfImageDecoder, which builds it. Refusals and their reasons are unchanged.
 */
final class PdfImageRaster {

	/**
	 * Decode the image's stream into a true-colour raster.
	 *
	 * @param PDFObject                        $image The image XObject.
	 * @param array{0: int, 1: int, 2: int}    $size  Width, height and colour components.
	 *
	 * @return GdImage The raster.
	 *
	 * @throws PdfImageUnreadableException When the encoding cannot be burned.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function decode(PDFObject $image, array $size): GdImage {
		$jpeg = $this->jpegBytes(image: $image);
		if ($jpeg !== null) {
			return $this->jpegRaster(bytes: $jpeg, size: $size);
		}

		return $this->pixelRaster(samples: $this->rawSamples(image: $image, size: $size), size: $size);
	}//end decode()

	/**
	 * The raw samples of an unfiltered or Flate-encoded image, one byte per component.
	 *
	 * @param PDFObject                     $image The image XObject.
	 * @param array{0: int, 1: int, 2: int} $size  Width, height and colour components.
	 *
	 * @return string The samples.
	 *
	 * @throws PdfImageUnreadableException When the encoding is another one or the samples do not fit the size.
	 */
	private function rawSamples(PDFObject $image, array $size): string {
		$filters = $this->filters(image: $image);
		$samples = false;
		if (in_array($filters, [[], ['FlateDecode']], true) === true) {
			$samples = $image->get_stream(false);
		}

		if ($this->fits(samples: $samples, size: $size) === false) {
			$encoding = implode(', ', $filters);
			if ($encoding === '') {
				$encoding = 'none';
			}

			throw new PdfImageUnreadableException(reason: sprintf('the image\'s encoding %s cannot be burned.', $encoding));
		}

		return $samples;
	}//end rawSamples()

	/**
	 * Whether the samples are a string of exactly width x height x components bytes, for a non-empty image.
	 *
	 * @param mixed                         $samples The decoded stream, false when it did not decode.
	 * @param array{0: int, 1: int, 2: int} $size    Width, height and colour components.
	 *
	 * @return bool True when the samples fit.
	 *
	 * @psalm-assert-if-true string $samples
	 */
	private function fits(mixed $samples, array $size): bool {
		[$width, $height, $components] = $size;

		return is_string($samples) === true && strlen($samples) === ($width * $height * $components) && $width >= 1 && $height >= 1;
	}//end fits()

	/**
	 * The JPEG bytes of a DCT-encoded image, unwrapping an ASCII85 text encoding; null for any other encoding.
	 *
	 * @param PDFObject $image The image XObject.
	 *
	 * @return string|null The JPEG bytes.
	 *
	 * @throws PdfImageUnreadableException When the ASCII85 encoding does not decode.
	 */
	private function jpegBytes(PDFObject $image): ?string {
		$filters = $this->filters(image: $image);
		if ($filters === ['DCTDecode']) {
			return (string)$image->get_stream(true);
		}

		if (in_array($filters, [['ASCII85Decode', 'DCTDecode'], ['A85', 'DCT']], true) === false) {
			return null;
		}

		// Undo the text encoding, then read the JPEG.
		return ((new Ascii85Decoder())->decode(data: (string)$image->get_stream(true))
			?? throw new PdfImageUnreadableException(reason: 'the image\'s ASCII85 encoding does not decode.'));
	}//end jpegBytes()

	/**
	 * A JPEG as a true-colour raster of the declared size.
	 *
	 * @param string                        $bytes The JPEG bytes.
	 * @param array{0: int, 1: int, 2: int} $size  Width, height and colour components.
	 *
	 * @return GdImage The raster.
	 *
	 * @throws PdfImageUnreadableException When it does not decode to the declared size.
	 *
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private function jpegRaster(string $bytes, array $size): GdImage {
		$raster = @imagecreatefromstring($bytes);
		if (($raster instanceof GdImage) === false || imagesx($raster) !== $size[0] || imagesy($raster) !== $size[1]) {
			throw new PdfImageUnreadableException(reason: 'the JPEG image of the page does not decode.');
		}

		imagepalettetotruecolor($raster);
		return $raster;
	}//end jpegRaster()

	/**
	 * Raw gray or RGB samples as a true-colour raster.
	 *
	 * @param string                        $samples The samples, one byte per component.
	 * @param array{0: int, 1: int, 2: int} $size    Width, height and colour components.
	 *
	 * @return GdImage The raster.
	 */
	private function pixelRaster(string $samples, array $size): GdImage {
		[$width, $height, $components] = $size;
		$raster = imagecreatetruecolor($width, $height);
		if ($raster === false) {
			throw new RuntimeException('Could not allocate the raster.');
		}

		$offset = 0;
		for ($y = 0; $y < $height; $y++) {
			for ($x = 0; $x < $width; $x++) {
				imagesetpixel($raster, $x, $y, $this->colourOf(pixel: substr($samples, $offset, $components)));
				$offset += $components;
			}
		}

		return $raster;
	}//end pixelRaster()

	/**
	 * The GD colour of one pixel's samples: one gray byte, or red, green and blue.
	 *
	 * @param string $pixel The pixel's samples.
	 *
	 * @return int The colour.
	 */
	private function colourOf(string $pixel): int {
		$red   = ord($pixel[0]);
		$green = $red;
		$blue  = $red;
		if (strlen($pixel) === 3) {
			$green = ord($pixel[1]);
			$blue  = ord($pixel[2]);
		}

		return (($red << 16) | ($green << 8) | $blue);
	}//end colourOf()

	/**
	 * The names of the image's stream filters, in order.
	 *
	 * @param PDFObject $image The image XObject.
	 *
	 * @return string[] The filter names.
	 */
	private function filters(PDFObject $image): array {
		preg_match_all('/\/([A-Za-z0-9]+)/', (string)($image['Filter'] ?? ''), $matches);

		return $matches[1];
	}//end filters()
}//end class
