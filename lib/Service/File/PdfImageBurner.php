<?php

/**
 * Burns decided regions into the page images of a PDF.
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

use ddn\sapp\PDFDoc;
use OCA\OpenRegister\Support\Pdf\PdfPageTreeGuard;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use ddn\sapp\PDFObject;
use GdImage;
use Throwable;

/**
 * Replaces the image XObject of every page a region addresses with a burned raster.
 *
 * A region's `page` is the 1-based PDF page and its box is relative to that
 * page's image, so the page must hold exactly one image XObject; a page with
 * none or with several is refused rather than guessed at. The burned image is
 * written Flate-compressed in the image's own colour space under the same
 * object id, its XMP metadata stream is emptied, and the document is rebuilt
 * in one revision, so the original image stream is absent from the output.
 * No annotation or overlay is added. A page a full-page region covers is
 * blanked whatever it holds ({@see PdfPageBlanker}), so a born-digital page
 * (text and vectors, or several images) can be withheld whole.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
class PdfImageBurner implements PdfPageImagesInterface {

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
	 * Whether a type is a PDF.
	 *
	 * @param string $mimeType The type.
	 *
	 * @return bool True for a PDF.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public static function handles(string $mimeType): bool {
		return $mimeType === self::MIME_TYPE;
	}//end handles()

	/**
	 * Burn the regions into the images of the pages they address.
	 *
	 * @param string            $bytes    The PDF.
	 * @param list<ImageRegion> $regions  The decided regions; `page` is the 1-based PDF page.
	 * @param string            $fileName The file, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the PDF does not load, or a region addresses no single burnable image.
	 *
	 * @return string The PDF with the affected images replaced.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function burn(string $bytes, array $regions, string $fileName): string {
		$pdf = $this->load(bytes: $bytes, fileName: $fileName);
		$blanker = new PdfPageBlanker();
		[$blanked, $burned] = $blanker->split(regionsByPage: $this->regionsByPage(regions: $regions, pdf: $pdf));
		foreach ($burned as $page => $pageRegions) {
			$image = $pdf->forRegion(region: $pageRegions[0], read: static fn (PdfImageDecoder $pdf): PDFObject => $pdf->pageImage(page: $page));
			$pdf->blankMetadata(image: $image);
			$pdf->doc->add_object($this->burnedImage(pdf: $pdf, image: $image, regions: $pageRegions));
		}

		$blanker->blank(doc: $pdf->doc, pages: $blanked);

		return $this->serialised(pdf: $pdf);
	}//end burn()

	/**
	 * The burned PDF's bytes, rebuilt.
	 *
	 * @param PdfImageDecoder $pdf The burned PDF.
	 *
	 * @throws ImageRegionNotBurnableException When it cannot be written.
	 *
	 * @return string The bytes.
	 */
	private function serialised(PdfImageDecoder $pdf): string {
		try {
			$serialised = $pdf->doc->to_pdf_file_s(rebuild: true);
		} catch (Throwable) {
			$serialised = false;
		}

		if (is_string($serialised) === false || $serialised === '') {
			throw new ImageRegionNotBurnableException(fileName: $pdf->fileName, reason: 'the burned PDF could not be written.');
		}

		return $serialised;
	}//end serialised()

	/**
	 * The image of every page that holds exactly one decodable image, as PNG, by 1-based page.
	 *
	 * The same image a region's box is relative to when it is burned, so a
	 * detector that reads it answers boxes the burn can use as they are. A page
	 * with no image, several images or an image this burner cannot decode is
	 * listed under `skipped` with the reason, never guessed at.
	 *
	 * @param string $bytes    The PDF.
	 * @param string $fileName The file, for the reasons.
	 *
	 * @throws ImageRegionNotBurnableException When the PDF does not load.
	 *
	 * @return array{images: array<int, string>, skipped: array<int, string>} The PNG per page, and why the other pages have none.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	#[\Override]
	public function pageImages(string $bytes, string $fileName): array {
		$pdf = $this->load(bytes: $bytes, fileName: $fileName);
		$images = [];
		$skipped = [];
		$pageCount = $pdf->pageCount();
		for ($page = 1; $page <= $pageCount; $page++) {
			try {
				$images[$page] = $this->png(image: $pdf->raster(image: $pdf->pageImage(page: $page))[0]);
			} catch (PdfImageUnreadableException $e) {
				$skipped[$page] = $e->reason;
			}
		}

		return ['images' => $images, 'skipped' => $skipped];
	}//end pageImages()

	/**
	 * Encode a raster as PNG.
	 *
	 * @param GdImage $image The raster.
	 *
	 * @return string The PNG bytes.
	 */
	private function png(GdImage $image): string {
		ob_start();
		imagepng($image);

		return (string)ob_get_clean();
	}//end png()

	/**
	 * Load the PDF.
	 *
	 * @param string $bytes    The PDF.
	 * @param string $fileName The file, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When it does not load.
	 *
	 * @return PdfImageDecoder The document, with the file it came from.
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Decodes untrusted bytes; a false result is checked, @ silences its warning.
	 */
	private function load(string $bytes, string $fileName): PdfImageDecoder {
		$doc = false;
		if ($bytes !== '') {
			try {
				$doc = @PdfPageTreeGuard::load(bytes: $bytes);
			} catch (Throwable) {
				$doc = false;
			}
		}

		if (($doc instanceof PDFDoc) === false) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: 'the PDF is corrupt or encrypted.');
		}

		return new PdfImageDecoder(doc: $doc, fileName: $fileName);
	}//end load()

	/**
	 * Group the regions by the page they address, as standalone regions.
	 *
	 * @param list<ImageRegion> $regions The regions.
	 * @param PdfImageDecoder   $pdf     The PDF, for its pages and the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When a region names no page of the PDF.
	 *
	 * @return array<int, list<ImageRegion>> The regions per 1-based page, each with page null.
	 */
	private function regionsByPage(array $regions, PdfImageDecoder $pdf): array {
		$byPage = [];
		foreach ($regions as $region) {
			$byPage[self::pageOf(region: $region, pdf: $pdf)][] = self::standalone(region: $region);
		}

		return $byPage;
	}//end regionsByPage()

	/**
	 * The 1-based PDF page a region addresses.
	 *
	 * @param ImageRegion     $region The region.
	 * @param PdfImageDecoder $pdf    The PDF, for its pages and the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the region names no page of the PDF.
	 *
	 * @return int The page.
	 */
	private static function pageOf(ImageRegion $region, PdfImageDecoder $pdf): int {
		$pageCount = $pdf->pageCount();
		$page      = ($region->page ?? 0);
		if ($page < 1 || $page > $pageCount) {
			throw new ImageRegionNotBurnableException(
				fileName: $pdf->fileName,
				reason: sprintf('the PDF has %d pages, so the region addresses none of them.', $pageCount),
				region: $region
			);
		}

		return $page;
	}//end pageOf()

	/**
	 * The region without its page, as burned into the page's single image.
	 *
	 * @param ImageRegion $region The region.
	 *
	 * @return ImageRegion The same region with page null.
	 */
	private static function standalone(ImageRegion $region): ImageRegion {
		return new ImageRegion(
			page: null,
			box: $region->box,
			entityType: $region->entityType,
			confidence: $region->confidence,
			source: $region->source,
			relationId: $region->relationId
		);
	}//end standalone()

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
	 */
	private function burnedImage(PdfImageDecoder $pdf, PDFObject $image, array $regions): PDFObject {
		[$raster, $components] = $pdf->forRegion(region: $regions[0], read: static fn (PdfImageDecoder $pdf): array => $pdf->raster(image: $image));

		$png    = $this->png(image: $raster);
		$burned = imagecreatefromstring($this->burner->burn(bytes: $png, mimeType: 'image/png', regions: $regions, fileName: $pdf->fileName));
		if (($burned instanceof GdImage) === false) {
			throw new ImageRegionNotBurnableException(fileName: $pdf->fileName, reason: 'the burned image could not be read back.', region: $regions[0]);
		}

		$fields = $this->replacementFields(image: $image);
		$stream = (string)gzcompress($this->samples(image: $burned, components: $components));
		$fields['Length'] = strlen($stream);
		$replacement = new PDFObject($image->get_oid(), $fields);
		$replacement->set_stream($stream, true);

		return $replacement;
	}//end burnedImage()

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
	 * Decode ASCII85 (PDF's ASCII85Decode filter).
	 *
	 * Whitespace is ignored, `<~` and `~>` are optional, `z` stands for four
	 * zero bytes, and a final partial group of n characters gives n - 1 bytes.
	 *
	 * @param string $data The encoded stream.
	 *
	 * @return string|null The bytes, or null when the data is not ASCII85.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	public static function ascii85(string $data): ?string {
		$data   = self::ascii85Body(data: $data);
		$out    = '';
		$group  = [];
		$length = strlen($data);
		for ($i = 0; $i < $length; $i++) {
			$bytes = self::ascii85Step(char: $data[$i], group: $group);
			if ($bytes === null) {
				return null;
			}

			$out .= $bytes;
		}

		return self::ascii85Tail(out: $out, group: $group);
	}//end ascii85()

	/**
	 * The ASCII85 data without whitespace, the optional `<~` and everything from the first `~>` on.
	 *
	 * @param string $data The encoded stream.
	 *
	 * @return string The digits.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private static function ascii85Body(string $data): string {
		$data = (string)preg_replace(['/\s+/', '/^<~/'], '', $data);

		return explode('~>', $data, 2)[0];
	}//end ascii85Body()

	/**
	 * Read one ASCII85 character into the open group.
	 *
	 * @param string    $char  The character.
	 * @param list<int> $group The digits of the open group; a full group is decoded and emptied.
	 *
	 * @return string|null The bytes it completes (often none), or null when it is not ASCII85.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private static function ascii85Step(string $char, array &$group): ?string {
		if ($char === 'z' && $group === []) {
			return "\0\0\0\0";
		}

		$digit = self::ascii85Digit(char: $char);
		if ($digit === null) {
			return null;
		}

		$group[] = $digit;
		return self::ascii85Flush(group: $group);
	}//end ascii85Step()

	/**
	 * The base-85 digit of one character, or null when it is not an ASCII85 digit.
	 *
	 * @param string $char The character.
	 *
	 * @return int|null The digit, 0 to 84.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private static function ascii85Digit(string $char): ?int {
		$digit = (ord($char) - 33);
		if ($digit < 0 || $digit > 84) {
			return null;
		}

		return $digit;
	}//end ascii85Digit()

	/**
	 * Decode the open group once it holds five digits, and empty it.
	 *
	 * @param list<int> $group The digits of the open group.
	 *
	 * @return string The four bytes of a full group, or '' while it is still open.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private static function ascii85Flush(array &$group): string {
		if (count($group) < 5) {
			return '';
		}

		$bytes = self::ascii85Group(digits: $group, bytes: 4);
		$group = [];
		return $bytes;
	}//end ascii85Flush()

	/**
	 * The decoded bytes with a final partial group of n characters added as n - 1 bytes.
	 *
	 * @param string    $out   The bytes decoded so far.
	 * @param list<int> $group The digits of the final partial group, if any.
	 *
	 * @return string|null The bytes, or null when the final group is a single character.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private static function ascii85Tail(string $out, array $group): ?string {
		if (count($group) === 1) {
			return null;
		}

		if ($group === []) {
			return $out;
		}

		return $out . self::ascii85Group(digits: array_pad($group, 5, 84), bytes: (count($group) - 1));
	}//end ascii85Tail()

	/**
	 * The first bytes of one five-digit ASCII85 group.
	 *
	 * @param list<int> $digits Five base-85 digits.
	 * @param int       $bytes  How many of the four bytes to keep.
	 *
	 * @return string The bytes.
	 */
	private static function ascii85Group(array $digits, int $bytes): string {
		$value = 0;
		foreach ($digits as $digit) {
			$value = ($value * 85 + $digit);
		}

		return substr(pack('N', ($value & 0xFFFFFFFF)), 0, $bytes);
	}//end ascii85Group()
}//end class
