<?php

/**
 * The seam every redaction path uses to find and burn regions in images.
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

/**
 * Finds regions through OCR word boxes and registered detectors, stores each
 * as an EntityRelation with `page` and `box` so it goes through the same
 * decision and review as a text finding, and burns the decided ones.
 *
 * An image nothing could look at is never reported clean: without OCR words
 * the detection says so, and a region that cannot be burned leaves no output.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One detection and burn path for OCR words, detectors, office media and PDF page images.
 */
class ImageRedactionService {

	/**
	 * The standalone image types the seam detects: the image types of the anonymisation pipeline's steps.
	 *
	 * @var list<string>
	 */
	public const STANDALONE_TYPES = PipelineSteps::IMAGE_TYPES;

	/**
	 * The message when no OCR words with positions exist for a file.
	 */
	public const NO_OCR = 'No OCR words with positions were provided for this file, so it was not detected. '
		. 'Run OCR and pass its words to extractFromProvidedText() first.';

	/**
	 * Keeps detector regions and the run log, and reads decided regions back.
	 *
	 * @var ImageRegionStore
	 */
	private readonly ImageRegionStore $store;

	/**
	 * Burns decided regions into images and documents.
	 *
	 * @var ImageRegionBurning
	 */
	private readonly ImageRegionBurning $burning;

	/**
	 * Reads a file's images and runs one detector over them.
	 *
	 * @var ImageRegionDetection
	 */
	private readonly ImageRegionDetection $detection;

