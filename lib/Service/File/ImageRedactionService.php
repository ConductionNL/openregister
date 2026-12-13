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

use OCA\OpenRegister\Kernel\Contracts\Core\ImageBurnerInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use DateTime;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCP\Files\File;
use Symfony\Component\Uid\Uuid;
use Throwable;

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
	 * Constructor.
	 *
	 * @param ChunkSourceReaderInterface    $chunks    The file's chunks, where the OCR words are kept.
	 * @param EntityRelationMapperInterface $relations The entity relations.
	 * @param GdprEntityMapperInterface     $entities  The entities.
	 * @param ImageRegionDetectorRegistry $detectors The registered detectors.
	 * @param OcrWordLocator              $locator   Finds values among OCR words.
	 * @param ImageBurnerInterface        $burner    Burns regions into pixels.
	 * @param AnonymisationLogMapper|null $runs      Where detection runs are recorded; none records nothing.
	 * @param OfficeMediaBurner|null      $media     Burns regions into the images of DOCX and ODT files.
	 * @param EntityOrganisationResolverInterface|null $entityOrganisation The organisation a new entity belongs to.
	 * @param PdfPageImagesInterface|null $pdfImages Reads the page images of a PDF for the detectors; none hands them no PDF.
	 * @param PdfTextLayerWords|null      $textLayer Places a scanned PDF's text-layer words on its page image; none locates nothing without OCR words.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Nextcloud DI requires constructor injection
	 */
	public function __construct(
		private readonly ChunkSourceReaderInterface $chunks,
		private readonly EntityRelationMapperInterface $relations,
		private readonly GdprEntityMapperInterface $entities,
		private readonly ImageRegionDetectorRegistry $detectors,
		private readonly OcrWordLocator $locator,
		private readonly ImageBurnerInterface $burner,
		private readonly ?AnonymisationLogMapper $runs = null,
		private readonly ?OfficeMediaBurner $media = null,
		private readonly ?EntityOrganisationResolverInterface $entityOrganisation = null,
		private readonly ?PdfPageImagesInterface $pdfImages = null,
		private readonly ?PdfTextLayerWords $textLayer = null,
	) {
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
		$ocr = $this->ocrWordsOf(fileId: $fileId);
		$mimeType = (string)$file->getMimeType();
		$pages = $this->pagesOf(file: $file, mimeType: $mimeType);
		$chunkId = $this->detectionChunkId(ocr: $ocr, mimeType: $mimeType, pages: $pages);
		if ($chunkId === null) {
			return $this->recordRun(file: $file, detection: ImageDetection::notDetected(reason: self::NO_OCR));
		}

		$located = $this->textRegions(fileId: $fileId, words: $ocr['words']);
		$found   = $this->runDetectors(pages: $pages, target: ['fileId' => $fileId, 'chunkId' => $chunkId, 'organisation' => $ocr['organisation']]);
		$regions = array_merge($located, $found['regions']);

		return $this->recordRun(file: $file, detection: new ImageDetection(detected: true, regions: $regions, detectors: $found['statuses']));
	}//end detectImage()

	/**
	 * Run every detector over the file's images and store the regions each found.
	 *
	 * @param array<string, mixed>                                            $pages  The rendered pages.
	 * @param array{fileId: int, chunkId: int, organisation: string|null} $target The file, its anchor chunk and its chunks' organisation.
	 *
	 * @return array{regions: list<ImageRegion>, statuses: array<string, mixed>} The stored regions and each detector's status.
	 */
	private function runDetectors(array $pages, array $target): array {
		$regions  = [];
		$statuses = [];
		foreach ($this->detectors->all() as $name => $detector) {
			$run = $this->runDetector(detector: $detector, pages: $pages);
			$statuses[$name] = $this->detectorStatus(run: $run);
			array_push($regions, ...$this->storeDetectorRegions(found: $run['regions'], target: $target));
		}

		return ['regions' => $regions, 'statuses' => $statuses];
	}//end runDetectors()

	/**
	 * Store every region one detector found on the file, each as its relation.
	 *
	 * @param list<ImageRegion>                                               $found  The detector's regions.
	 * @param array{fileId: int, chunkId: int, organisation: string|null} $target The file, its anchor chunk and its chunks' organisation.
	 *
	 * @return list<ImageRegion> The regions with their relations.
	 */
	private function storeDetectorRegions(array $found, array $target): array {
		$stored = [];
		foreach ($found as $region) {
			$stored[] = $this->storeDetectorRegion(
				region: $region,
				fileId: $target['fileId'],
				chunkId: $target['chunkId'],
				organisation: $this->regionOrganisation(sourceOrganisation: $target['organisation'])
			);
		}

		return $stored;
	}//end storeDetectorRegions()

	/**
	 * The chunk a detection is stored on: the OCR chunk when it holds words, else, for a
	 * born-digital PDF with page images, the file's anchor chunk; null when neither applies.
	 *
	 * @param array{chunkId: int|null, anchorChunkId: int|null, organisation: string|null, words: list<mixed>} $ocr      The file's OCR words, from ocrWordsOf().
	 * @param string                                                                                         $mimeType The file's MIME type.
	 * @param array{images?: array<int, string>, standalone?: string, reason?: string}                       $pages    The images, from pagesOf().
	 *
	 * @return int|null
	 */
	private function detectionChunkId(array $ocr, string $mimeType, array $pages): ?int {
		if ($ocr['chunkId'] !== null && $ocr['words'] !== []) {
			return $ocr['chunkId'];
		}

		return $this->pageImagesChunkId(anchorChunkId: $ocr['anchorChunkId'], mimeType: $mimeType, pages: $pages);
	}//end detectionChunkId()

	/**
	 * The anchor chunk of a born-digital PDF whose page images the detectors can look at; null otherwise.
	 *
	 * @param int|null                                                                 $anchorChunkId The file's anchor chunk.
	 * @param string                                                                   $mimeType      The file's MIME type.
	 * @param array{images?: array<int, string>, standalone?: string, reason?: string} $pages         The images, from pagesOf().
	 *
	 * @return int|null
	 */
	private function pageImagesChunkId(?int $anchorChunkId, string $mimeType, array $pages): ?int {
		// A born-digital PDF has no OCR words, but its embedded images can still be looked at.
		if ($mimeType !== PdfPageImagesInterface::MIME_TYPE || ($pages['images'] ?? []) === []) {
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
	 * The organisation a detector's new entity belongs to: the resolver's answer, else the chunks' own.
	 *
	 * @param string|null $sourceOrganisation The organisation of the file's chunks.
	 *
	 * @return string|null
	 */
	private function regionOrganisation(?string $sourceOrganisation): ?string {
		return $this->entityOrganisation?->forSource(sourceOrganisation: $sourceOrganisation) ?? $sourceOrganisation;
	}//end regionOrganisation()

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
		return $this->pdfImages !== null;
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
		if ($words === [] && $this->textLayer !== null && (string)$file->getMimeType() === PdfPageImagesInterface::MIME_TYPE) {
			// A scan with an OCR text layer was read as text, so no OCR words were stored; its text layer places the words.
			$words = $this->textLayer->words(bytes: (string)$file->getContent());
		}

		if ($words === []) {
			return 0;
		}

		return count($this->textRegions(fileId: $fileId, words: $words));
	}//end locateTextFindings()

	/**
	 * Record a detection run on the anonymisation log.
	 *
	 * The row's steps carry `image-detection` with every detector's status and
	 * `objectDetection`, so a run where no detector looked at the image reads as
	 * `not-run`, never as clean. A file that could not be detected is a failed run
	 * with the reason.
	 *
	 * @param File           $file      The file that was detected.
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return ImageDetection The same outcome.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	private function recordRun(File $file, ImageDetection $detection): ImageDetection {
		if ($this->runs === null) {
			return $detection;
		}

		$this->runs->insert(entity: $this->newRunLog(file: $file, detection: $detection));

		return $detection;
	}//end recordRun()

	/**
	 * A new, unsaved run log for one detection outcome.
	 *
	 * @param File           $file      The file that was detected.
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return AnonymisationLog The log.
	 */
	private function newRunLog(File $file, ImageDetection $detection): AnonymisationLog {
		$run = new AnonymisationLog();
		$run->setFileId((int)$file->getId());
		$run->setMimeType((string)$file->getMimeType());
		$run->setEngine('ImageDetection');
		$run->setStatus(AnonymisationLog::STATUS_SUCCESS);
		$run->setReplacements(0);
		if ($detection->detected === false) {
			$run->setStatus(AnonymisationLog::STATUS_FAILURE);
			$run->setReason($detection->reason);
		}

		$run->setSteps((string)json_encode(['image-detection' => $this->detectionStep(detection: $detection)]));
		$run->setCreated(new DateTime());

		return $run;
	}//end newRunLog()

	/**
	 * The `image-detection` step a run log records for one outcome.
	 *
	 * @param ImageDetection $detection The outcome.
	 *
	 * @return array<string, mixed> The step.
	 */
	private function detectionStep(ImageDetection $detection): array {
		$outcome = $detection->toArray();
		$ran     = 'ran';
		if ($detection->detected === false) {
			$ran = 'skipped';
		}

		return [
			'outcome' => $ran,
			'objectDetection' => $outcome['objectDetection'],
			'objectDetectionReason' => $outcome['objectDetectionReason'],
			'detectors' => $outcome['detectors'],
			'checkedClasses' => $outcome['checkedClasses'],
			'regions' => count($outcome['regions']),
		];
	}//end detectionStep()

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
		$regions = [];
		foreach ($this->relations->findByFileId((int)$file->getId()) as $relation) {
			if (is_array($relation->getBox()) === false || $relation->getSkipAnonymization() === true) {
				continue;
			}

			$regions[] = $this->relationRegion(relation: $relation);
		}

		return $regions;
	}//end decidedRegions()

	/**
	 * The region a decided relation with a box stands for.
	 *
	 * @param EntityRelation $relation The relation; its box is an array.
	 *
	 * @return ImageRegion The region.
	 */
	private function relationRegion(EntityRelation $relation): ImageRegion {
		return new ImageRegion(
			page: $relation->getPage(),
			box: OcrWords::box(value: $relation->getBox(), label: 'relation.box'),
			entityType: $this->entityTypeOf(relation: $relation),
			confidence: (float)$relation->getConfidence(),
			source: (string)$relation->getDetectionMethod(),
			relationId: $relation->getId()
		);
	}//end relationRegion()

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
		$mimeType = (string)$file->getMimeType();
		if ($this->burnsEmbeddedImages(mimeType: $mimeType) === true) {
			$burned = $this->burnEmbeddedImages(bytes: (string)$file->getContent(), mimeType: $mimeType, regions: $regions, fileName: $file->getName());
			return $this->writeSibling(file: $file, bytes: $burned);
		}

		if (in_array($mimeType, self::STANDALONE_TYPES, true) === false) {
			throw new ImageRegionNotBurnableException(
				fileName: $file->getName(),
				reason: sprintf('burning image content inside %s files is not supported yet.', $mimeType)
			);
		}

		$burned = $this->burner->burn(bytes: (string)$file->getContent(), mimeType: $mimeType, regions: $regions, fileName: $file->getName());

		return $this->writeSibling(file: $file, bytes: $burned);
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
		return $this->mediaBurner()->burn(bytes: $bytes, mimeType: $mimeType, regions: $regions, fileName: $fileName);
	}//end burnOfficeMedia()

	/**
	 * The media burner: the injected one, else the default over this service's image burner.
	 *
	 * @return OfficeMediaBurner
	 */
	private function mediaBurner(): OfficeMediaBurner {
		return ($this->media ?? new OfficeMediaBurner(burner: $this->burner));
	}//end mediaBurner()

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
		return $this->mediaBurner()->handles(mimeType: $mimeType) === true || $mimeType === ImageBurnerInterface::PDF_TYPE;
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
		if ($mimeType === ImageBurnerInterface::PDF_TYPE) {
			return $this->burner->burnPdfPages(bytes: $bytes, regions: $regions, fileName: $fileName);
		}

		if ($this->mediaBurner()->handles(mimeType: $mimeType) === false) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: sprintf('%s files hold no images this seam burns.', $mimeType));
		}

		return $this->burnOfficeMedia(bytes: $bytes, mimeType: $mimeType, regions: $regions, fileName: $fileName);
	}//end burnEmbeddedImages()

	/**
	 * Write the `_anonymized` sibling, overwriting an earlier one.
	 *
	 * @param File   $file  The source file.
	 * @param string $bytes The redacted content.
	 *
	 * @return File The sibling.
	 */
	private function writeSibling(File $file, string $bytes): File {
		$burned = $bytes;

		$parent = $file->getParent();
		$name = $this->anonymizedName(name: $file->getName());
		if ($parent->nodeExists($name) === true) {
			$existing = $parent->get($name);
			if ($existing instanceof File) {
				$existing->putContent($burned);
				return $existing;
			}
		}

		return $parent->newFile($name, $burned);
	}//end writeSibling()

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
		foreach ($this->relations->findEntitiesForFile($fileId) as $row) {
			$value = (string)($row['entity_value'] ?? '');
			if (isset($places[$value]) === false) {
				$places[$value] = $this->locator->locate(value: $value, words: $words);
			}

			$nth = ($seen[$value] ?? 0);
			$seen[$value] = ($nth + 1);
			if (isset($places[$value][$nth]) === false) {
				continue;
			}

			$regions[] = $this->placeRelation(row: $row, place: $places[$value][$nth]);
		}

		return $regions;
	}//end textRegions()

	/**
	 * Record where an entity's text was found on its relation, and the region that marks it.
	 *
	 * @param array<string, mixed>                                                          $row   The entity row of the file.
	 * @param array{page: int|null, box: array{x: float, y: float, w: float, h: float}} $place The place found.
	 *
	 * @return ImageRegion The located region.
	 */
	private function placeRelation(array $row, array $place): ImageRegion {
		$relation = $this->relations->find((int)$row['relation_id']);
		$relation->setPage($place['page']);
		$relation->setBox($place['box']);
		$this->relations->update($relation);

		return new ImageRegion(
			page: $place['page'],
			box: $place['box'],
			entityType: (string)($row['entity_type'] ?? ''),
			confidence: (float)($row['confidence'] ?? 0.0),
			source: ImageRegion::SOURCE_OCR,
			relationId: (int)$row['relation_id']
		);
	}//end placeRelation()

	/**
	 * The images a detector looks at: a standalone image as itself, a PDF's page images by page.
	 *
	 * @param File   $file     The file.
	 * @param string $mimeType Its MIME type.
	 *
	 * @return array{images?: array<int, string>, standalone?: string, reason?: string} The images, or why there are none.
	 */
	private function pagesOf(File $file, string $mimeType): array {
		if (in_array($mimeType, self::STANDALONE_TYPES, true) === true) {
			return ['standalone' => (string)$file->getContent()];
		}

		if ($mimeType !== PdfPageImagesInterface::MIME_TYPE || $this->pdfImages === null) {
			return ['reason' => sprintf('page images of %s files are not handed to detectors yet', $mimeType)];
		}

		return $this->pdfPagesOf(file: $file, pdfImages: $this->pdfImages);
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
	private function sharedClasses(?array $known, ?array $offered): ?array {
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
		// Classes checked on every page: the intersection; unknown as soon as one page does not say.
		$classes = null;
		$classesKnown = true;
		foreach ($images as $page => $bytes) {
			$onPage       = $this->pageNumber(page: $page);
			$answer       = $detector->detect(imageBytes: $bytes, page: $onPage);
			$offered      = ($answer['detector']['classes'] ?? null);
			$classesKnown = ($classesKnown === true && $offered !== null);
			$classes      = $this->sharedClasses(known: $classes, offered: $offered);
			array_push($regions, ...$this->answerRegions(answer: $answer, onPage: $onPage));
		}

		if ($classesKnown === false) {
			$classes = null;
		}

		return ['regions' => $regions, 'classes' => $classes];
	}//end detectPages()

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
			$found[] = $this->placedOn(region: ImageRegion::fromDetector(region: $region, source: $source), onPage: $onPage);
		}

		return $found;
	}//end answerRegions()

	/**
	 * A detector region placed on its page; unchanged for a standalone image.
	 *
	 * @param ImageRegion $region The region.
	 * @param int|null    $onPage The page, null for a standalone image.
	 *
	 * @return ImageRegion The placed region.
	 */
	private function placedOn(ImageRegion $region, ?int $onPage): ImageRegion {
		if ($onPage === null) {
			return $region;
		}

		return new ImageRegion(
			page: $onPage,
			box: $region->box,
			entityType: $region->entityType,
			confidence: $region->confidence,
			source: $region->source
		);
	}//end placedOn()

	/**
	 * Store a detector's region as an EntityRelation, once per file.
	 *
	 * @param ImageRegion $region  The region.
	 * @param int         $fileId  The file.
	 * @param int         $chunkId The file's metadata chunk, which holds its OCR words.
	 * @param string|null $organisation The organisation of the file's chunks; the entity belongs to it.
	 *
	 * @return ImageRegion The region with its relation.
	 */
	private function storeDetectorRegion(ImageRegion $region, int $fileId, int $chunkId, ?string $organisation=null): ImageRegion {
		$entity = $this->regionEntity(region: $region, organisation: $organisation);
		$existingId = $this->fileRelationId(entityId: (int)$entity->getId(), fileId: $fileId);
		if ($existingId !== null) {
			return $region->withRelation(relationId: $existingId);
		}

		$relation = $this->newDetectorRelation(region: $region, entityId: (int)$entity->getId());
		$relation->setChunkId($chunkId);
		$relation->setFileId($fileId);
		$stored = $this->relations->insert($relation);

		return $region->withRelation(relationId: (int)$stored->getId());
	}//end storeDetectorRegion()

	/**
	 * The id of the entity's relation on this file, if it has one.
	 *
	 * @param int $entityId The entity.
	 * @param int $fileId   The file.
	 *
	 * @return int|null The relation id.
	 */
	private function fileRelationId(int $entityId, int $fileId): ?int {
		foreach ($this->relations->findByEntityId($entityId) as $existing) {
			if ($existing->getFileId() === $fileId) {
				return (int)$existing->getId();
			}
		}

		return null;
	}//end fileRelationId()

	/**
	 * A new, unsaved relation for a detector region; the caller sets its file and chunk.
	 *
	 * @param ImageRegion $region   The region.
	 * @param int         $entityId The entity it stands for.
	 *
	 * @return EntityRelation The relation.
	 */
	private function newDetectorRelation(ImageRegion $region, int $entityId): EntityRelation {
		$relation = new EntityRelation();
		$relation->setEntityId($entityId);
		$relation->setPositionStart(0);
		$relation->setPositionEnd(0);
		$relation->setConfidence($region->confidence);
		$relation->setDetectionMethod(mb_substr($region->source, 0, 50));
		$relation->setPage($region->page);
		$relation->setBox($region->box);
		$relation->setCreatedAt(new DateTime());

		return $relation;
	}//end newDetectorRelation()

	/**
	 * The entity a detector region stands for: its type at its place.
	 *
	 * @param ImageRegion $region       The region.
	 * @param string|null $organisation The organisation the file belongs to; looked up and stamped within it.
	 *
	 * @return GdprEntity The entity.
	 *
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	private function regionEntity(ImageRegion $region, ?string $organisation=null): GdprEntity {
		$value    = $this->regionValue(region: $region);
		$existing = $this->entities->findOneInOrganisation($value, $region->entityType, $organisation);
		if ($existing !== null) {
			return $existing;
		}

		return $this->entities->insert($this->newRegionEntity(region: $region, value: $value, organisation: $organisation));
	}//end regionEntity()

	/**
	 * The value that names a region's entity: its type at its place.
	 *
	 * @param ImageRegion $region The region.
	 *
	 * @return string The value.
	 */
	private function regionValue(ImageRegion $region): string {
		return sprintf(
			'%s region p%d %.4F,%.4F,%.4F,%.4F',
			$region->entityType,
			($region->page ?? 1),
			$region->box['x'],
			$region->box['y'],
			$region->box['w'],
			$region->box['h']
		);
	}//end regionValue()

	/**
	 * A new, unsaved entity for a region.
	 *
	 * @param ImageRegion $region       The region.
	 * @param string      $value        Its value.
	 * @param string|null $organisation The organisation it belongs to.
	 *
	 * @return GdprEntity The entity.
	 */
	private function newRegionEntity(ImageRegion $region, string $value, ?string $organisation): GdprEntity {
		$entity = new GdprEntity();
		$entity->setUuid((string)Uuid::v4());
		$entity->setOrganisation($organisation);
		$entity->setType($region->entityType);
		$entity->setValue($value);
		$entity->setCategory(EntityCategory::forType(type: $region->entityType));
		$entity->setDetectedAt(new DateTime());
		$entity->setUpdatedAt(new DateTime());

		return $entity;
	}//end newRegionEntity()

	/**
	 * The entity type of a stored relation.
	 *
	 * @param EntityRelation $relation The relation.
	 *
	 * @return string The type, or '' when the entity is gone.
	 */
	private function entityTypeOf(EntityRelation $relation): string {
		try {
			return (string)$this->entities->find((int)$relation->getEntityId())->getType();
		} catch (Throwable $e) {
			return '';
		}
	}//end entityTypeOf()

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
		foreach ($this->chunks->findBySource(sourceType: 'file', sourceId: $fileId) as $chunk) {
			if ($chunk->getChunkIndex() !== -1) {
				$anchor ??= ['chunkId' => (int)$chunk->getId(), 'organisation' => $chunk->getOrganisation()];
				continue;
			}

			return $this->metadataChunkWords(chunk: $chunk);
		}

		return [
			'chunkId' => null,
			'anchorChunkId' => ($anchor['chunkId'] ?? null),
			'organisation' => ($anchor['organisation'] ?? null),
			'words' => [],
		];
	}//end ocrWordsOf()

	/**
	 * The chunk id, organisation and OCR words of a file's metadata chunk.
	 *
	 * @param Chunk $chunk The metadata chunk (index -1).
	 *
	 * @return array{chunkId: int, anchorChunkId: int, organisation: string|null, words: list<array{text: string, page: int|null,
	 *     box: array{x: float, y: float, w: float, h: float}}>} The chunk and words.
	 */
	private function metadataChunkWords(Chunk $chunk): array {
		$words = ($chunk->getPositionReference()['ocrWords'] ?? null);
		if (is_array($words) === false) {
			$words = [];
		}

		return [
			'chunkId' => (int)$chunk->getId(),
			'anchorChunkId' => (int)$chunk->getId(),
			'organisation' => $chunk->getOrganisation(),
			'words' => OcrWords::normalise(words: $words),
		];
	}//end metadataChunkWords()

	/**
	 * `<name>_anonymized.<ext>`, the name the text path writes.
	 *
	 * @param string $name The file name.
	 *
	 * @return string The output name.
	 */
	private function anonymizedName(string $name): string {
		$extension = pathinfo($name, PATHINFO_EXTENSION);
		$out = pathinfo($name, PATHINFO_FILENAME) . '_anonymized';
		if ($extension !== '') {
			$out .= '.' . $extension;
		}

		return $out;
	}//end anonymizedName()
}//end class
