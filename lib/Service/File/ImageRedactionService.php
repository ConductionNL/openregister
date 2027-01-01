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

use OCA\OpenRegister\Db\EntityRelation;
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
	 * Reads the file's OCR words and its decided regions.
	 *
	 * @var StoredRegionReader
	 */
	private readonly StoredRegionReader $reader;

	/**
	 * Runs the detectors over the file's images and stores what they find.
	 *
	 * @var DetectorPass
	 */
	private readonly DetectorPass $pass;

	/**
	 * Records each detection run.
	 *
	 * @var DetectionRunLog
	 */
	private readonly DetectionRunLog $runLog;

	/**
	 * Burns decided regions and writes the anonymised sibling.
	 *
	 * @var ImageBurns
	 */
	private readonly ImageBurns $burns;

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
		$this->reader = new StoredRegionReader(records: $records, textLayer: $tools->textLayer);
		$this->pass   = new DetectorPass(
			tools: $tools,
			store: new DetectorRegionStore(records: $records, newRelation: static fn (): EntityRelation => new EntityRelation())
		);
		$this->runLog = new DetectionRunLog(records: $records);
		$this->burns  = new ImageBurns(tools: $tools);
	}//end __construct()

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
		$ocr = $this->reader->ocrWordsOf(fileId: $fileId);
		$mimeType = (string)$file->getMimeType();
		$pages = $this->pass->pagesOf(file: $file, mimeType: $mimeType);
		$chunkId = $this->detectionChunkId(ocr: $ocr, pages: $pages);
		if ($chunkId === null) {
			return $this->runLog->recordRun(file: $file, detection: ImageDetection::notDetected(reason: self::NO_OCR));
		}

		$regions = $this->textRegions(fileId: $fileId, words: $ocr['words']);
		$target  = ['fileId' => $fileId, 'chunkId' => $chunkId, 'sourceOrganisation' => $ocr['organisation']];
		$found   = $this->pass->runDetectors(pages: $pages, target: $target);
		$detection = new ImageDetection(detected: true, regions: array_merge($regions, $found['regions']), detectors: $found['statuses']);

		return $this->runLog->recordRun(file: $file, detection: $detection);
	}//end detectImage()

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
		$words = $this->reader->locatingWords(file: $file);
		if ($words === []) {
			return 0;
		}

		return count($this->textRegions(fileId: (int)$file->getId(), words: $words));
	}//end locateTextFindings()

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
		return $this->reader->decidedRegions(file: $file);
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
		return $this->burns->redactImage(file: $file, regions: $regions);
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
		return $this->burns->burnOfficeMedia(
			document: new EmbeddedImageDocument(bytes: $bytes, mimeType: $mimeType, fileName: $fileName),
			regions: $regions
		);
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
		return $this->burns->burnsEmbeddedImages(mimeType: $mimeType);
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
		return $this->burns->burnEmbeddedImages(
			document: new EmbeddedImageDocument(bytes: $bytes, mimeType: $mimeType, fileName: $fileName),
			regions: $regions
		);
	}//end burnEmbeddedImages()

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

}//end class
