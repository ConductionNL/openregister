<?php

/**
 * DeferredEventSnapshots on the migrated snapshots table (unit-test-coverage, Db mapper handlers):
 * keep() had no test at all, and take() was only run against a scripted query builder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\EmptyJsonHydration::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class DeferredEventSnapshotsTableTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private DeferredEventSnapshots $snapshots;

	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase(test: $this, tables: [DeferredEventSnapshots::TABLE]);
		$this->snapshots = new DeferredEventSnapshots($this->database->idbConnection());
	}//end setUp()

	/**
	 * The rows left in the table.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(): array {
		return $this->database->connection()->fetchAllAssociative('SELECT * FROM ' . DeferredEventSnapshots::TABLE);
	}//end rows()

	private function object(string $title): ObjectEntity {
		$object = new ObjectEntity();
		$object->setId(41);
		$object->setUuid('9b0c2a5e-0000-4000-8000-000000000041');
		$object->setRegister('4');
		$object->setSchema('7');
		$object->setOwner('alice');
		$object->setName($title);
		$object->setObject(['title' => $title, 'tags' => ['a', 'b']]);
		return $object;
	}//end object()

	public function testAKeptStateIsStoredWithItsUuidAndAUtcMoment(): void {
		$id = $this->snapshots->keep($this->object('Oud'));

		$this->assertGreaterThan(0, $id);
		$rows = $this->rows();
		$this->assertCount(1, $rows);
		$this->assertSame($id, (int)$rows[0]['id']);
		$this->assertSame('9b0c2a5e-0000-4000-8000-000000000041', $rows[0]['object_uuid']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string)$rows[0]['created']);
		$this->assertLessThanOrEqual(5, abs(strtotime($rows[0]['created'] . ' UTC') - time()), 'the moment is now, in UTC');
		$this->assertSame(DeferredEventSnapshots::payloadOf($this->object('Oud')), json_decode((string)$rows[0]['payload'], true));
	}//end testAKeptStateIsStoredWithItsUuidAndAUtcMoment()

	public function testEachKeptStateIsTakenOnceAndOnlyItsOwnRowGoes(): void {
		$old = $this->snapshots->keep($this->object('Oud'));
		$other = $this->snapshots->keep($this->object('Ander'));

		$back = $this->snapshots->take($old);

		$this->assertSame('Oud', $back?->getObject()['title']);
		$this->assertSame('9b0c2a5e-0000-4000-8000-000000000041', $back?->getUuid());
		$this->assertSame(41, $back?->getId());
		$this->assertNull($this->snapshots->take($old), 'a snapshot is used once');
		$this->assertSame([$other], array_map(static fn (array $row): int => (int)$row['id'], $this->rows()));
	}//end testEachKeptStateIsTakenOnceAndOnlyItsOwnRowGoes()

	public function testAnUnreadablePayloadIsNullAndStillDeleted(): void {
		foreach (['', 'not json', '"a string"'] as $payload) {
			$this->database->insert(
				DeferredEventSnapshots::TABLE,
				['object_uuid' => '9b0c2a5e-0000-4000-8000-000000000041', 'payload' => $payload, 'created' => '2026-12-06 12:00:00']
			);
			$id = (int)$this->database->connection()->lastInsertId();

			$this->assertNull($this->snapshots->take($id), var_export($payload, true));
		}

		$this->assertSame([], $this->rows());
	}//end testAnUnreadablePayloadIsNullAndStillDeleted()
}//end class
