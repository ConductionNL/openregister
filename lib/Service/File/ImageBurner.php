<?php

/**
 * Burns regions into the pixels of a standalone image.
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

use GdImage;
use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;

/**
 * Decodes with GD (or {@see TiffCodec} for TIFF), paints each region as an opaque fill into the pixel data
 * and re-encodes. GD writes no EXIF, XMP, IPTC or thumbnail, so re-encoding
 * strips them; nothing is drawn as an overlay or a separate layer.
 *
 * A JPEG fill is widened to the 16-pixel grid the encoder works in, so the
 * region reads back as one colour instead of carrying compression ringing.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
class ImageBurner implements ImageBurnerInterface {

	/**
	 * The image types that can be decoded and encoded, by MIME type: GD's,
	 * plus baseline TIFF through {@see TiffCodec}.
	 *
	 * @var array<string, string>
	 */
	public const SUPPORTED = [
		'image/png' => 'png',
		'image/jpeg' => 'jpeg',
		'image/webp' => 'webp',
		'image/tiff' => 'tiff',
	];

	/**
	 * The JPEG block grid, with 2x2 chroma subsampling.
	 */
	private const JPEG_GRID = 16;

	/**
	 * Burn the regions and answer the re-encoded image.
	 *
	 * @param string            $bytes    The image.
	 * @param string            $mimeType Its MIME type.
	 * @param list<ImageRegion> $regions  The decided regions.
	 * @param string            $fileName The file, for messages.
	 *
	 * @return string The burned image.
	 *
	 * @throws ImageRegionNotBurnableException When the type is not supported, the image does not decode or a region does not fit.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	#[\Override]
	public function burn(string $bytes, string $mimeType, array $regions, string $fileName): string {
		$format = (self::SUPPORTED[$mimeType] ?? null);
		if ($format === null) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: sprintf('%s images cannot be burned on this instance.', $mimeType));
		}

		if ($format === 'tiff') {
			return $this->burnTiff(bytes: $bytes, regions: $regions, fileName: $fileName);
		}

		return $this->burnRaster(bytes: $bytes, format: $format, regions: $regions, fileName: $fileName);
	}//end burn()

	/**
	 * Burn the regions into a single-page image GD decodes, and re-encode it in its own format.
	 *
	 * @param string            $bytes    The image.
	 * @param string            $format   The GD format.
	 * @param list<ImageRegion> $regions  The decided regions.
	 * @param string            $fileName The file, for messages.
	 *
	 * @return string The burned image.
	 *
	 * @throws ImageRegionNotBurnableException When the image does not decode or a region names another page.
	 */
	private function burnRaster(string $bytes, string $format, array $regions, string $fileName): string {
		$image = $this->decode(bytes: $bytes, fileName: $fileName);
		$width = imagesx($image);
		$height = imagesy($image);
		imagealphablending($image, false);
		$fill = imagecolorallocatealpha($image, 0, 0, 0, 0);
		foreach ($regions as $region) {
			self::assertFirstPage(region: $region, fileName: $fileName);
			$rect = $this->pixels(box: $region->box, width: $width, height: $height, format: $format);
			imagefilledrectangle($image, $rect[0], $rect[1], $rect[2], $rect[3], $fill);
		}

		return $this->encode(image: $image, format: $format);
	}//end burnRaster()

	/**
	 * Refuse a region that addresses a page other than the first of a standalone image.
	 *
	 * @param ImageRegion $region   The region.
	 * @param string      $fileName The file, for messages.
	 *
	 * @return void
	 *
	 * @throws ImageRegionNotBurnableException When the region names another page.
	 */
	private static function assertFirstPage(ImageRegion $region, string $fileName): void {
		if ($region->page !== null && $region->page !== 1) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: 'a standalone image has no such page.', region: $region);
		}
	}//end assertFirstPage()

	/**
	 * Burn the regions into the page images of a PDF.
	 *
	 * A region's `page` is the 1-based PDF page, and its box is relative to that
	 * page's one image, which {@see PdfImageBurner} replaces by the burned raster.
	 *
	 * @param string            $bytes    The PDF.
	 * @param list<ImageRegion> $regions  The decided regions.
	 * @param string            $fileName The file, for messages.
	 *
	 * @return string The PDF with the affected page images replaced.
	 *
	 * @throws ImageRegionNotBurnableException When the PDF does not load, or a region addresses no single burnable image.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	#[\Override]
	public function burnPdfPages(string $bytes, array $regions, string $fileName): string {
		return (new PdfImageBurner(burner: $this))->burn(bytes: $bytes, regions: $regions, fileName: $fileName);
	}//end burnPdfPages()

	/**
	 * Burn the regions into the pages of a TIFF and re-encode it.
	 *
	 * A region's `page` is the 1-based page of a multi-page TIFF (null is the
	 * first). Re-encoding writes the pixels and resolution only, so EXIF, XMP,
	 * IPTC and thumbnails are dropped.
	 *
	 * @param string            $bytes    The TIFF.
	 * @param list<ImageRegion> $regions  The decided regions.
	 * @param string            $fileName The file, for messages.
	 *
	 * @return string The burned TIFF.
	 *
	 * @throws ImageRegionNotBurnableException When the TIFF does not decode or a region addresses a page it lacks.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	private function burnTiff(string $bytes, array $regions, string $fileName): string {
		$codec = new TiffCodec();
		$pages = $codec->decode(bytes: $bytes, fileName: $fileName);
		foreach ($regions as $region) {
			$index = (($region->page ?? 1) - 1);
			if (isset($pages[$index]) === false) {
				throw new ImageRegionNotBurnableException(fileName: $fileName, reason: 'the TIFF has no such page.', region: $region);
			}

			$page = $pages[$index];
			$rect = $this->pixels(box: $region->box, width: $page['width'], height: $page['height'], format: 'tiff');
			$channels = $page['channels'];
			$fill = str_repeat("\x00", $channels);
			if (($channels % 2) === 0) {
				$fill = str_repeat("\x00", ($channels - 1)) . "\xFF";
			}

			$run = str_repeat($fill, ($rect[2] - $rect[0] + 1));
			for ($y = $rect[1]; $y <= $rect[3]; $y++) {
				$page['pixels'] = substr_replace($page['pixels'], $run, ((($y * $page['width']) + $rect[0]) * $channels), strlen($run));
			}

			$pages[$index] = $page;
		}//end foreach

		return $codec->encode(pages: $pages);
	}//end burnTiff()

	/**
	 * Decode the image bytes.
	 *
	 * @param string $bytes    The image.
	 * @param string $fileName The file, for messages.
	 *
	 * @return GdImage The image.
	 *
	 * @throws ImageRegionNotBurnableException When it does not decode.
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private function decode(string $bytes, string $fileName): GdImage {
		$image = false;
		if ($bytes !== '') {
			$image = @imagecreatefromstring($bytes);
		}

		if (($image instanceof GdImage) === false) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: 'the image is corrupt or in an encoding that cannot be decoded.');
		}

		if (imageistruecolor($image) === false) {
			imagepalettetotruecolor($image);
		}

		return $image;
	}//end decode()

	/**
	 * The pixel rectangle of a box: x0, y0, x1, y1, inclusive.
	 *
	 * @param array{x: float, y: float, w: float, h: float} $box    The box.
	 * @param int                                           $width  The image width.
	 * @param int                                           $height The image height.
	 * @param string                                        $format The encoding.
	 *
	 * @return array{0: int, 1: int, 2: int, 3: int} The rectangle.
	 */
	private function pixels(array $box, int $width, int $height, string $format): array {
		$left = (int)floor($box['x'] * (float) $width);
		$top = (int)floor($box['y'] * (float) $height);
		$right = (int)ceil(($box['x'] + $box['w']) * (float) $width);
		$bottom = (int)ceil(($box['y'] + $box['h']) * (float) $height);
		if ($format === 'jpeg') {
			// Whole MCUs, plus one MCU margin: an encoder that subsamples
			// chroma (4:2:0; PHP's bundled GD does at every quality) lets the
			// decoder's chroma upsampling pull the neighbouring colour into
			// the region's outer pixels. With a margin of fill every chroma
			// sample next to the region is fill too, on every GD build.
			$left = ((intdiv($left, self::JPEG_GRID) - 1) * self::JPEG_GRID);
			$top = ((intdiv($top, self::JPEG_GRID) - 1) * self::JPEG_GRID);
			$right = (((int)ceil($right / self::JPEG_GRID) + 1) * self::JPEG_GRID);
			$bottom = (((int)ceil($bottom / self::JPEG_GRID) + 1) * self::JPEG_GRID);
		}

		return [
			max(0, $left),
			max(0, $top),
			min(($width - 1), max($left, ($right - 1))),
			min(($height - 1), max($top, ($bottom - 1))),
		];
	}//end pixels()

	/**
	 * Re-encode the image.
	 *
	 * @param GdImage $image  The image.
	 * @param string  $format The encoding.
	 *
	 * @return string The bytes.
	 */
	private function encode(GdImage $image, string $format): string {
		ob_start();
		if ($format === 'png') {
			imagesavealpha($image, true);
			imagepng($image);
		}

		if ($format === 'jpeg') {
			imagejpeg($image, null, 92);
		}

		if ($format !== 'png' && $format !== 'jpeg') {
			imagewebp($image, null, 90);
		}

		return (string)ob_get_clean();
	}//end encode()
}//end class