	/**
	 * Constructor.
	 *
	 * @param ImageRedactionRecords $records Where findings are read from and kept: chunks, relations, entities, the run log.
	 * @param ImageRedactionTools   $tools   What finds and burns regions: detectors, locator, burners, PDF readers.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		private readonly ImageRedactionRecords $records,
		private readonly ImageRedactionTools $tools,
	) {
		$this->store     = new ImageRegionStore(records: $records);
		$this->burning   = new ImageRegionBurning(tools: $tools);
		$this->detection = new ImageRegionDetection(tools: $tools);
	}//end __construct()

	/**
	 * The file's decided regions: every relation with a box not marked skipAnonymization.
	 *
	 * @param File $file The file.
	 *
	 * @return list<ImageRegion> The regions.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function decidedRegions(File $file): array {
		return $this->store->decidedRegions(file: $file);
	}//end decidedRegions()

	/**
	 * Burn the regions into the pixels and write the `_anonymized` sibling.
	 *
	 * Nothing is written unless every region was burned. For a DOCX or ODT the
	 * region's `page` is the 1-based position of the image among the document's
	 * media parts, and only those parts are replaced. For a PDF it is the 1-based
	 * page, whose one image XObject is replaced by the burned raster.
	 *
	 * @param File              $file    The image.
	 * @param list<ImageRegion> $regions The decided regions.
	 *
	 * @return File The anonymised sibling.
	 *
	 * @throws ImageRegionNotBurnableException When a region cannot be burned; no output is left behind.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function redactImage(File $file, array $regions): File {
		return $this->burning->redactImage(file: $file, regions: $regions);
	}//end redactImage()

	/**
	 * Burn the regions into the media of an office file's bytes.
	 *
	 * The text path writes the `_anonymized` DOCX or ODT first; this burns the
	 * decided image regions into that output, so text and images come out of one
	 * call. Nothing is returned unless every region was burned.
	 *
	 * @param string            $bytes    The office file, after its text was replaced.
	 * @param string            $mimeType Its type (DOCX or ODT).
	 * @param list<ImageRegion> $regions  The decided regions; `page` is the image's position among the media parts.
	 * @param string            $fileName The source name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When a region cannot be burned.
	 *
	 * @return string The office file with the affected media replaced.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	public function burnOfficeMedia(string $bytes, string $mimeType, array $regions, string $fileName): string {
		return $this->burning->burnOfficeMedia(bytes: $bytes, mimeType: $mimeType, regions: $regions, fileName: $fileName);
	}//end burnOfficeMedia()

	/**
	 * Whether a type is a document whose embedded images this seam burns: DOCX, ODT or PDF.
	 *
	 * @param string $mimeType The type.
	 *
	 * @return bool True when the images inside such a file are burned.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	public function burnsEmbeddedImages(string $mimeType): bool {
		return $this->burning->burnsEmbeddedImages(mimeType: $mimeType);
	}//end burnsEmbeddedImages()

	/**
	 * Burn the regions into the images inside a document's bytes.
	 *
	 * The text path writes the `_anonymized` document first; this burns the
	 * decided image regions into that output, so text and images come out of one
	 * call. A DOCX or ODT goes through its media parts, a PDF through the image
	 * XObject of each addressed page. Nothing is returned unless every region was burned.
	 *
	 * @param string            $bytes    The document, after its text was replaced.
	 * @param string            $mimeType Its type (DOCX, ODT or PDF).
	 * @param list<ImageRegion> $regions  The decided regions.
	 * @param string            $fileName The source name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the type has no images this seam burns, or a region cannot be burned.
	 *
	 * @return string The document with the affected images replaced.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	public function burnEmbeddedImages(string $bytes, string $mimeType, array $regions, string $fileName): string {
		return $this->burning->burnEmbeddedImages(bytes: $bytes, mimeType: $mimeType, regions: $regions, fileName: $fileName);
	}//end burnEmbeddedImages()

	/**
	 * Find the regions of a file and store each as an EntityRelation with page and box.
	 *
	 * @param File $file The file.
	 *
	 * @return ImageDetection The regions, each detector's status, or why the file was not detected.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function detectImage(File $file): ImageDetection {
		$fileId = (int)$file->getId();
		$ocr = $this->ocrWordsOf(fileId: $fileId);
		$mimeType = (string)$file->getMimeType();
		$pages = $this->detection->pagesOf(file: $file, mimeType: $mimeType);
		$chunkId = $this->detectionChunkId(ocr: $ocr, pages: $pages);
		if ($chunkId === null) {
			return $this->store->recordRun(file: $file, detection: ImageDetection::notDetected(reason: self::NO_OCR));
		}

		$regions = $this->textRegions(fileId: $fileId, words: $ocr['words']);
		$target  = ['fileId' => $fileId, 'chunkId' => $chunkId, 'sourceOrganisation' => $ocr['organisation']];
		$found   = $this->runDetectors(pages: $pages, target: $target);
		$detection = new ImageDetection(detected: true, regions: array_merge($regions, $found['regions']), detectors: $found['statuses']);

		return $this->store->recordRun(file: $file, detection: $detection);
	}//end detectImage()

	/**
	 * Run every registered detector over the pages and store what each finds.
	 *
	 * @param array<string, mixed>                                                     $pages  The rendered pages.
	 * @param array{fileId: int, chunkId: int, sourceOrganisation: string|null} $target Where a found region is stored.
	 *
	 * @return array{regions: list<ImageRegion>, statuses: array<string, array<string, mixed>>} The stored regions and each detector's status.
	 */
	private function runDetectors(array $pages, array $target): array {
		$regions  = [];
		$statuses = [];
		foreach ($this->tools->detectors->all() as $name => $detector) {
			$run = $this->detection->runDetector(detector: $detector, pages: $pages);
			$statuses[$name] = $this->detectorStatus(run: $run);
			foreach ($run['regions'] as $region) {
				$regions[] = $this->store->storeDetectorRegion(region: $region, target: $target);
			}
		}

		return ['regions' => $regions, 'statuses' => $statuses];
	}//end runDetectors()

	/**
	 * The chunk a detection is stored on: the OCR chunk when it holds words, else, for a
	 * born-digital PDF with page images, the file's anchor chunk; null when neither applies.
	 *
	 * @param array{chunkId: int|null, anchorChunkId: int|null, organisation: string|null, words: list<mixed>} $ocr   The file's OCR words,
	 *                                                                                                         from ocrWordsOf().
	 * @param array{images?: array<int, string>, standalone?: string, reason?: string}                       $pages The images, from pagesOf().
	 *
	 * @return int|null
	 */
	private function detectionChunkId(array $ocr, array $pages): ?int {
		if ($ocr['chunkId'] !== null && $ocr['words'] !== []) {
			return $ocr['chunkId'];
		}

		return $this->pageImagesChunkId(anchorChunkId: $ocr['anchorChunkId'], pages: $pages);
	}//end detectionChunkId()

