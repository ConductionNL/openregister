<?php

/**
 * DeletedFilter: which tables and markers a filtered read of the deleted list keeps (REQ-SYNC-002).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapper\DeletionMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(DeletedFilter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\DeletionMoment::class)]
class DeletedFilterTest extends TestCase {

	public function testANamedRegisterAndSchemaKeepOnlyTheirTable(): void {
		$filter = new DeletedFilter(registerId: 3, schemaId: 7);

		$this->assertTrue($filter->admitsTable(['registerId' => 3, 'schemaId' => 7]));
		$this->assertFalse($filter->admitsTable(['registerId' => 3, 'schemaId' => 8]));
		$this->assertFalse($filter->admitsTable(['registerId' => 4, 'schemaId' => 7]));
		$this->assertTrue((new DeletedFilter(schemaId: 7))->admitsTable(['registerId' => 9, 'schemaId' => 7]));
		$this->assertTrue((new DeletedFilter())->admitsTable(['registerId' => 9, 'schemaId' => 9]));
	}

	public function testTheMomentIsComparedAsATimeNotAsText(): void {
		$filter = new DeletedFilter(deletedSince: new DateTimeImmutable('2026-10-05T00:00:00+00:00'));

		$this->assertTrue($filter->readsMarkers());
		$this->assertTrue($filter->admitsMarker('{"deletedAt":"2026-10-06T09:00:00+00:00","deletedBy":"alice"}'));
		$this->assertTrue($filter->admitsMarker('{"deletedAt":"2026-10-05T00:00:00+00:00"}'));
		$this->assertFalse($filter->admitsMarker('{"deletedAt":"2026-10-04T23:59:59+00:00"}'));
		// 01:30 at +02:00 is 23:30 the day before in UTC: text says after, time says before.
		$this->assertFalse($filter->admitsMarker('{"deletedAt":"2026-10-05T01:30:00+02:00"}'));
		$this->assertTrue($filter->admitsMarker(['deletedAt' => '2026-10-07T00:00:00Z']));
	}

	public function testOlderMarkerShapesAreRead(): void {
		$filter = new DeletedFilter(deletedSince: new DateTimeImmutable('2026-10-05T00:00:00+00:00'));

		$this->assertTrue($filter->admitsMarker('{"deleted":"2026-10-06T00:00:00+00:00"}'));
		$this->assertTrue($filter->admitsMarker('2026-10-06 10:00:00'));
		$this->assertFalse($filter->admitsMarker('2026-10-01 10:00:00'));
	}

	public function testAMarkerWithoutAReadableMomentIsNotAdmittedToAWindow(): void {
		$filter = new DeletedFilter(deletedSince: new DateTimeImmutable('2026-10-05T00:00:00+00:00'));

		foreach (['{"deletedBy":"alice"}', '{"deletedAt":"soon"}', null, '', 42] as $marker) {
			$this->assertFalse($filter->admitsMarker($marker));
		}

		$this->assertTrue((new DeletedFilter())->admitsMarker(null));
		$this->assertFalse((new DeletedFilter())->readsMarkers());
	}
	public function testAnEndMomentClosesTheWindowAndLeavesTheOriginalOpen(): void {
		$open    = new DeletedFilter(deletedSince: new \DateTimeImmutable('2026-10-05T00:00:00+00:00'));
		$bounded = $open->until(moment: new \DateTimeImmutable('2026-10-06T00:00:00+00:00'));

		$this->assertTrue($bounded->admitsMarker('{"deletedAt":"2026-10-05T10:00:00+02:00"}'));
		$this->assertTrue($bounded->admitsMarker('{"deletedAt":"2026-10-06T00:00:00+00:00"}'));
		$this->assertFalse($bounded->admitsMarker('{"deletedAt":"2026-10-06T00:00:01+00:00"}'));
		$this->assertFalse($bounded->admitsMarker('{"deletedAt":"2026-10-04T23:59:59+00:00"}'));
		$this->assertTrue($open->admitsMarker('{"deletedAt":"2026-12-01T00:00:00+00:00"}'));
		$this->assertNull($open->deletedUntil());

		$onlyEnd = (new DeletedFilter())->until(moment: new \DateTimeImmutable('2026-10-06T00:00:00+00:00'));
		$this->assertTrue($onlyEnd->readsMarkers());
		$this->assertTrue($onlyEnd->admitsMarker('{"deletedAt":"2020-01-01T00:00:00+00:00"}'));
		$this->assertFalse($onlyEnd->admitsMarker(null));
	}

	public function testADeleterAdmitsOnlyThatUsersDeletionsAndLeavesTheOriginalOpen(): void {
		$open = new DeletedFilter();
		$byAnna = $open->by(user: 'anna');

		$this->assertTrue($byAnna->readsMarkers());
		$this->assertTrue($byAnna->admitsMarker('{"deletedAt":"2026-10-05T10:00:00+00:00","deletedBy":"anna"}'));
		$this->assertFalse($byAnna->admitsMarker('{"deletedAt":"2026-10-05T10:00:00+00:00","deletedBy":"bert"}'));
		$this->assertFalse($byAnna->admitsMarker('{"deletedAt":"2026-10-05T10:00:00+00:00"}'));
		$this->assertFalse($byAnna->admitsMarker('2026-10-05 10:00:00'));
		$this->assertFalse($open->readsMarkers());
	}

	public function testADeleterAndAWindowMustBothHold(): void {
		$filter = (new DeletedFilter(deletedSince: new \DateTimeImmutable('2026-10-05T00:00:00+00:00')))->by(user: 'anna');

		$this->assertTrue($filter->admitsMarker('{"deletedAt":"2026-10-06T00:00:00+00:00","deletedBy":"anna"}'));
		$this->assertFalse($filter->admitsMarker('{"deletedAt":"2026-10-04T00:00:00+00:00","deletedBy":"anna"}'));
		$this->assertFalse($filter->admitsMarker('{"deletedAt":"2026-10-06T00:00:00+00:00","deletedBy":"bert"}'));
	}

	public function testTheDeleterIsReadFromTheMarker(): void {
		$this->assertSame('anna', DeletionMoment::deleter('{"deletedBy":"anna"}'));
		$this->assertSame('anna', DeletionMoment::deleter(['deletedBy' => 'anna']));
		$this->assertNull(DeletionMoment::deleter('{"deletedBy":""}'));
		$this->assertNull(DeletionMoment::deleter('2026-10-05 10:00:00'));
		$this->assertNull(DeletionMoment::deleter(null));
	}
}
