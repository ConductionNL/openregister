<?php

/**
 * SchemaChangelogMapper's newest-breaking cache when the cache misbehaves.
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
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A broken, foreign or failing cache never changes the answer: the mapper reads the table instead.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-clients-see-a-breaking-change-on-the-schemas-responses
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaChangelogMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaChangelog::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class SchemaChangelogNewestBreakingCacheEdgesTest extends TestCase {

	/**
	 * The connection over the migrated changelog table.
	 *
	 * @var IDBConnection
	 */
	private IDBConnection $db;

	protected function setUp(): void {
		$database = new MigratedSqliteDatabase($this, ['openregister_schema_changelog']);
		$this->db = $database->idbConnection();
	}//end setUp()

	/**
	 * A mapper over the given cache.
	 *
	 * @param ICache $cache The distributed cache.
	 *
	 * @return SchemaChangelogMapper
	 */
	private function mapperOver(ICache $cache): SchemaChangelogMapper {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($cache);

		return new SchemaChangelogMapper(db: $this->db, cacheFactory: $factory);
	}//end mapperOver()

	/**
	 * Write one breaking entry for schema 7 through a cacheless mapper.
	 *
	 * @param string $version The version.
	 *
	 * @return SchemaChangelog The stored entry.
	 */
	private function breaking(string $version): SchemaChangelog {
		$entry = new SchemaChangelog();
		$entry->setSchemaId(7);
		$entry->setVersion($version);
		$entry->setClassification('breaking');
		$entry->setCreated(new DateTime('2026-12-02 09:00:00'));

		return (new SchemaChangelogMapper(db: $this->db))->insert($entry);
	}//end breaking()

	/**
	 * A cache factory that throws leaves the mapper without a cache: it reads the table.
	 *
	 * @return void
	 */
	public function testAThrowingCacheFactoryLeavesTheMapperReadingTheTable(): void {
		$this->breaking(version: '2.0.0');
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willThrowException(new RuntimeException('no cache backend'));
		$factory->expects($this->never())->method('createDistributed');

		$mapper = new SchemaChangelogMapper(db: $this->db, cacheFactory: $factory);

		$this->assertSame('2.0.0', $mapper->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01'))?->getVersion());
	}//end testAThrowingCacheFactoryLeavesTheMapperReadingTheTable()

	/**
	 * A delete forgets the kept entry, so the next read sees the table without it.
	 *
	 * @return void
	 */
	public function testADeleteForgetsTheKeptEntry(): void {
		$cache  = new ArrayCacheDouble();
		$mapper = $this->mapperOver(cache: $cache);
		$entry  = $this->breaking(version: '2.0.0');
		$this->assertSame('2.0.0', $mapper->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01'))?->getVersion());
		$this->assertIsString($cache->get('7'));

		$mapper->delete($entry);

		$this->assertNull($cache->get('7'));
		$this->assertNull($mapper->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01')));
	}//end testADeleteForgetsTheKeptEntry()

	/**
	 * A cache read that throws is a miss of the cache, not of the entry: the table answers.
	 *
	 * @return void
	 */
	public function testAThrowingCacheReadFallsBackToTheTable(): void {
		$this->breaking(version: '2.0.0');
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willThrowException(new RuntimeException('cache down'));
		$cache->expects($this->never())->method('set');

		$found = $this->mapperOver(cache: $cache)->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01'));

		$this->assertSame('2.0.0', $found?->getVersion());
	}//end testAThrowingCacheReadFallsBackToTheTable()

	/**
	 * A kept value that is no string, or a string that is no entry, is a miss and gets overwritten.
	 *
	 * @return void
	 */
	public function testAForeignKeptValueIsAMissAndIsOverwritten(): void {
		$this->breaking(version: '2.0.0');
		foreach ([42, serialize(['not', 'an', 'entry'])] as $foreign) {
			$cache = new ArrayCacheDouble();
			$cache->set('7', $foreign);

			$found = $this->mapperOver(cache: $cache)->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01'));

			$this->assertSame('2.0.0', $found?->getVersion());
			$kept = unserialize((string)$cache->get('7'), ['allowed_classes' => [SchemaChangelog::class, DateTime::class]]);
			$this->assertInstanceOf(SchemaChangelog::class, $kept);
		}
	}//end testAForeignKeptValueIsAMissAndIsOverwritten()

	/**
	 * A kept 'none' answers from the cache: the table is not read again until a write forgets it.
	 *
	 * @return void
	 */
	public function testAKeptNoneAnswersWithoutReadingTheTable(): void {
		$this->breaking(version: '2.0.0');
		$cache = new ArrayCacheDouble();
		$cache->set('7', 'none');

		$this->assertNull($this->mapperOver(cache: $cache)->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01')));
		$this->assertSame('none', $cache->get('7'));
	}//end testAKeptNoneAnswersWithoutReadingTheTable()

	/**
	 * A cache that cannot forget does not fail the write; the TTL bounds the stale entry.
	 *
	 * @return void
	 */
	public function testAFailingForgetDoesNotFailTheWrite(): void {
		$cache = $this->createMock(ICache::class);
		$cache->expects($this->once())->method('remove')->with('7')->willThrowException(new RuntimeException('cache down'));
		$entry = new SchemaChangelog();
		$entry->setSchemaId(7);
		$entry->setVersion('2.0.0');
		$entry->setClassification('breaking');
		$entry->setCreated(new DateTime('2026-12-02 09:00:00'));

		$stored = $this->mapperOver(cache: $cache)->insert($entry);

		$this->assertNotNull($stored->getId());
		$this->assertSame('2.0.0', (new SchemaChangelogMapper(db: $this->db))->findLatestBreakingSince(schemaId: 7, since: new DateTime('2026-12-01'))?->getVersion());
	}//end testAFailingForgetDoesNotFailTheWrite()
}//end class
