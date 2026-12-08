<?php

declare(strict_types=1);

/**
 * The retention scan loads every register's schemas in one read before it resolves the pairs.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 *
 * @spec openspec/changes/retention-sources-in-one-read/tasks.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\RetentionRowScanner;
use OCA\OpenRegister\Service\Archival\RetentionScanStores;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * RetentionRowScanner reads the schemas of all registers with one preloadFiltered() call.
 */
class RetentionRowScannerPreloadTest extends TestCase {

	/** @var array<int, string> The schema mapper calls, in order. */
	private array $calls = [];

	/** @var array<int, array{0: string, 1: string}> Every log call (level, message). */
	private array $logged = [];

	/**
	 * A scanner over registers 8 (schemas 1, 3, "4", 1, "not-an-id") and 9 (schemas 4, 5), all tables empty.
	 *
	 * @param bool $preloadFails Whether the bulk read throws.
	 *
	 * @return RetentionRowScanner The scanner.
	 */
	private function scanner(bool $preloadFails): RetentionRowScanner {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->emptyQueryBuilder());

		$first = new Register();
		$first->setId(8);
		$first->setSchemas([1, 3, '4', 1, 'not-an-id']);
		$second = new Register();
		$second->setId(9);
		$second->setSchemas([4, 5]);
		$registerMapper = $this->createMock(RegisterMapperInterface::class);
		$registerMapper->method('findAll')->willReturn([$first, 'not a register', $second]);

		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$schemaMapper->method('preloadFiltered')->willReturnCallback(
			function (array $ids) use ($preloadFails): void {
				$this->calls[] = 'preloadFiltered ' . json_encode($ids);
				if ($preloadFails === true) {
					throw new Exception('bulk read down');
				}
			}
		);
		$schemaMapper->method('find')->willReturnCallback(
			function ($id): Schema {
				$this->calls[] = 'find ' . (string) $id;
				$schema = new Schema();
				$schema->setId((int) $id);
				return $schema;
			}
		);

		$objectMapper = $this->createMock(MagicMapperInterface::class);
		$objectMapper->method('tableExistsForRegisterSchema')->willReturn(true);
		$objectMapper->method('getTableNameForRegisterSchema')->willReturnCallback(
			static fn (Register $register, Schema $schema): string => 'magic_' . $register->getId() . '_' . $schema->getId()
		);
		$objectMapper->method('find')->willReturn(new ObjectEntity());

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'info', 'error', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(
				function ($message) use ($level): void {
					$this->logged[] = [$level, (string) $message];
				}
			);
		}

		return new RetentionRowScanner(
			stores: new RetentionScanStores(
				db: $db,
				catalog: new SchemaCatalog(registers: $registerMapper, schemas: $schemaMapper, tables: $objectMapper)
			),
			logger: $logger
		);
	}//end scanner()

	/**
	 * A query builder whose every query answers no rows.
	 *
	 * @return IQueryBuilder The builder.
	 */
	private function emptyQueryBuilder(): IQueryBuilder {
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		foreach (['select', 'from', 'where', 'andWhere', 'orderBy', 'setFirstResult', 'setMaxResults'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([]);
		$result->method('fetch')->willReturn(false);
		$qb->method('executeQuery')->willReturn($result);
		return $qb;
	}//end emptyQueryBuilder()

	public function testTheSchemasOfEveryRegisterAreReadOnceBeforeAnyFind(): void {
		$result = $this->scanner(preloadFails: false)->scan(static fn (): bool => true);

		$this->assertSame(0, $result['scanned']);
		$this->assertSame('preloadFiltered [1,3,4,5]', $this->calls[0]);
		$this->assertSame(1, count(array_filter($this->calls, static fn (string $c): bool => str_starts_with($c, 'preloadFiltered'))));
		// The finds still run per pair, in the registers' order (answered from memory by the real mapper).
		$this->assertSame(['find 1', 'find 3', 'find 4', 'find 1', 'find 0', 'find 4', 'find 5'], array_slice($this->calls, 1));
		$this->assertSame([], $this->logged);
	}//end testTheSchemasOfEveryRegisterAreReadOnceBeforeAnyFind()

	public function testAFailedBulkReadLeavesEverySchemaToItsOwnFind(): void {
		$result = $this->scanner(preloadFails: true)->scan(static fn (): bool => true);

		$this->assertSame(0, $result['scanned']);
		$this->assertSame(['find 1', 'find 3', 'find 4', 'find 1', 'find 0', 'find 4', 'find 5'], array_slice($this->calls, 1));
		$this->assertSame(
			[['debug', '[RetentionRowScanner] Schema bulk read failed, reading each schema on its own: bulk read down']],
			$this->logged
		);
	}//end testAFailedBulkReadLeavesEverySchemaToItsOwnFind()
}//end class
