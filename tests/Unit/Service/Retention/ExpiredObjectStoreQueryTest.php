<?php

/**
 * Direct tests of ExpiredObjectStore::expired() and ::countExpired(), read off the
 * recording query builder: which rows count as expired, in what order, and how
 * rows that cannot be loaded are skipped.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Retention;

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Service\Retention\ExpiredObjectSources;
use OCA\OpenRegister\Service\Retention\ExpiredObjectStore;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Retention\ExpiredObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiredObjectSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiredObjectReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryRequest::class)]
class ExpiredObjectStoreQueryTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * The magic mapper.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $magic;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The store under test.
	 *
	 * @var ExpiredObjectStore
	 */
	private ExpiredObjectStore $store;

	/**
	 * The register and schema of every case.
	 *
	 * @var array{0: Register, 1: Schema}
	 */
	private array $pair;

	/**
	 * A store whose connection hands out recording builders.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

		$this->magic  = $this->createMock(MagicMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$register = new Register();
		$register->setId(4);
		$schema = new Schema();
		$schema->setId(9);
		$this->pair = [$register, $schema];
		$this->magic->method('getTableNameForRegisterSchema')
			->with($register, $schema)
			->willReturn('openregister_table_4_9');

		$this->store = new ExpiredObjectStore(
			sources: new ExpiredObjectSources(
				catalog: $this->catalog(registers: $this->createMock(RegisterMapperInterface::class), schemas: $this->createMock(SchemaMapperInterface::class), magic: $this->magic),
				audit: $this->createMock(AuditTrailMapperInterface::class),
				db: $db,
				expiry: new \OCA\OpenRegister\Service\Retention\ExpiryRequest()
			),
			objects: $this->createMock(ObjectOperationsInterface::class),
			files: $this->createMock(ObjectFilesInterface::class),
			logger: $this->logger
		);
	}

	/**
	 * The query every expired read shares: a set expiry before now, not in the trash.
	 *
	 * @return array<int, string>
	 */
	private static function filter(): array {
		return [
			'#1 from(openregister_table_4_9, NULL)',
			'#1 expr.isNotNull(_expires)',
			'#1 where(isNotNull(_expires))',
			"#1 param :p1 = 2026-12-06 10:30:00, 2",
			'#1 expr.lt(_expires, :p1, NULL)',
			'#1 andWhere(lt(_expires, :p1, NULL))',
			'#1 expr.isNull(_deleted)',
			'#1 andWhere(isNull(_deleted))',
		];
	}

	/**
	 * Expired objects: uuids oldest expiry first, capped, each loaded without RBAC, multitenancy or files.
	 *
	 * @return void
	 */
	public function testExpiredReadsOldestFirstAndLoadsEach(): void {
		[$register, $schema] = $this->pair;
		$this->queuedRows    = [[['_uuid' => 'u-1'], ['_uuid' => 'u-2']]];
		$first  = new ObjectEntity();
		$second = new ObjectEntity();
		$this->magic->expects($this->exactly(2))->method('find')
			->willReturnCallback(
				static function (mixed ...$args) use ($register, $schema, $first, $second): ObjectEntity {
					self::assertSame([$register, $schema, false, false, false], array_slice($args, 1));
					return ($args[0] === 'u-1' ? $first : $second);
				}
			);

		$found = $this->store->expired(register: $register, schema: $schema, now: new DateTimeImmutable('2026-12-06 10:30:00'), limit: 25);

		$this->assertSame([$first, $second], $found);
		$this->assertSame(
			[
				...self::filter(),
				'#1 select(_uuid)',
				'#1 orderBy(_expires, ASC)',
				'#1 setMaxResults(25)',
				'#1 executeQuery()',
			],
			$this->queryLog
		);
	}

	/**
	 * A limit below one still reads one row.
	 *
	 * @return void
	 */
	public function testALimitBelowOneReadsOne(): void {
		[$register, $schema] = $this->pair;

		$this->assertSame([], $this->store->expired(register: $register, schema: $schema, now: new DateTimeImmutable('2026-12-06 10:30:00'), limit: 0));
		$this->assertContains('#1 setMaxResults(1)', $this->queryLog);
	}

	/**
	 * A row without a uuid is skipped unread; an object that cannot be loaded is skipped with a warning.
	 *
	 * @return void
	 */
	public function testUnloadableRowsAreSkipped(): void {
		[$register, $schema] = $this->pair;
		$this->queuedRows    = [[['_uuid' => ''], ['other' => 'x'], ['_uuid' => 'gone'], ['_uuid' => 'u-3']]];
		$kept = new ObjectEntity();
		$this->magic->expects($this->exactly(2))->method('find')
			->willReturnCallback(
				static function (string $uuid) use ($kept): ObjectEntity {
					if ($uuid === 'gone') {
						throw new RuntimeException('no such row');
					}

					return $kept;
				}
			);
		$this->logger->expects($this->once())->method('warning')
			->with('[ExpiredObjectSweep] object gone not loadable: no such row', ['app' => 'openregister']);

		$found = $this->store->expired(register: $register, schema: $schema, now: new DateTimeImmutable('2026-12-06 10:30:00'), limit: 10);

		$this->assertSame([$kept], $found);
	}

	/**
	 * The count runs the same filter and answers the counted number as an int.
	 *
	 * @return void
	 */
	public function testCountExpiredCountsTheSameRows(): void {
		[$register, $schema] = $this->pair;
		$this->queuedRows    = [[['expired' => '17']]];

		$count = $this->store->countExpired(register: $register, schema: $schema, now: new DateTimeImmutable('2026-12-06 10:30:00'));

		$this->assertSame(17, $count);
		$this->assertSame(
			[
				...self::filter(),
				'#1 func.count(*, expired)',
				'#1 select(count(*, expired))',
				'#1 executeQuery()',
			],
			$this->queryLog
		);
	}

	/**
	 * A catalog handing out the given register, schema and magic-table mappers.
	 *
	 * @param RegisterMapperInterface $registers The register mapper.
	 * @param SchemaMapperInterface   $schemas   The schema mapper.
	 * @param MagicMapperInterface    $magic     The magic-table mapper.
	 *
	 * @return RegisterSchemaCatalogInterface
	 */
	private function catalog(RegisterMapperInterface $registers, SchemaMapperInterface $schemas, MagicMapperInterface $magic): RegisterSchemaCatalogInterface {
		$catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		$catalog->method('tables')->willReturn($magic);
		return $catalog;
	}
}
