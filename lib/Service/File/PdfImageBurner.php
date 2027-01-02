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

use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use ddn\sapp\PDFObject;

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
	 * Opens the PDF and writes the burned one back.
	 *
	 * @var PdfImageDocumentCodec
	 */
	private readonly PdfImageDocumentCodec $codec;

	/**
	 * Burns one image XObject and builds its replacement.
	 *
	 * @var PdfImageReplacement
	 */
	private readonly PdfImageReplacement $replacement;

	/**
	 * Constructor.
	 *
	 * @param ImageBurner $burner The burner of one raster.
	 */
	public function __construct(ImageBurner $burner) {
		$this->codec       = new PdfImageDocumentCodec();
		$this->replacement = new PdfImageReplacement(burner: $burner);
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
	 * @param string      $bytes   The PDF.
	 * @param FileRegions $regions The decided regions (`page` is the 1-based PDF page), and the file name for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the PDF does not load, or a region addresses no single burnable image.
	 *
	 * @return string The PDF with the affected images replaced.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function burn(string $bytes, FileRegions $regions): string {
		$pdf = $this->codec->load(bytes: $bytes, fileName: $regions->fileName);
		$blanker = new PdfPageBlanker();
		[$blanked, $burned] = $blanker->split(regionsByPage: $this->regionsByPage(regions: $regions->regions, pdf: $pdf));
		foreach ($burned as $page => $pageRegions) {
			$image = $pdf->forRegion(region: $pageRegions[0], read: static fn (PdfImageDecoder $pdf): PDFObject => $pdf->pageImage(page: $page));
			$pdf->blankMetadata(image: $image);
			$pdf->doc->add_object($this->replacement->burnedImage(pdf: $pdf, image: $image, regions: $pageRegions));
		}

		$blanker->blank(doc: $pdf->doc, pages: $blanked);

		return $this->codec->serialised(pdf: $pdf);
	}//end burn()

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
		$pdf = $this->codec->load(bytes: $bytes, fileName: $fileName);
		$images = [];
		$skipped = [];
		$pageCount = $pdf->pageCount();
		for ($page = 1; $page <= $pageCount; $page++) {
			try {
				$images[$page] = $this->replacement->png(image: $pdf->raster(image: $pdf->pageImage(page: $page))[0]);
			} catch (PdfImageUnreadableException $e) {
				$skipped[$page] = $e->reason;
			}
		}

		return ['images' => $images, 'skipped' => $skipped];
	}//end pageImages()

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
			finding: new RegionFinding(confidence: $region->confidence, source: $region->source, relationId: $region->relationId)
		);
	}//end standalone()
}//end class
