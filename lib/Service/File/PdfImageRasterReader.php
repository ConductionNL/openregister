<?php

/**
 * PdfImageRasterReader - decodes a PDF image XObject into a truecolour raster
 *
 * Split out of PdfImageDecoder: reads a JPEG, an ASCII85-wrapped JPEG, or raw
 * and Flate samples, and refuses any other encoding.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * Decodes the pixels of an image XObject.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class PdfImageRasterReader {

	/**
	 * Decode an image XObject of a known size into a truecolour raster.
	 *
	 * @param PDFObject                     $image The image XObject.
	 * @param array{0: int, 1: int, 2: int} $size  Width, height and colour components.
	 *
	 * @throws PdfImageUnreadableException When the encoding is not JPEG, Flate or none, or the samples do not decode.
	 *
	 * @return GdImage The raster.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function decode(PDFObject $image, array $size): GdImage {
		$filters = $this->filters(image: $image);
		$jpeg    = $this->jpegBytes(image: $image, filters: $filters);
		if ($jpeg !== null) {
			return $this->jpegRaster(bytes: $jpeg, size: $size);
		}

		return $this->pixelRaster(samples: $this->rawSamples(image: $image, filters: $filters, size: $size), size: $size);
	}//end decode()

	/**
	 * The filter names for a refusal, `none` when there are none.
	 *
	 * @param list<string> $filters The filter names.
	 *
	 * @return string The names, comma separated, or `none`.
	 */
	private function named(array $filters): string {
		if ($filters === []) {
			return 'none';
		}

		return implode(', ', $filters);
	}//end named()

	/**
	 * The raw samples of an unencoded or Flate image, exactly as many as its size declares.
	 *
	 * @param PDFObject                     $image   The image XObject.
	 * @param list<string>                  $filters Its filter names.
	 * @param array{0: int, 1: int, 2: int} $size    Width, height and colour components.
	 *
	 * @throws PdfImageUnreadableException When the encoding is another, or the samples do not fit the size.
	 *
	 * @return string The samples.
	 */
	private function rawSamples(PDFObject $image, array $filters, array $size): string {
		$samples = false;
		if (in_array($filters, [[], ['FlateDecode']], true) === true) {
			$samples = $image->get_stream(false);
		}

		if (self::fitsSize(samples: $samples, size: $size) === false) {
			throw new PdfImageUnreadableException(
				reason: sprintf('the image\'s encoding %s cannot be burned.', $this->named(filters: $filters))
			);
		}

		return $samples;
	}//end rawSamples()

	/**
	 * Whether raw samples are exactly as many as a non-empty image size declares.
	 *
	 * @param mixed                         $samples The stream read, or false when there is none.
	 * @param array{0: int, 1: int, 2: int} $size    Width, height and colour components.
	 *
	 * @return bool True when the samples fill the image exactly.
	 */
	private static function fitsSize(mixed $samples, array $size): bool {
		[$width, $height, $components] = $size;
		return is_string($samples) === true && $width >= 1 && $height >= 1 && strlen($samples) === ($width * $height * $components);
	}//end fitsSize()

	/**
	 * The JPEG bytes of an image, bare or wrapped in ASCII85 (reportlab's default output).
	 *
	 * @param PDFObject    $image   The image XObject.
	 * @param list<string> $filters Its filter names.
	 *
	 * @throws PdfImageUnreadableException When the ASCII85 encoding does not decode.
	 *
	 * @return string|null The JPEG, or null when the image is no JPEG.
	 */
	private function jpegBytes(PDFObject $image, array $filters): ?string {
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
	 * Decode a JPEG image XObject into a truecolour raster of the declared size.
	 *
	 * @param string                        $bytes The JPEG bytes.
	 * @param array{0: int, 1: int, 2: int} $size  The declared width and height (and components).
	 *
	 * @throws PdfImageUnreadableException When the JPEG does not decode or has another size.
	 *
	 * @return GdImage The raster.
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
	 * A truecolour raster drawn from raw samples, one (grey) or three (RGB) components per pixel.
	 *
	 * @param string                        $samples The samples, row by row.
	 * @param array{0: int, 1: int, 2: int} $size    Width, height and components (1 or 3).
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
				imagesetpixel($raster, $x, $y, $this->colourAt(samples: $samples, offset: $offset, components: $components));
				$offset += $components;
			}
		}

		return $raster;
	}//end pixelRaster()

	/**
	 * The truecolour value of the pixel whose samples start at an offset: grey repeated, or red, green, blue.
	 *
	 * @param string $samples    The samples.
	 * @param int    $offset     Where the pixel's first sample is.
	 * @param int    $components 1 (grey) or 3 (RGB).
	 *
	 * @return int The colour, 0xRRGGBB.
	 */
	private function colourAt(string $samples, int $offset, int $components): int {
		$red   = ord($samples[$offset]);
		$green = $red;
		$blue  = $red;
		if ($components === 3) {
			$green = ord($samples[($offset + 1)]);
			$blue  = ord($samples[($offset + 2)]);
		}

		return (($red << 16) | ($green << 8) | $blue);
	}//end colourAt()

	/**
	 * The filter names of an image's stream, in order.
	 *
	 * @param PDFObject $image The image XObject.
	 *
	 * @return list<string> The names, without slashes.
	 */
	private function filters(PDFObject $image): array {
		preg_match_all('/\/([A-Za-z0-9]+)/', (string)($image['Filter'] ?? ''), $matches);

		return $matches[1];
	}//end filters()
}//end class
