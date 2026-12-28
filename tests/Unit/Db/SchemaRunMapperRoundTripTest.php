<?php

/**
 * SchemaRunMapper's writes on the migrated schema-runs table (unit-test-coverage, Db mapper handlers):
 * createFromArray() and save() had no test; every other method is pinned in SchemaRunMapperQueriesTest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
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

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\SchemaRunMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaRun::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Db\LinkColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class SchemaRunMapperRoundTripTest extends TestCase {

	private MigratedSqliteDatabase $database;

	private SchemaRunMapper $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->database = new MigratedSqliteDatabase(test: $this, tables: ['openregister_schema_runs']);
		$this->mapper = new SchemaRunMapper($this->database->idbConnection());
	}//end setUp()

	public function testACreatedRunGetsAUuidAndBothTimestampsAndReadsBack(): void {
		$before = new DateTime('-1 second');

		$run = $this->mapper->createFromArray(
			['schemaId' => 6, 'registerId' => 2, 'type' => 'revalidation', 'state' => SchemaRun::STATE_DRAFT, 'total' => 40]
		);

		$this->assertNotNull($run->getId());
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$run->getUuid());
		$this->assertGreaterThanOrEqual($before, $run->getCreated());
		$this->assertEquals($run->getCreated(), $run->getUpdated());

		$read = $this->mapper->find((int)$run->getId());
		$this->assertSame($run->getUuid(), $read->getUuid());
		$this->assertSame(6, $read->getSchemaId());
		$this->assertSame('revalidation', $read->getType());
		$this->assertSame(SchemaRun::STATE_DRAFT, $read->getState());
		$this->assertSame(40, $read->getTotal());
		$this->assertSame($read->getId(), $this->mapper->findActiveForSchema(6)?->getId());
	}//end testACreatedRunGetsAUuidAndBothTimestampsAndReadsBack()

	public function testAGivenUuidAndCreatedMomentAreKept(): void {
		$created = new DateTime('2026-06-14 12:00:00');

		$run = $this->mapper->createFromArray(
			['uuid' => '1d2c3b4a-0000-4000-8000-00000000c0de', 'created' => $created, 'schemaId' => 6, 'type' => 'migration', 'state' => SchemaRun::STATE_DRAFT]
		);

		$this->assertSame('1d2c3b4a-0000-4000-8000-00000000c0de', $run->getUuid());
		$this->assertEquals($created, $run->getCreated());
		$this->assertGreaterThan($created, $run->getUpdated());
		$this->assertSame('1d2c3b4a-0000-4000-8000-00000000c0de', $this->mapper->find((int)$run->getId())->getUuid());
	}//end testAGivenUuidAndCreatedMomentAreKept()

	public function testSaveStoresTheNewStateAndRefreshesUpdated(): void {
		$run = $this->mapper->createFromArray(
			['schemaId' => 6, 'type' => 'migration', 'state' => SchemaRun::STATE_RUNNING, 'created' => new DateTime('2026-06-14 12:00:00')]
		);
		$run->setUpdated(new DateTime('2026-06-14 12:00:00'));
		$run->setState(SchemaRun::STATE_COMPLETED);
		$run->setProcessed(40);

		$saved = $this->mapper->save($run);

		$this->assertGreaterThan(new DateTime('2026-06-14 12:00:00'), $saved->getUpdated());
		$read = $this->mapper->find((int)$run->getId());
		$this->assertSame(SchemaRun::STATE_COMPLETED, $read->getState());
		$this->assertSame(40, $read->getProcessed());
		$this->assertNull($this->mapper->findActiveForSchema(6), 'a completed run no longer blocks its schema');
		$this->assertCount(1, $this->mapper->findBySchema(6, new ListQuery()));
	}//end testSaveStoresTheNewStateAndRefreshesUpdated()
}//end class
