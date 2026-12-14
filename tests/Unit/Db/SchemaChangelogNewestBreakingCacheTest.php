<?php

/**
 * SchemaChangelogMapper keeps each schema's newest breaking entry across requests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use DateTime;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaChangelogMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * The newest breaking entry: read once, answered from the cache for any `since`, forgotten on a write.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
 */
class SchemaChangelogNewestBreakingCacheTest extends TestCase {

	/**
	 * The connection over the migrated changelog table.
	 *
	 * @var IDBConnection
	 */
	private IDBConnection $db;

	/**
	 * The distributed cache double, shared by every "request".
	 *
	 * @var ArrayCacheDouble
	 */
	private ArrayCacheDouble $cache;

	protected function setUp(): void {
		$database    = new MigratedSqliteDatabase($this, ['openregister_schema_changelog']);
		$this->db    = $database->idbConnection();
		$this->cache = new ArrayCacheDouble();
	}//end setUp()

	/**
	 * A mapper for one request, over the shared cache.
	 *
	 * @return SchemaChangelogMapper
	 */
	private function mapper(): SchemaChangelogMapper {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($this->cache);

		return new SchemaChangelogMapper(db: $this->db, cacheFactory: $factory);
	}//end mapper()

	/**
	 * Write one entry.
	 *
	 * @param string $version        The version.
	 * @param string $classification The classification.
	 * @param string $created        When it was made.
	 *
	 * @return void
	 */
	private function entry(string $version, string $classification, string $created): void {
		$entry = new SchemaChangelog();
		$entry->setSchemaId(7);
		$entry->setVersion($version);
		$entry->setClassification($classification);
		$entry->setCreated(new DateTime($created));
		$this->mapper()->insert($entry);
	}//end entry()

	/**
	 * The kept entry answers every `since`, and a later write is seen at once.
	 *
	 * @return void
	 */
	public function testTheKeptEntryAnswersAndAWriteIsSeen(): void {
		$this->entry(version: '2.0.0', classification: 'breaking', created: '2026-12-02 09:00:00');
		$this->entry(version: '2.1.0', classification: 'minor', created: '2026-12-04 09:00:00');

		$this->assertSame('2.0.0', $this->mapper()->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01'))?->getVersion());
		$this->assertNotFalse($this->cache->get('7'));
		$this->assertNull($this->mapper()->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-03')));

		$this->entry(version: '3.0.0', classification: 'breaking', created: '2026-12-05 09:00:00');
		$this->assertSame('3.0.0', $this->mapper()->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-03'))?->getVersion());
	}//end testTheKeptEntryAnswersAndAWriteIsSeen()

	/**
	 * A schema without a breaking entry is kept as none, and a mapper without a cache reads every time.
	 *
	 * @return void
	 */
	public function testNoneIsKeptAndNoCacheReads(): void {
		$this->assertNull($this->mapper()->findLatestBreakingSince(schemaId: 9, since: new DateTime('2026-01-01')));
		$this->assertSame('none', $this->cache->get('9'));

		$this->entry(version: '2.0.0', classification: 'breaking', created: '2026-12-02 09:00:00');
		$plain = new SchemaChangelogMapper(db: $this->db);
		$this->assertSame('2.0.0', $plain->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01'))?->getVersion());
	}//end testNoneIsKeptAndNoCacheReads()
}//end class
