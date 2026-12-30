<?php

/**
 * The state kept for a deferred update or delete survives the round trip through its stored form.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmptyJsonHydration::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class DeferredEventSnapshotsTest extends TestCase {

	protected function tearDown(): void {
		DeferredEventSnapshots::resetAvailability();
		parent::tearDown();
	}//end tearDown()

	private function object(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(41);
		$object->setUuid('9b0c2a5e-0000-4000-8000-000000000041');
		$object->setRegister('4');
		$object->setSchema('7');
		$object->setOwner('alice');
		$object->setOrganisation('org-1');
		$object->setName('Oud');
		$object->setObject(['title' => 'Oud', 'tags' => ['a', 'b'], 'nested' => ['n' => 1]]);
		return $object;
	}//end object()

	public function testTheRoundTripKeepsRowIdUuidDataAndMetadata(): void {
		$original = $this->object();
		$json     = json_encode(DeferredEventSnapshots::payloadOf($original), JSON_THROW_ON_ERROR);
		$back     = DeferredEventSnapshots::objectOf(json_decode($json, true));

		self::assertSame(41, $back->getId());
		self::assertSame('9b0c2a5e-0000-4000-8000-000000000041', $back->getUuid());
		self::assertSame($original->getObject(), $back->getObject());
		self::assertSame(['a', 'b'], $back->getObject()['tags']);
		self::assertSame('4', (string)$back->getRegister());
		self::assertSame('7', (string)$back->getSchema());
		self::assertSame('alice', $back->getOwner());
		self::assertSame('org-1', $back->getOrganisation());
		self::assertSame('Oud', $back->getName());
	}//end testTheRoundTripKeepsRowIdUuidDataAndMetadata()

	public function testTheRowIdTravelsApartFromTheMetadataIdWhichIsTheUuid(): void {
		$payload = DeferredEventSnapshots::payloadOf($this->object());

		self::assertArrayNotHasKey('id', $payload['self']);
		self::assertSame(41, $payload['id']);
	}//end testTheRowIdTravelsApartFromTheMetadataIdWhichIsTheUuid()

	public function testTakeReadsAndDeletesTheRow(): void {
		$stored = json_encode(DeferredEventSnapshots::payloadOf($this->object()), JSON_THROW_ON_ERROR);
		$trail  = [];
		$db     = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function () use (&$trail, $stored) {
			return $this->queryBuilder($trail, $stored);
		});

		$back = (new DeferredEventSnapshots($db))->take(12);

		self::assertSame(['select', 'delete'], $trail);
		self::assertSame('Oud', $back?->getObject()['title']);
	}//end testTakeReadsAndDeletesTheRow()

	public function testAMissingRowIsNullAndAZeroIdAsksNothing(): void {
		$trail = [];
		$db    = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(function () use (&$trail) {
			return $this->queryBuilder($trail, false);
		});

		self::assertNull((new DeferredEventSnapshots($db))->take(0));
		self::assertSame([], $trail);
		self::assertNull((new DeferredEventSnapshots($db))->take(3));
		self::assertSame(['select', 'delete'], $trail);
	}//end testAMissingRowIsNullAndAZeroIdAsksNothing()

	public function testAnEmptyOrNonObjectPayloadIsNullAndItsRowStillGoes(): void {
		foreach (['', 'not json', '"a string"'] as $stored) {
			$trail = [];
			$db    = $this->createMock(IDBConnection::class);
			$db->method('getQueryBuilder')->willReturnCallback(function () use (&$trail, $stored) {
				return $this->queryBuilder($trail, $stored);
			});

			self::assertNull((new DeferredEventSnapshots($db))->take(5), 'payload '.var_export($stored, true));
			self::assertSame(['select', 'delete'], $trail);
		}
	}//end testAnEmptyOrNonObjectPayloadIsNullAndItsRowStillGoes()

	public function testTheTableCheckIsAskedOncePerProcess(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('tableExists')->with('openregister_event_snapshots')->willReturn(true);

		self::assertTrue((new DeferredEventSnapshots($db))->available());
		self::assertTrue((new DeferredEventSnapshots($db))->available());
	}//end testTheTableCheckIsAskedOncePerProcess()

	/**
	 * A query builder that records whether it selected or deleted.
	 *
	 * @param array        $trail   The trail to append to.
	 * @param string|false $payload What a select answers.
	 *
	 * @return IQueryBuilder
	 */
	private function queryBuilder(array &$trail, string|false $payload): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		foreach (['from', 'where'] as $chain) {
			$qb->method($chain)->willReturnSelf();
		}

		$qb->method('select')->willReturnCallback(function () use (&$trail, $qb) {
			$trail[] = 'select';
			return $qb;
		});
		$qb->method('delete')->willReturnCallback(function () use (&$trail, $qb) {
			$trail[] = 'delete';
			return $qb;
		});
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($payload);
		$qb->method('executeQuery')->willReturn($result);
		return $qb;
	}//end queryBuilder()
}//end class
