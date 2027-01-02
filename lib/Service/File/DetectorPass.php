<?php

/**
 * Runs the registered region detectors over a file's images.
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
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCP\Files\File;
use Throwable;


/**
 * Hands a file's images to every registered region detector and stores what each finds.
 *
 * Split out of ImageRedactionService so that class stays under the coupling bound.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class DetectorPass {

	/**
	 * Constructor.
	 *
	 * @param ImageRedactionTools $tools The detector registry and the PDF page image reader.
	 * @param DetectorRegionStore $store Where a found region is stored.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		private readonly ImageRedactionTools $tools,
		private readonly DetectorRegionStore $store,
	) {
	}//end __construct()

	/**
	 * Run every registered detector over the pages and store what each finds.
	 *
	 * @param array<string, mixed>                                                     $pages  The rendered pages.
	 * @param array{fileId: int, chunkId: int, sourceOrganisation: string|null} $target Where a found region is stored.
	 *
	 * @return array{regions: list<ImageRegion>, statuses: array<string, array<string, mixed>>} The stored regions and each detector's status.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function runDetectors(array $pages, array $target): array {
		$regions  = [];
		$statuses = [];
		foreach ($this->tools->detectors->all() as $name => $detector) {
			$run = $this->runDetector(detector: $detector, pages: $pages);
			$statuses[$name] = $this->detectorStatus(run: $run);
			foreach ($run['regions'] as $region) {
				$regions[] = $this->store->storeDetectorRegion(region: $region, target: $target);
			}
		}

		return ['regions' => $regions, 'statuses' => $statuses];
	}//end runDetectors()

	/**
	 * The status a detector run reports: its status and reason, and its classes when it said them.
	 *
	 * @param array{status: string, reason: ?string, regions: list<ImageRegion>, classes: list<string>|null} $run The run, from runDetector().
	 *
	 * @return array{status: string, reason: ?string, classes?: list<string>}
	 */
	private function detectorStatus(array $run): array {
		$status = ['status' => $run['status'], 'reason' => $run['reason']];
		if ($run['classes'] !== null) {
			$status['classes'] = $run['classes'];
		}

		return $status;
	}//end detectorStatus()

	/**
	 * The images a detector looks at: a standalone image as itself, a PDF's page images by page.
	 *
	 * @param File   $file     The file.
	 * @param string $mimeType Its MIME type.
	 *
	 * @return array{images?: array<int, string>, standalone?: string, reason?: string} The images, or why there are none.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function pagesOf(File $file, string $mimeType): array {
		if (in_array($mimeType, PipelineSteps::IMAGE_TYPES, true) === true) {
			return ['standalone' => (string)$file->getContent()];
		}

		if ($mimeType !== PdfPageImagesInterface::MIME_TYPE || $this->tools->pdfImages === null) {
			return ['reason' => sprintf('page images of %s files are not handed to detectors yet', $mimeType)];
		}

		return $this->pdfPagesOf(file: $file, pdfImages: $this->tools->pdfImages);
	}//end pagesOf()

	/**
	 * The page images of a PDF, by page, or why there are none.
	 *
	 * @param File                   $file      The PDF.
	 * @param PdfPageImagesInterface $pdfImages Reads its page images.
	 *
	 * @return array{images?: array<int, string>, reason?: string}
	 */
	private function pdfPagesOf(File $file, PdfPageImagesInterface $pdfImages): array {
		try {
			$pages = $pdfImages->pageImages(bytes: (string)$file->getContent(), fileName: (string)$file->getName());
		} catch (Throwable $e) {
			return ['reason' => $e->getMessage()];
		}

		if ($pages['images'] === []) {
			return ['images' => [], 'reason' => 'no page of the PDF holds a single image a detector can read'];
		}

		return ['images' => $pages['images']];
	}//end pdfPagesOf()

	/**
	 * The classes every page's detector looked for so far: the first page's, then their intersection.
	 * A page whose detector reports no classes leaves them as they were.
	 *
	 * @param array<string>|null $known   The classes so far, or null before the first page.
	 * @param array<string>|null $offered The classes this page's detector reports, or null.
	 *
	 * @return array<string>|null
	 */
	private function sharedClasses(array|null $known, array|null $offered): array|null {
		if ($offered === null) {
			return $known;
		}

		if ($known === null) {
			return $offered;
		}

		return array_values(array_intersect($known, $offered));
	}//end sharedClasses()

	/**
	 * Run one detector over the file's images.
	 *
	 * A PDF's page image is handed with its page number, and every region it
	 * answers is stored on that page, so its box is relative to the image the
	 * burn replaces.
	 *
	 * @param IImageRegionDetector                                                $detector The detector.
	 * @param array{images?: array<int, string>, standalone?: string, reason?: string} $pages    The images, from pagesOf().
	 *
	 * @return array{status: string, reason: ?string, regions: list<ImageRegion>, classes: list<string>|null} The run.
	 *   `classes`: checked on every page; null when unsaid.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	private function runDetector(IImageRegionDetector $detector, array $pages): array {
		if ($detector->isInstalled() === false) {
			return ['status' => ImageDetection::DETECTOR_NOT_INSTALLED, 'reason' => 'not-installed', 'regions' => [], 'classes' => null];
		}

		$images = $this->detectableImages(pages: $pages);
		if ($images === []) {
			return ['status' => ImageDetection::DETECTOR_FAILED, 'reason' => ($pages['reason'] ?? 'nothing to detect'), 'regions' => [], 'classes' => null];
		}

		try {
			$found = $this->detectPages(detector: $detector, images: $images);
		} catch (Throwable $e) {
			return ['status' => ImageDetection::DETECTOR_FAILED, 'reason' => $e->getMessage(), 'regions' => [], 'classes' => null];
		}

		return ['status' => ImageDetection::DETECTOR_RAN, 'reason' => null, 'regions' => $found['regions'], 'classes' => $found['classes']];
	}//end runDetector()

	/**
	 * Hand every image to a detector and gather its regions and the classes it checked on every page.
	 *
	 * @param IImageRegionDetector $detector The detector.
	 * @param array<int, string>   $images   Image bytes by page (0: a standalone image).
	 *
	 * @return array{regions: list<ImageRegion>, classes: list<string>|null} `classes`: null as soon as one page does not say.
	 *
	 * @throws Throwable When the detector fails on a page.
	 */
	private function detectPages(IImageRegionDetector $detector, array $images): array {
		$regions = [];
		$offers  = [];
		foreach ($images as $page => $bytes) {
			$onPage   = $this->pageNumber(page: $page);
			$answer   = $detector->detect(imageBytes: $bytes, page: $onPage);
			$offers[] = ($answer['detector']['classes'] ?? null);
			array_push($regions, ...$this->answerRegions(answer: $answer, onPage: $onPage));
		}

		return ['regions' => $regions, 'classes' => $this->checkedClasses(offers: $offers)];
	}//end detectPages()

	/**
	 * Classes checked on every page: the intersection; unknown as soon as one page does not say.
	 *
	 * @param list<list<string>|null> $offers The classes each page's answer offered, null when it did not say.
	 *
	 * @return list<string>|null The classes, or null when unknown.
	 */
	private function checkedClasses(array $offers): ?array {
		$classes = null;
		foreach ($offers as $offered) {
			if ($offered === null) {
				return null;
			}

			$classes = $this->sharedClasses(known: $classes, offered: $offered);
		}

		return $classes;
	}//end checkedClasses()

	/**
	 * The page a detector is told about: a PDF page's number, none for a standalone image (0).
	 *
	 * @param int $page The image's key.
	 *
	 * @return int|null
	 */
	private function pageNumber(int $page): ?int {
		if ($page > 0) {
			return $page;
		}

		return null;
	}//end pageNumber()

	/**
	 * The images a detector reads: the standalone image, else the pages' images.
	 *
	 * @param array<string, mixed> $pages The rendered pages.
	 *
	 * @return array<int, string> Image bytes by page.
	 */
	private function detectableImages(array $pages): array {
		if (isset($pages['standalone']) === true) {
			return [0 => $pages['standalone']];
		}

		return ($pages['images'] ?? []);
	}//end detectableImages()

	/**
	 * The regions of one detector answer, placed on its page when it has one.
	 *
	 * @param array<string, mixed> $answer The detector's answer.
	 * @param int|null             $onPage The page, null for a standalone image.
	 *
	 * @return list<ImageRegion> The regions.
	 */
	private function answerRegions(array $answer, ?int $onPage): array {
		$source = $answer['detector']['name'].' '.$answer['detector']['version'];
		$found  = [];
		foreach ($answer['regions'] as $region) {
			$found[] = $this->onPage(region: ImageRegion::fromDetector(region: $region, source: $source), page: $onPage);
		}

		return $found;
	}//end answerRegions()

	/**
	 * A detector region placed on a page; unchanged for a standalone image.
	 *
	 * @param ImageRegion $region The region.
	 * @param int|null    $page   The page, null for a standalone image.
	 *
	 * @return ImageRegion The region on its page.
	 */
	private function onPage(ImageRegion $region, ?int $page): ImageRegion {
		if ($page === null) {
			return $region;
		}

		return new ImageRegion(
			page: $page,
			box: $region->box,
			entityType: $region->entityType,
			finding: new RegionFinding(confidence: $region->confidence, source: $region->source)
		);
	}//end onPage()
}//end class
