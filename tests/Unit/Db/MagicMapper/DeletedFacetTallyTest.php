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
			self::object('2', '9'),
			self::object('5', '9'),
			self::object('5', '7'),
			self::object('5', '9'),
		]);

		$this->assertSame([['value' => '5', 'count' => 3], ['value' => '2', 'count' => 1]], $tally['register']);
		$this->assertSame([['value' => '9', 'count' => 3], ['value' => '7', 'count' => 1]], $tally['schema']);
	}//end testEachRegisterAndSchemaIsCountedMostCommonFirst()

	public function testEqualCountsAreOrderedByValueAndEmptyIdsAreLeftOut(): void {
		$tally = (new DeletedFacetTally())->of(objects: [self::object('b', null), self::object('a', ''), self::object(null, 'x')]);

		$this->assertSame([['value' => 'a', 'count' => 1], ['value' => 'b', 'count' => 1]], $tally['register']);
		$this->assertSame([['value' => 'x', 'count' => 1]], $tally['schema']);
	}//end testEqualCountsAreOrderedByValueAndEmptyIdsAreLeftOut()

	public function testEachDeleterIsCountedFromTheMarker(): void {
		$byAnna = self::object('1', '1');
		$byAnna->setDeleted(['deletedAt' => '2026-10-05T10:00:00+00:00', 'deletedBy' => 'anna']);
		$alsoAnna = self::object('1', '1');
		$alsoAnna->setDeleted(['deletedBy' => 'anna']);
		$byBert = self::object('1', '1');
		$byBert->setDeleted(['deletedBy' => 'bert']);
		$unknown = self::object('1', '1');
		$unknown->setDeleted(['deletedAt' => '2026-10-05T10:00:00+00:00']);

		$tally = (new DeletedFacetTally())->of(objects: [$byBert, $byAnna, $unknown, $alsoAnna]);

		$this->assertSame([['value' => 'anna', 'count' => 2], ['value' => 'bert', 'count' => 1]], $tally['deletedBy']);
	}//end testEachDeleterIsCountedFromTheMarker()

	public function testAnEmptyWalkHasNoBuckets(): void {
		$this->assertSame(['register' => [], 'schema' => [], 'deletedBy' => []], (new DeletedFacetTally())->of(objects: []));
	}//end testAnEmptyWalkHasNoBuckets()
}//end class
