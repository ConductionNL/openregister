<?php

/**
 * Unit tests for ObjectChunkUuidPlan: the backfill of an object chunk's uuid.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

use OCA\OpenRegister\Files\Db\ObjectChunkUuidPlan;
use PHPUnit\Framework\TestCase;

/**
 * Which object chunks are stamped with their object's uuid, and which are dropped and extracted again.
 */
class ObjectChunkUuidPlanTest extends TestCase {

	private static function metadata(int $sourceId, mixed $uuid): array {
		return ['source_id' => (string) $sourceId, 'text_content' => json_encode(['owner' => 'noor', 'file_metadata' => ['uuid' => $uuid, 'schema_id' => 3]])];
	}

	public function testAnIdWhoseMetadataNamesOneUuidIsStampedWithIt(): void {
		$plan = new ObjectChunkUuidPlan(
			metadataRows: [self::metadata(7, 'u-7'), self::metadata(7, 'u-7'), self::metadata(9, 'u-9')],
			sourceIds: ['7', 9]
		);

		$this->assertSame([7 => 'u-7', 9 => 'u-9'], $plan->stamps);
		$this->assertSame([], $plan->drops);
	}

	public function testAnIdSharedByTwoObjectsIsDropped(): void {
		$plan = new ObjectChunkUuidPlan(metadataRows: [self::metadata(7, 'u-a'), self::metadata(7, 'u-b')], sourceIds: [7]);

		$this->assertSame([], $plan->stamps);
		$this->assertSame([7], $plan->drops);
	}

	public function testAnIdWithoutAReadableUuidIsDropped(): void {
		$plan = new ObjectChunkUuidPlan(
			metadataRows: [
				self::metadata(1, null),
				self::metadata(2, ''),
				['source_id' => 3, 'text_content' => 'metadata_encoding_failed'],
				['source_id' => 4, 'text_content' => json_encode(['file_metadata' => 'not-a-map'])],
				self::metadata(5, 'u-5'),
				self::metadata(5, null),
			],
			sourceIds: [1, 2, 3, 4, 5, 6]
		);

		$this->assertSame([], $plan->stamps);
		$this->assertSame([1, 2, 3, 4, 5, 6], $plan->drops);
	}

	public function testOnlyTheIdsStillWithoutAUuidArePlanned(): void {
		$plan = new ObjectChunkUuidPlan(metadataRows: [self::metadata(7, 'u-7'), self::metadata(8, 'u-8')], sourceIds: [8]);

		$this->assertSame([8 => 'u-8'], $plan->stamps);
		$this->assertSame([], $plan->drops);
	}
}
