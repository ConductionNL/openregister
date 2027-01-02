<?php

/**
 * Reads a file's OCR words and its decided regions from the stored chunks and relations.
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

use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use OCP\Files\File;
use Throwable;


/**
 * Reads what is stored for a file: the OCR words of its metadata chunk, and the regions its relations decide.
 *
 * Split out of ImageRedactionService so that class stays under the coupling bound.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class StoredRegionReader {

	/**
	 * Constructor.
	 *
	 * @param ImageRedactionRecords  $records   The chunks, relations and entities.
	 * @param PdfTextLayerWords|null $textLayer Reads the words of a scanned PDF's text layer, when there is a reader.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		private readonly ImageRedactionRecords $records,
		private readonly ?PdfTextLayerWords $textLayer=null,
	) {
	}//end __construct()

	/**
	 * The words a file's findings are located by: its stored OCR words, else the text layer of a scanned PDF.
	 *
	 * A scan with an OCR text layer was read as text, so no OCR words were stored; its text layer places the words.
	 *
	 * @param File $file The scan or image.
	 *
	 * @return list<array{text: string, page: int|null, box: array{x: float, y: float, w: float, h: float}}> The words, empty when there are none.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
	 */
	public function locatingWords(File $file): array {
		$words = $this->ocrWordsOf(fileId: (int)$file->getId())['words'];
		if ($words === [] && $this->textLayer !== null && (string)$file->getMimeType() === PdfPageImagesInterface::MIME_TYPE) {
			$words = $this->textLayer->words(bytes: (string)$file->getContent());
		}

		return $words;
	}//end locatingWords()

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
		foreach ($this->records->relations->findByFileId((int)$file->getId()) as $relation) {
			$box = $relation->getBox();
			if (is_array($box) === false || $relation->getSkipAnonymization() === true) {
				continue;
			}

			$regions[] = $this->decidedRegion(relation: $relation, box: $box);
		}

		return $regions;
	}//end decidedRegions()

	/**
	 * The region a stored relation with a box decides.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 * @param array<string, mixed> $box      Its box.
	 *
	 * @return ImageRegion The region.
	 */
	private function decidedRegion(EntityRelationInterface $relation, array $box): ImageRegion {
		return new ImageRegion(
			page: $relation->getPage(),
			box: OcrWords::box(value: $box, label: 'relation.box'),
			entityType: $this->entityTypeOf(relation: $relation),
			finding: new RegionFinding(
				confidence: (float)$relation->getConfidence(),
				source: (string)$relation->getDetectionMethod(),
				relationId: $relation->getId()
			)
		);
	}//end decidedRegion()

	/**
	 * The entity type of a stored relation.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 *
	 * @return string The type, or '' when the entity is gone.
	 */
	private function entityTypeOf(EntityRelationInterface $relation): string {
		try {
			return (string)$this->records->entities->find((int)$relation->getEntityId())->getType();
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
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function ocrWordsOf(int $fileId): array {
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
