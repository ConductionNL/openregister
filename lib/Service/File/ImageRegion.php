<?php

/**
 * One region of an image that holds something to redact.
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
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use InvalidArgumentException;

/**
 * A page (null for a standalone image), a box normalised to 0..1, what it
 * holds, how sure the finder was and which finder it was.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */
final class ImageRegion {

	/**
	 * The source of a region located through OCR word boxes.
	 */
	public const SOURCE_OCR = 'ocr-text';

	/**
	 * How sure the finder was, 0..1.
	 *
	 * @var float
	 */
	public readonly float $confidence;

	/**
	 * `ocr-text`, or the detector name and version.
	 *
	 * @var string
	 */
	public readonly string $source;

	/**
	 * The stored EntityRelation, once stored.
	 *
	 * @var int|null
	 */
	public readonly ?int $relationId;

	/**
	 * Constructor.
	 *
	 * @param int|null                                      $page       The page, null for a standalone image.
	 * @param array{x: float, y: float, w: float, h: float} $box        The box, each value 0..1.
	 * @param string                                        $entityType What the region holds (PERSON, SIGNATURE, ...).
	 * @param RegionFinding                                 $finding    What the finder answered: confidence, source and relation.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function __construct(
		public readonly ?int $page,
		public readonly array $box,
		public readonly string $entityType,
		RegionFinding $finding,
	) {
		$this->confidence = $finding->confidence;
		$this->source = $finding->source;
		$this->relationId = $finding->relationId;
	}//end __construct()

	/**
	 * Build a region from a detector's answer, refusing a malformed one.
	 *
	 * @param mixed  $region The detector's region.
	 * @param string $source The detector name and version.
	 *
	 * @return self The region.
	 *
	 * @throws InvalidArgumentException When the region is malformed.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-region-detectors-plug-into-the-seam-and-an-absent-one-is-never-read-as-run-req-ais-002
	 */
	public static function fromDetector(mixed $region, string $source): self {
		if (is_array($region) === false) {
			throw new InvalidArgumentException('A region must be an object.');
		}

		$page = self::pageOf(region: $region);
		$type = self::entityTypeOf(region: $region);

		return new self(
			page: $page,
			box: OcrWords::box(value: ($region['box'] ?? null), label: 'region.box'),
			entityType: $type,
			finding: new RegionFinding(confidence: self::confidenceOf(value: ($region['confidence'] ?? null)), source: $source)
		);
	}//end fromDetector()

	/**
	 * The region's page: null for the whole document, else a whole number from 1.
	 *
	 * @param array<string, mixed> $region The detector's region.
	 *
	 * @return int|null The page.
	 *
	 * @throws InvalidArgumentException When the page is neither null nor a whole number from 1.
	 */
	private static function pageOf(array $region): ?int {
		$page = ($region['page'] ?? null);
		if ($page !== null && (is_int($page) === false || $page < 1)) {
			throw new InvalidArgumentException('A region page must be null or a whole number from 1.');
		}

		return $page;
	}//end pageOf()

	/**
	 * The region's entity type, trimmed and in upper case.
	 *
	 * @param array<string, mixed> $region The detector's region.
	 *
	 * @return string The entity type.
	 *
	 * @throws InvalidArgumentException When the region has no entity type.
	 */
	private static function entityTypeOf(array $region): string {
		$type = ($region['entityType'] ?? null);
		if (is_string($type) === false || trim($type) === '') {
			throw new InvalidArgumentException('A region needs an entityType.');
		}

		return strtoupper(trim($type));
	}//end entityTypeOf()

	/**
	 * A detector's confidence, checked: a number from 0 to 1.
	 *
	 * @param mixed $value The confidence as answered.
	 *
	 * @return float
	 *
	 * @throws InvalidArgumentException When it is not a number from 0 to 1.
	 */
	private static function confidenceOf(mixed $value): float {
		if ((is_int($value) === false && is_float($value) === false) || $value < 0 || $value > 1) {
			throw new InvalidArgumentException('A region confidence must be a number from 0 to 1.');
		}

		return (float)$value;
	}//end confidenceOf()

	/**
	 * The same region, now stored as the given relation.
	 *
	 * @param int $relationId The relation id.
	 *
	 * @return self The region.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function withRelation(int $relationId): self {
		return new self(
			page: $this->page,
			box: $this->box,
			entityType: $this->entityType,
			finding: new RegionFinding(confidence: $this->confidence, source: $this->source, relationId: $relationId)
		);
	}//end withRelation()

	/**
	 * The region as an array.
	 *
	 * @return array{page: int|null, box: array{x: float, y: float, w: float, h: float}, entityType: string,
	 *     confidence: float, source: string, relationId: int|null} The region.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function toArray(): array {
		return [
			'page' => $this->page,
			'box' => $this->box,
			'entityType' => $this->entityType,
			'confidence' => $this->confidence,
			'source' => $this->source,
			'relationId' => $this->relationId,
		];
	}//end toArray()
}//end class