	/**
	 * The anchor chunk of a born-digital PDF whose page images the detectors can look at; null otherwise.
	 *
	 * Only a PDF has `images`: pagesOf() reads page images for the PDF MIME type alone.
	 *
	 * @param int|null                                                                 $anchorChunkId The file's anchor chunk.
	 * @param array{images?: array<int, string>, standalone?: string, reason?: string} $pages         The images, from pagesOf().
	 *
	 * @return int|null
	 */
	private function pageImagesChunkId(?int $anchorChunkId, array $pages): ?int {
		// A born-digital PDF has no OCR words, but its embedded images can still be looked at.
		if (($pages['images'] ?? []) === []) {
			return null;
		}

		return $anchorChunkId;
	}//end pageImagesChunkId()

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
	 * Whether detection hands a PDF's page images to the detectors.
	 *
	 * A consuming app asks this before it sends a born-digital PDF (no OCR
	 * words) to detection; on an OpenRegister without it such a PDF is never
	 * looked at, and the app should say so instead.
	 *
	 * @return bool True when a PDF's page images reach the detectors.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-born-digital-pdfs-embedded-images-reach-the-detectors-req-ais-005
	 */
	public function detectsPdfPageImages(): bool {
		return $this->tools->pdfImages !== null;
	}//end detectsPdfPageImages()

	/**
	 * Put page and box on every text finding of a file that its OCR words locate.
	 *
	 * A finding stored after the OCR words (a detection, or a finding an officer
	 * added by hand) has no box until it is located, and a scan or image is only
	 * redacted through boxes. So the anonymise path locates the findings right
	 * before it reads the decided regions. A PDF without stored OCR words is
	 * located on the text layer of its scanned pages (a page that is one image
	 * drawn over the whole page), so a scan whose OCR layer was read as text is
	 * burned too. A file with neither has no place to locate anything, so it is
	 * left as it is. No detector runs and no detection run is recorded.
	 *
	 * @param File $file The scan or image.
	 *
	 * @return int The number of findings that got a page and box.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
	 */
	public function locateTextFindings(File $file): int {
		$fileId = (int)$file->getId();
		$words = $this->ocrWordsOf(fileId: $fileId)['words'];
		if ($words === [] && $this->tools->textLayer !== null && (string)$file->getMimeType() === PdfPageImagesInterface::MIME_TYPE) {
			// A scan with an OCR text layer was read as text, so no OCR words were stored; its text layer places the words.
			$words = $this->tools->textLayer->words(bytes: (string)$file->getContent());
		}

		if ($words === []) {
			return 0;
		}

		return count($this->textRegions(fileId: $fileId, words: $words));
	}//end locateTextFindings()

	/**
	 * Map the file's detected text entities to boxes and store page and box on each relation.
	 *
	 * The n-th relation of a value (in text order) takes the n-th place the
	 * value appears among the words.
	 *
	 * @param int                                                                                  $fileId The file.
	 * @param list<array{text: string, page: int|null, box: array{x: float, y: float, w: float, h: float}}> $words  The OCR words.
	 *
	 * @return list<ImageRegion> The located regions.
	 */
	private function textRegions(int $fileId, array $words): array {
		$places = [];
		$seen = [];
		$regions = [];
		foreach ($this->records->relations->findEntitiesForFile($fileId) as $row) {
			$value = (string)($row['entity_value'] ?? '');
			$places[$value] ??= $this->tools->locator->locate(value: $value, words: $words);
			$nth = ($seen[$value] ?? 0);
			$seen[$value] = ($nth + 1);
			if (isset($places[$value][$nth]) === true) {
				$regions[] = $this->placeTextRelation(row: $row, place: $places[$value][$nth]);
			}
		}

		return $regions;
	}//end textRegions()

