<?php

/**
 * Unit tests for SourceText::chunkSource(): an object's chunk source carries the object's uuid.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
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

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Files\Service\TextExtraction\SourceText;
use PHPUnit\Framework\TestCase;

final class SourceTextChunkSourceTest extends TestCase {

	private static function text(string $type, mixed $metadata): SourceText {
		return new SourceText(
			payload: ['source_type' => $type, 'source_id' => 7, 'owner' => 'noor', 'organisation' => 'org-1', 'metadata' => $metadata],
			sourceTimestamp: 100
		);
	}

	public function testAnObjectsChunkSourceCarriesItsUuid(): void {
		$source = self::text(type: 'object', metadata: ['uuid' => 'u-7', 'schema_id' => 3])->chunkSource();

		$this->assertSame('u-7', $source->objectUuid());
		$this->assertSame(['object', 7, 'noor', 'org-1', 100], [$source->sourceType, $source->sourceId, $source->owner, $source->organisation, $source->sourceTimestamp]);
	}

	public function testAFileOrAnObjectWithoutAUuidHasNone(): void {
		$this->assertNull(self::text(type: 'file', metadata: ['uuid' => 'u-7'])->chunkSource()->objectUuid());
		$this->assertNull(self::text(type: 'object', metadata: ['uuid' => ''])->chunkSource()->objectUuid());
		$this->assertNull(self::text(type: 'object', metadata: [])->chunkSource()->objectUuid());
		$this->assertNull(self::text(type: 'object', metadata: null)->chunkSource()->objectUuid());
	}

	public function testForObjectLeavesTheOriginalAlone(): void {
		$plain  = self::text(type: 'object', metadata: [])->chunkSource();
		$keyed  = $plain->forObject(objectUuid: 'u-9');

		$this->assertNull($plain->objectUuid());
		$this->assertSame('u-9', $keyed->objectUuid());
	}
}
