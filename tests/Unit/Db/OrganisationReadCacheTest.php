<?php

/**
 * OrganisationReadCache: organisation rows and parent chains are shared across requests until an organisation is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\OrganisationReadCache;
use OCA\OpenRegister\Db\Support\ConfigServices;
use OCA\OpenRegister\Tests\Unit\Support\AllEntityEvents;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Answers are held under a generation that every organisation write replaces.
 */
#[CoversClass(\OCA\OpenRegister\Db\OrganisationReadCache::class)]
#[CoversClass(\OCA\OpenRegister\Db\OrganisationMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\Support\ConfigServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\ApplicationConfigurationEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\OrganisationSourceEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\RegisterSchemaEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\RelationFlowEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Registers\EntityNarrowing::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Event\OrganisationUpdatedEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractOrganisationEvent::class)]
final class OrganisationReadCacheTest extends TestCase {
	use RecordsQueries;

	/**
	 * The values the array-backed cache holds.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * Whether the mocked connection reports an open transaction.
	 *
	 * @var boolean
	 */
	private bool $transaction = false;

	/**
	 * A factory whose distributed cache is an array, or none at all.
	 *
	 * @param bool $available Whether a cache backend is available.
	 *
	 * @return ICacheFactory
	 */
	private function factory(bool $available=true): ICacheFactory {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key) => ($this->store[$key] ?? null));
		$cache->method('set')->willReturnCallback(
			function (string $key, mixed $value): bool {
				$this->store[$key] = $value;
				return true;
			}
		);

		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn($available);
		$factory->method('createDistributed')->willReturn($cache);

		return $factory;
	}//end factory()

	/**
	 * A connection that answers inTransaction() from $transaction.
	 *
	 * @return IDBConnection
	 */
	private function connection(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturnCallback(fn (): bool => $this->transaction);
		return $db;
	}//end connection()

	/**
	 * A reader that counts its calls and answers with the call number.
	 *
	 * @param int $calls The counter.
	 *
	 * @return callable(): array<mixed>
	 */
	private function counting(int &$calls): callable {
		return function () use (&$calls): array {
			$calls++;
			return ['r-' . $calls];
		};
	}//end counting()

	/**
	 * A held answer is reused until forget(), then read again.
	 *
	 * @return void
	 */
	public function testAnAnswerIsHeldUntilForgotten(): void {
		$cache = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());
		$calls = 0;
		$read  = $this->counting($calls);

		$this->assertSame(['r-1'], $cache->remember(question: 'uuid a', read: $read));
		$this->assertSame(['r-1'], $cache->remember(question: 'uuid a', read: $read));
		$this->assertSame(['r-2'], $cache->remember(question: 'uuid b', read: $read), 'another question reads');

		$cache->forget();
		$this->assertSame(['r-3'], $cache->remember(question: 'uuid a', read: $read), 'read again after a write');
	}//end testAnAnswerIsHeldUntilForgotten()

	/**
	 * The generation started when the writing request ends drops what others read meanwhile.
	 *
	 * @return void
	 */
	public function testTheEndOfRequestGenerationDropsWhatWasReadMeanwhile(): void {
		$cache = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());
		$calls = 0;
		$read  = $this->counting($calls);

		$cache->forget();
		$this->assertSame(['r-1'], $cache->remember(question: 'uuid a', read: $read), 'read while the write may be uncommitted');
		$cache->newGeneration();
		$this->assertSame(['r-2'], $cache->remember(question: 'uuid a', read: $read));
	}//end testTheEndOfRequestGenerationDropsWhatWasReadMeanwhile()

	/**
	 * Inside a transaction nothing is served from or kept in the cache.
	 *
	 * @return void
	 */
	public function testNothingIsHeldInsideATransaction(): void {
		$cache = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());
		$calls = 0;
		$read  = $this->counting($calls);

		$this->assertSame(['r-1'], $cache->remember(question: 'uuid a', read: $read));
		$this->transaction = true;
		$this->assertSame(['r-2'], $cache->remember(question: 'uuid a', read: $read), 'a transaction reads its own state');
		$this->assertSame(['r-3'], $cache->remember(question: 'uuid b', read: $read));
		$this->transaction = false;
		$this->assertSame(['r-4'], $cache->remember(question: 'uuid b', read: $read), 'what a transaction read was not kept');
		$this->assertSame(['r-1'], $cache->remember(question: 'uuid a', read: $read));
	}//end testNothingIsHeldInsideATransaction()

	/**
	 * A read that throws is not held: the next ask reads again.
	 *
	 * @return void
	 */
	public function testAFailedReadIsNotHeld(): void {
		$cache = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());
		$calls = 0;
		try {
			$cache->remember(
				question: 'uuid gone',
				read: function () use (&$calls): array {
					$calls++;
					throw new DoesNotExistException('gone');
				}
			);
			$this->fail('expected the read to throw');
		} catch (DoesNotExistException $e) {
			$this->assertSame('gone', $e->getMessage());
		}

		$this->assertSame(['back'], $cache->remember(question: 'uuid gone', read: static fn (): array => ['back']));
		$this->assertSame(1, $calls);
	}//end testAFailedReadIsNotHeld()

	/**
	 * Without a cache backend every question is read.
	 *
	 * @return void
	 */
	public function testWithoutABackendEveryQuestionIsRead(): void {
		$cache = new OrganisationReadCache(cacheFactory: $this->factory(available: false), db: $this->connection());
		$calls = 0;
		$read  = $this->counting($calls);

		$cache->remember(question: 'uuid a', read: $read);
		$cache->remember(question: 'uuid a', read: $read);
		$cache->forget();
		$this->assertSame(2, $calls);
	}//end testWithoutABackendEveryQuestionIsRead()

	/**
	 * A failing cache backend reads the database.
	 *
	 * @return void
	 */
	public function testAFailingCacheReadsTheDatabase(): void {
		$broken = $this->createMock(ICache::class);
		$broken->method('get')->willThrowException(new RuntimeException('down'));
		$broken->method('set')->willThrowException(new RuntimeException('down'));
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willReturn($broken);

		$cache = new OrganisationReadCache(cacheFactory: $factory, db: $this->connection());
		$cache->forget();
		$this->assertSame(['r'], $cache->remember(question: 'uuid a', read: static fn (): array => ['r']));
	}//end testAFailingCacheReadsTheDatabase()

	/**
	 * A second request (a new mapper) finds the organisation without a query, until an organisation is written.
	 *
	 * @return void
	 */
	public function testAnotherRequestReusesTheRowUntilAnOrganisationWrite(): void {
		$row = ['id' => 7, 'uuid' => 'org-a', 'name' => 'Gemeente Voorbeeld', 'users' => '["alice"]'];
		$this->results = [[$row], [array_merge($row, ['name' => 'Gemeente Voorbeeld (nieuw)'])]];
		$db = $this->recordingDb();
		$reads = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());

		$first = $this->mapper(db: $db, reads: $reads)->findByUuid('org-a');
		$second = $this->mapper(db: $db, reads: $reads)->findByUuid('org-a');
		$this->assertCount(1, $this->queries, 'the second request asks no query');
		$this->assertInstanceOf(Organisation::class, $second);
		$this->assertSame('Gemeente Voorbeeld', $second->getName());
		$this->assertSame(['alice'], $second->getUsers());
		$this->assertNotSame($first, $second, 'every request gets its own entity');

		$reads->forget();
		$third = $this->mapper(db: $db, reads: $reads)->findByUuid('org-a');
		$this->assertCount(2, $this->queries, 'read again after a write');
		$this->assertSame('Gemeente Voorbeeld (nieuw)', $third->getName());
	}//end testAnotherRequestReusesTheRowUntilAnOrganisationWrite()

	/**
	 * A write through the mapper starts a new generation: the next request reads the row again.
	 *
	 * @return void
	 */
	public function testAMapperWriteStartsANewGeneration(): void {
		$row = ['id' => 7, 'uuid' => 'org-a', 'name' => 'Gemeente Voorbeeld', 'users' => '["alice"]'];
		$this->results = [[$row], [$row]];
		$db = $this->recordingDb();
		$reads = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());

		$organisation = $this->mapper(db: $db, reads: $reads)->findByUuid('org-a');
		$this->mapper(db: $db, reads: $reads)->delete($organisation);
		$this->mapper(db: $db, reads: $reads)->findByUuid('org-a');

		$this->assertCount(3, $this->queries, 'find, delete, find again');
		$this->assertStringContainsString('executeQuery()', $this->sql(2));
	}//end testAMapperWriteStartsANewGeneration()

	/**
	 * Changing the member list reads the stored row, never the shared copy.
	 *
	 * @return void
	 */
	public function testMembershipChangesReadTheStoredRow(): void {
		$row = ['id' => 7, 'uuid' => 'org-a', 'name' => 'Gemeente Voorbeeld', 'users' => '["alice"]'];
		$this->results = [[$row], [array_merge($row, ['users' => '["alice","bob"]'])]];
		$db = $this->recordingDb();
		$reads = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());

		$this->mapper(db: $db, reads: $reads)->findByUuid('org-a');
		$updated = $this->mapper(db: $db, reads: $reads)->addUserToOrganisation('org-a', 'carol');

		$this->assertSame(['alice', 'bob', 'carol'], $updated->getUsers(), 'bob, added elsewhere, is kept');
	}//end testMembershipChangesReadTheStoredRow()

	/**
	 * A missing organisation still throws, every time.
	 *
	 * @return void
	 */
	public function testAMissingOrganisationThrowsEveryTime(): void {
		$this->results = [[], []];
		$db = $this->recordingDb();
		$reads = new OrganisationReadCache(cacheFactory: $this->factory(), db: $this->connection());

		foreach ([1, 2] as $attempt) {
			try {
				$this->mapper(db: $db, reads: $reads)->findByUuid('org-gone');
				$this->fail('expected DoesNotExistException on attempt ' . $attempt);
			} catch (DoesNotExistException $e) {
				$this->assertCount($attempt, $this->queries);
			}
		}
	}//end testAMissingOrganisationThrowsEveryTime()

	/**
	 * A cache factory that fails while making the cache leaves the cache out: every question is read.
	 *
	 * @return void
	 */
	public function testAFactoryThatFailsWhileMakingTheCacheLeavesItOut(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isAvailable')->willReturn(true);
		$factory->method('createDistributed')->willThrowException(new RuntimeException('no memcache'));

		$cache = new OrganisationReadCache(cacheFactory: $factory, db: $this->connection());
		$calls = 0;
		$read  = $this->counting($calls);
		$cache->remember(question: 'uuid a', read: $read);
		$cache->remember(question: 'uuid a', read: $read);
		$this->assertSame(2, $calls);
	}//end testAFactoryThatFailsWhileMakingTheCacheLeavesItOut()

	/**
	 * A connection that cannot say whether a transaction is open counts as inside one: nothing is held.
	 *
	 * @return void
	 */
	public function testAConnectionThatCannotTellCountsAsInsideATransaction(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willThrowException(new RuntimeException('connection lost'));

		$cache = new OrganisationReadCache(cacheFactory: $this->factory(), db: $db);
		$calls = 0;
		$read  = $this->counting($calls);
		$this->assertSame(['r-1'], $cache->remember(question: 'uuid a', read: $read));
		$this->assertSame(['r-2'], $cache->remember(question: 'uuid a', read: $read));
		$this->assertSame([], $this->store, 'nothing reached the shared cache');
	}//end testAConnectionThatCannotTellCountsAsInsideATransaction()

	/**
	 * A parent chain read by one request is reused by the next; a failed read is neither held nor kept.
	 *
	 * @return void
	 */
	public function testTheParentChainIsSharedAndAFailedChainReadIsRetried(): void {
		$prepared = 0;
		$fail     = false;
		$db       = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturn(false);
		$db->method('prepare')->willReturnCallback(
			function () use (&$prepared, &$fail) {
				$prepared++;
				if ($fail === true) {
					throw new \Exception('database gone');
				}

				$rows   = [['uuid' => 'parent-1'], ['uuid' => 'root-0'], false];
				$result = $this->createMock(\OCP\DB\IResult::class);
				$result->method('fetch')->willReturnCallback(static function () use (&$rows) {
					return array_shift($rows);
				});
				$stmt = $this->createMock(\OCP\DB\IPreparedStatement::class);
				$stmt->method('execute')->willReturn($result);
				return $stmt;
			}
		);

		$reads = new OrganisationReadCache(cacheFactory: $this->factory(), db: $db);
		$this->assertSame(['parent-1', 'root-0'], $this->prefixedMapper($db, $reads)->findParentChain('org-a'));
		$this->assertSame(['parent-1', 'root-0'], $this->prefixedMapper($db, $reads)->findParentChain('org-a'), 'the next request reuses it');
		$this->assertSame(1, $prepared);

		$fail   = true;
		$mapper = $this->prefixedMapper($db, $reads);
		$this->assertSame([], $mapper->findParentChain('org-b'));
		$this->assertSame([], $mapper->findParentChain('org-b'));
		$this->assertSame(3, $prepared, 'a failed read is retried, not held');
	}//end testTheParentChainIsSharedAndAFailedChainReadIsRetried()

	/**
	 * A mapper whose system configuration answers the table prefix, for the raw hierarchy queries.
	 *
	 * @param IDBConnection         $db    The connection.
	 * @param OrganisationReadCache $reads The shared cache.
	 *
	 * @return OrganisationMapper
	 */
	private function prefixedMapper(IDBConnection $db, OrganisationReadCache $reads): OrganisationMapper {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(static fn (string $key, mixed $default = '') => $default);

		return new OrganisationMapper(
			$db,
			$this->createMock(LoggerInterface::class),
			new AllEntityEvents(dispatcher: $this->createMock(IEventDispatcher::class)),
			new ConfigServices($this->createMock(IAppConfig::class), $config, $reads)
		);
	}//end prefixedMapper()

	/**
	 * The mapper under test, with or without the shared cache.
	 *
	 * @param IDBConnection              $db    The connection.
	 * @param OrganisationReadCache|null $reads The shared cache.
	 *
	 * @return OrganisationMapper
	 */
	private function mapper(IDBConnection $db, ?OrganisationReadCache $reads): OrganisationMapper {
		return new OrganisationMapper(
			$db,
			$this->createMock(LoggerInterface::class),
			new AllEntityEvents(dispatcher: $this->createMock(IEventDispatcher::class)),
			new ConfigServices($this->createMock(IAppConfig::class), $this->createMock(IConfig::class), $reads)
		);
	}//end mapper()
}//end class