	/**
	 * Store page and box on a text entity's relation and return its region.
	 *
	 * @param array<string, mixed>                                                      $row   The relation row.
	 * @param array{page: int|null, box: array{x: float, y: float, w: float, h: float}} $place Where its value appears.
	 *
	 * @return ImageRegion The located region.
	 */
	private function placeTextRelation(array $row, array $place): ImageRegion {
		$relation = $this->records->relations->find((int)$row['relation_id']);
		$relation->setPage($place['page']);
		$relation->setBox($place['box']);
		$this->records->relations->update($relation);

		return new ImageRegion(
			page: $place['page'],
			box: $place['box'],
			entityType: (string)($row['entity_type'] ?? ''),
			confidence: (float)($row['confidence'] ?? 0.0),
			source: ImageRegion::SOURCE_OCR,
			relationId: (int)$row['relation_id']
		);
	}//end placeTextRelation()

	/**
	 * The file's metadata chunk id and the OCR words it carries.
	 *
	 * `anchorChunkId` is the metadata chunk, or else the file's first chunk: a
	 * born-digital PDF has text chunks but no OCR metadata chunk, and a region
	 * found in its images is stored on that chunk.
	 *
	 * @param int $fileId The file.
	 *
	 * @return array{chunkId: int|null, anchorChunkId: int|null, organisation: string|null, words: list<array{text: string, page: int|null,
	 *     box: array{x: float, y: float, w: float, h: float}}>} The chunk and words.
	 */
	private function ocrWordsOf(int $fileId): array {
		$anchor = null;
		foreach ($this->records->chunks->findBySource(sourceType: 'file', sourceId: $fileId) as $chunk) {
			if ($chunk->getChunkIndex() !== -1) {
				$anchor ??= ['chunkId' => (int)$chunk->getId(), 'organisation' => $chunk->getOrganisation()];
				continue;
			}

			return $this->metadataChunkWords(
				chunk: ['chunkId' => (int)$chunk->getId(), 'organisation' => $chunk->getOrganisation()],
				positionReference: $chunk->getPositionReference()
			);
		}

		return $this->anchorWithoutWords(anchor: $anchor);
	}//end ocrWordsOf()

	/**
	 * A file without an OCR metadata chunk: no words, anchored on its first chunk if it has one.
	 *
	 * @param array{chunkId: int, organisation: string|null}|null $anchor The file's first chunk.
	 *
	 * @return array{chunkId: null, anchorChunkId: int|null, organisation: string|null, words: array{}} The anchor.
	 */
	private function anchorWithoutWords(?array $anchor): array {
		return [
			'chunkId' => null,
			'anchorChunkId' => ($anchor['chunkId'] ?? null),
			'organisation' => ($anchor['organisation'] ?? null),
			'words' => [],
		];
	}//end anchorWithoutWords()

	/**
	 * The chunk id, organisation and OCR words of a file's metadata chunk.
	 *
	 * Takes the chunk's values, not the chunk: lib/Service does not name the Files entity class (H15).
	 *
	 * @param array{chunkId: int, organisation: string|null} $chunk             The metadata chunk's id (index -1) and
	 *                                                                         organisation.
	 * @param mixed                                          $positionReference The chunk's position reference, where the
	 *                                                                         OCR words are kept.
	 *
	 * @return array{chunkId: int, anchorChunkId: int, organisation: string|null, words: list<array{text: string, page: int|null,
	 *     box: array{x: float, y: float, w: float, h: float}}>} The chunk and words.
	 */
	private function metadataChunkWords(array $chunk, mixed $positionReference): array {
		$words = null;
		if (is_array($positionReference) === true) {
			$words = ($positionReference['ocrWords'] ?? null);
		}

		if (is_array($words) === false) {
			$words = [];
		}

		return [
			'chunkId' => $chunk['chunkId'],
			'anchorChunkId' => $chunk['chunkId'],
			'organisation' => $chunk['organisation'],
			'words' => OcrWords::normalise(words: $words),
		];
	}//end metadataChunkWords()

}//end class
