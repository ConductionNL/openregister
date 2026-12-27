<?php

/**
 * Reads the page images of one loaded PDF for the PDF image burner.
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

use Closure;
use ddn\sapp\PDFDoc;
use ddn\sapp\PDFObject;
use ddn\sapp\pdfvalue\PDFValueObject;
use GdImage;
use RuntimeException;

/**
 * One loaded PDF and its file name: finds the one image XObject of a page, and
 * decodes it into a truecolour raster, refusing what cannot be written back.
 *
 * Its reads throw {@see PdfImageUnreadableException} with the reason only;
 * {@see forRegion()} turns that into the file's {@see ImageRegionNotBurnableException}
 * naming the region to blame. Built by {@see PdfImageBurner} per document.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
final class PdfImageDecoder {

	/**
	 * The colour components of each device colour space a burned raster can be written in.
	 */
	private const COMPONENTS = [
		'DeviceGray' => 1,
		'DeviceRGB' => 3,
	];

	/**
	 * Constructor.
	 *
	 * @param PDFDoc $doc      The loaded document.
	 * @param string $fileName The file, for the refusals.
	 */
	public function __construct(
		public readonly PDFDoc $doc,
		public readonly string $fileName,
	) {
	}//end __construct()

	/**
	 * The pages of the document.
	 *
	 * @return int The page count.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function pageCount(): int {
		return (int)$this->doc->get_page_count();
	}//end pageCount()

	/**
	 * Run reads of this document on behalf of one region: a read that cannot go on
	 * refuses the file, naming the region.
	 *
	 * @param ImageRegion          $region The region the reads are for.
	 * @param Closure(self): mixed $read   The reads.
	 *
	 * @throws ImageRegionNotBurnableException When a read refuses.
	 *
	 * @return mixed What the reads answer.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function forRegion(ImageRegion $region, Closure $read): mixed {
		try {
			return $read($this);
		} catch (PdfImageUnreadableException $e) {
			throw new ImageRegionNotBurnableException(fileName: $this->fileName, reason: $e->reason, region: $region);
		}
	}//end forRegion()

	/**
	 * The one image XObject of a page.
	 *
	 * @param int $page The 1-based page.
	 *
	 * @throws PdfImageUnreadableException When the page holds no image or more than one.
	 *
	 * @return PDFObject The image.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function pageImage(int $page): PDFObject {
		$images = $this->imagesOn(page: $page);
		if (count($images) !== 1) {
			throw new PdfImageUnreadableException(
				reason: sprintf('page %d holds %d images, so the region\'s box addresses no single image.', $page, count($images))
			);
		}

		return array_values($images)[0];
	}//end pageImage()

	/**
	 * The image XObjects a page's resources name, each object once.
	 *
	 * @param int $page The 1-based page number.
	 *
	 * @return array<int|string, PDFObject> The images, by object id.
	 */
	private function imagesOn(int $page): array {
		$images   = [];
		$xobjects = $this->dictionary(value: ($this->resources(page: $this->doc->get_page($page - 1))['XObject'] ?? null));
		foreach ((array)($xobjects?->get_keys() ?? []) as $key) {
			$oid    = $this->reference(value: $xobjects[$key]);
			$object = $this->objectOf(oid: $oid);
			if (($object instanceof PDFObject) === true && $this->name(value: $object['Subtype']) === 'Image') {
				$images[$oid] = $object;
			}
		}

		return $images;
	}//end imagesOn()

	/**
	 * Empty the XMP metadata stream an image carries, so its old metadata does not survive the rebuild.
	 *
	 * @param PDFObject $image The image XObject.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function blankMetadata(PDFObject $image): void {
		$metadata = $this->objectOf(oid: $this->reference(value: ($image['Metadata'] ?? null)));
		if ($metadata === false) {
			return;
		}

		$blank = new PDFObject($metadata->get_oid(), ['Type' => '/Metadata', 'Subtype' => '/XML', 'Length' => 0]);
		$blank->set_stream('', true);
		$this->doc->add_object($blank);
	}//end blankMetadata()

	/**
	 * Decode an image XObject into a truecolour raster, with its colour components.
	 *
	 * @param PDFObject $image The image XObject.
	 *
	 * @throws PdfImageUnreadableException When the image cannot be written back or does not decode.
	 *
	 * @return array{0: GdImage, 1: int} The raster, and 1 (gray) or 3 (RGB) components.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function raster(PDFObject $image): array {
		$components = $this->components(image: $image);
		$size = [(int)(string)$image['Width'], (int)(string)$image['Height'], $components];

		return [$this->decode(image: $image, size: $size), $components];
	}//end raster()

	/**
	 * The resource dictionary of a page, inherited from its parents when the page has none.
	 *
	 * @param mixed $page The page object, or false when the document has no such page.
	 *
	 * @return PDFValueObject|null The resources.
	 */
	private function resources(mixed $page): ?PDFValueObject {
		$node = $page;
		for ($depth = 0; $depth < 32 && ($node instanceof PDFObject) === true; $depth++) {
			$resources = $this->dictionary(value: ($node['Resources'] ?? null));
			if ($resources !== null) {
				return $resources;
			}

			$parent = $this->reference(value: ($node['Parent'] ?? null));
			$node = $this->objectOf(oid: $parent);
		}

		return null;
	}//end resources()

	/**
	 * The colour components of an image, refusing what cannot be written back.
	 *
	 * @param PDFObject $image The image XObject.
	 *
	 * @throws PdfImageUnreadableException When it is a mask, not 8 bits, or not gray or RGB.
	 *
	 * @return int 1 or 3.
	 */
	private function components(PDFObject $image): int {
		if (strtolower(trim((string)($image['ImageMask'] ?? ''))) === 'true') {
			throw new PdfImageUnreadableException(reason: 'the image is a stencil mask.');
		}

		$space      = $this->colourSpace(value: (string)($image['ColorSpace'] ?? ''));
		$components = $this->componentsOf(space: $space);
		$bits = (int)(string)($image['BitsPerComponent'] ?? '8');
		if (in_array($components, [1, 3], true) === false || $bits !== 8) {
			throw new PdfImageUnreadableException(
				reason: sprintf('the image\'s colour space %s at %d bits per component cannot be burned.', self::orNone(text: $space), $bits)
			);
		}

		return $components;
	}//end components()

	/**
	 * The component count of a colour space: a device space's own, or what an ICC profile declares.
	 *
	 * @param string $space The colour space.
	 *
	 * @return int|null The count, or null when unknown.
	 */
	private function componentsOf(string $space): ?int {
		if (preg_match('/^\[\s*\/ICCBased\b/', $space) === 1) {
			return $this->iccComponents(space: $space);
		}

		return (self::COMPONENTS[$this->name(value: $space) ?? ''] ?? null);
	}//end componentsOf()

	/**
	 * The component count an ICC-based colour space's profile stream declares.
	 *
	 * @param string $space The colour space, `[/ICCBased n 0 R]`.
	 *
	 * @return int|null The profile's `/N`, or null when the profile cannot be read.
	 */
	private function iccComponents(string $space): ?int {
		if (preg_match('/\/ICCBased\s+(\d+)\s+\d+\s+R/', $space, $match) !== 1) {
			return null;
		}

		$profile = $this->doc->get_object((int)$match[1]);
		if (($profile instanceof PDFObject) === false || isset($profile['N']) === false) {
			return null;
		}

		return (int)(string)$profile['N'];
	}//end iccComponents()

	/**
	 * Decode an image XObject of a known size into a truecolour raster.
	 *
	 * @param PDFObject                     $image The image XObject.
	 * @param array{0: int, 1: int, 2: int} $size  Width, height and colour components.
	 *
	 * @throws PdfImageUnreadableException When the encoding is not JPEG, Flate or none, or the samples do not decode.
	 *
	 * @return GdImage The raster.
	 */
	private function decode(PDFObject $image, array $size): GdImage {
		$filters = self::filters(image: $image);
		$jpeg    = self::jpegBytes(image: $image, filters: $filters);
		if ($jpeg !== null) {
			return self::jpegRaster(bytes: $jpeg, size: $size);
		}

		return self::pixelRaster(samples: self::rawSamples(image: $image, filters: $filters, size: $size), size: $size);
	}//end decode()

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
	private static function rawSamples(PDFObject $image, array $filters, array $size): string {
		$samples = false;
		if (in_array($filters, [[], ['FlateDecode']], true) === true) {
			$samples = $image->get_stream(false);
		}

		if (self::fitsSize(samples: $samples, size: $size) === false) {
			throw new PdfImageUnreadableException(
				reason: sprintf('the image\'s encoding %s cannot be burned.', self::orNone(text: implode(', ', $filters)))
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
	private static function jpegBytes(PDFObject $image, array $filters): ?string {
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
	private static function jpegRaster(string $bytes, array $size): GdImage {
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
	private static function pixelRaster(string $samples, array $size): GdImage {
		[$width, $height, $components] = $size;
		$raster = imagecreatetruecolor($width, $height);
		if ($raster === false) {
			throw new RuntimeException('Could not allocate the raster.');
		}

		$offset = 0;
		for ($y = 0; $y < $height; $y++) {
			for ($x = 0; $x < $width; $x++) {
				imagesetpixel($raster, $x, $y, self::colourAt(samples: $samples, offset: $offset, components: $components));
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
	private static function colourAt(string $samples, int $offset, int $components): int {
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
	private static function filters(PDFObject $image): array {
		preg_match_all('/\/([A-Za-z0-9]+)/', (string)($image['Filter'] ?? ''), $matches);

		return $matches[1];
	}//end filters()

	/**
	 * A dictionary value, inline or behind a reference.
	 *
	 * @param mixed $value The value.
	 *
	 * @return PDFValueObject|null The dictionary.
	 */
	private function dictionary(mixed $value): ?PDFValueObject {
		if ($value instanceof PDFValueObject) {
			return $value;
		}

		$object = $this->objectOf(oid: $this->reference(value: $value));
		if (($object instanceof PDFObject) === true && $object->get_value() instanceof PDFValueObject) {
			return $object->get_value();
		}

		return null;
	}//end dictionary()

	/**
	 * The object behind an id.
	 *
	 * @param int|null $oid The id, or none.
	 *
	 * @return PDFObject|false The object, or false when there is none.
	 */
	private function objectOf(?int $oid): PDFObject|false {
		if ($oid === null) {
			return false;
		}

		$object = $this->doc->get_object($oid);
		if (($object instanceof PDFObject) === false) {
			return false;
		}

		return $object;
	}//end objectOf()

	/**
	 * A text for a refusal, `none` when it is empty.
	 *
	 * @param string $text The text.
	 *
	 * @return string The text or `none`.
	 */
	private static function orNone(string $text): string {
		if ($text === '') {
			return 'none';
		}

		return $text;
	}//end orNone()

	/**
	 * The object id a value references.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null The id.
	 */
	private function reference(mixed $value): int|null {
		if (is_object($value) === false || method_exists($value, 'get_object_referenced') === false) {
			return null;
		}

		$oid = $value->get_object_referenced();
		if ($oid === false || is_array($oid) === true) {
			return null;
		}

		return (int)$oid;
	}//end reference()

	/**
	 * The colour space an image names, read through an indirect reference.
	 *
	 * Many producers write `/ColorSpace 10 0 R` with `[/ICCBased 9 0 R]` or a
	 * name in object 10; the reference itself names no colour space.
	 *
	 * @param string $value The image's ColorSpace entry as written.
	 *
	 * @return string The colour space itself, or the value as written when it is no reference or its object is missing.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	private function colourSpace(string $value): string {
		if (preg_match('/^\s*(\d+)\s+\d+\s+R\s*$/', $value, $match) !== 1) {
			return $value;
		}

		$object = $this->doc->get_object((int)$match[1]);
		if (($object instanceof PDFObject) === false) {
			return $value;
		}

		return trim((string)$object->get_value());
	}//end colourSpace()

	/**
	 * A name value without its slash.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The name.
	 */
	private function name(mixed $value): ?string {
		if ($value === null || $value === false) {
			return null;
		}

		return ltrim(trim((string)$value), '/');
	}//end name()
}//end class
