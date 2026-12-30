<?php

/**
 * The register and schema buckets of a trash walk.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\DeletedFacetTally;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeletionMoment::class)]
#[CoversClass(DeletedFacetTally::class)]
final class DeletedFacetTallyTest extends TestCase
{

	private static function object(?string $register, ?string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);

		return $object;
	}//end object()

	public function testEachRegisterAndSchemaIsCountedMostCommonFirst(): void {
		$tally = (new DeletedFacetTally())->of(objects: [
			self::object(register: '2', schema: '9'),
			self::object(register: '5', schema: '9'),
			self::object(register: '5', schema: '7'),
			self::object(register: '5', schema: '9'),
		]);

		$this->assertSame(expected: [['value' => '5', 'count' => 3], ['value' => '2', 'count' => 1]], actual: $tally['register']);
		$this->assertSame(expected: [['value' => '9', 'count' => 3], ['value' => '7', 'count' => 1]], actual: $tally['schema']);
	}//end testEachRegisterAndSchemaIsCountedMostCommonFirst()

	public function testEqualCountsAreOrderedByValueAndEmptyIdsAreLeftOut(): void {
		$tally = (new DeletedFacetTally())->of(objects: [self::object(register: 'b', schema: null), self::object(register: 'a', schema: ''), self::object(register: null, schema: 'x')]);

		$this->assertSame(expected: [['value' => 'a', 'count' => 1], ['value' => 'b', 'count' => 1]], actual: $tally['register']);
		$this->assertSame(expected: [['value' => 'x', 'count' => 1]], actual: $tally['schema']);
	}//end testEqualCountsAreOrderedByValueAndEmptyIdsAreLeftOut()

	public function testEachDeleterIsCountedFromTheMarker(): void {
		$byAnna = self::object(register: '1', schema: '1');
		$byAnna->setDeleted(['deletedAt' => '2026-10-05T10:00:00+00:00', 'deletedBy' => 'anna']);
		$alsoAnna = self::object(register: '1', schema: '1');
		$alsoAnna->setDeleted(['deletedBy' => 'anna']);
		$byBert = self::object(register: '1', schema: '1');
		$byBert->setDeleted(['deletedBy' => 'bert']);
		$unknown = self::object(register: '1', schema: '1');
		$unknown->setDeleted(['deletedAt' => '2026-10-05T10:00:00+00:00']);

		$tally = (new DeletedFacetTally())->of(objects: [$byBert, $byAnna, $unknown, $alsoAnna]);

		$this->assertSame(expected: [['value' => 'anna', 'count' => 2], ['value' => 'bert', 'count' => 1]], actual: $tally['deletedBy']);
	}//end testEachDeleterIsCountedFromTheMarker()

	public function testAnEmptyWalkHasNoBuckets(): void {
		$this->assertSame(expected: ['register' => [], 'schema' => [], 'deletedBy' => []], actual: (new DeletedFacetTally())->of(objects: []));
	}//end testAnEmptyWalkHasNoBuckets()
}//end class
