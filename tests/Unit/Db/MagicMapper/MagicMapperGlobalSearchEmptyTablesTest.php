<?php

/**
 * A plain text search across every table leaves out empty tables before loading registers and schemas.
 *
 * idPairsWithRows() runs the same `LIMIT 1` probe as pairsWithRows() on the id
 * pairs, so the registers and schemas of a table without rows are neither
 * loaded nor listed in the answer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-plain-text-search-across-many-tables-leaves-out-the-tables-without-rows
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

/**
 * Locks idPairsWithRows().
 */
#[CoversClass(MagicMapper::class)]
class MagicMapperGlobalSearchEmptyTablesTest extends TestCase {

	/**
	 * The SQL of every statement the connection double was asked to prepare.
	 *
	 * @var array<int, string>
	 */
	private array $prepared = [];

	/**
	 * Build a mapper whose probe answers with the given probe indexes.
	 *
	 * @param array<int, int> $holding The probe indexes that hold a row.
	 * @param bool            $fail    Whether the probe throws.
	 *
	 * @return MagicMapper The mapper.
	 */
	private function makeMapper(array $holding, bool $fail=false): MagicMapper {
		$db = $this->createMock(type: IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock(type: MySQLPlatform::class));
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($holding, $fail) {
				$this->prepared[] = $sql;
				$queue = array_map(fn (int $index): array => ['probe_index' => (string)$index], $holding);
				$stmt  = $this->createMock(type: IPreparedStatement::class);
				$stmt->method('execute')->willReturnCallback(
					function () use ($fail) {
						if ($fail === true) {
							throw new RuntimeException('probe unavailable');
						}

						return $this->createMock(type: IResult::class);
					}
				);
				$stmt->method('fetch')->willReturnCallback(
					function () use (&$queue) {
						if ($queue === []) {
							return false;
						}

						return array_shift($queue);
					}
				);

				return $stmt;
			}
		);

		$config = $this->createMock(type: IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');

		$reflection = new ReflectionClass(MagicMapper::class);
		$mapper     = $reflection->newInstanceWithoutConstructor();
		$values     = [
			'db'     => $db,
			'logger' => $this->createMock(type: LoggerInterface::class),
			'config' => $config,
		];
		foreach ($values as $name => $value) {
			$prop = $reflection->getProperty($name);
			$prop->setAccessible(true);
			$prop->setValue($mapper, $value);
		}

		return $mapper;
	}//end makeMapper()

	/**
	 * Three id pairs.
	 *
	 * @return array<int, array{registerId: int, schemaId: int}>
	 */
	private function idPairs(): array {
		return [
			['registerId' => 1, 'schemaId' => 1],
			['registerId' => 1, 'schemaId' => 2],
			['registerId' => 2, 'schemaId' => 3],
		];
	}//end idPairs()

	/**
	 * Call idPairsWithRows().
	 *
	 * @param MagicMapper $mapper  The mapper.
	 * @param array       $query   The query.
	 * @param array       $idPairs The id pairs.
	 *
	 * @return array The kept id pairs.
	 */
	private function idPairsWithRows(MagicMapper $mapper, array $query, array $idPairs): array {
		$method = new ReflectionMethod(MagicMapper::class, 'idPairsWithRows');
		return $method->invoke($mapper, $query, $idPairs);
	}//end idPairsWithRows()

	/**
	 * The `register_schema` names of id pairs.
	 *
	 * @param array $idPairs The id pairs.
	 *
	 * @return array<int, string>
	 */
	private function namesOf(array $idPairs): array {
		return array_map(fn (array $idPair): string => $idPair['registerId'].'_'.$idPair['schemaId'], $idPairs);
	}//end namesOf()

	public function testEmptyTablesAreLeftOutWithOneProbeStatement(): void {
		$mapper = $this->makeMapper(holding: [2, 0]);

		$kept = $this->idPairsWithRows(mapper: $mapper, query: ['_search' => 'e', '_limit' => 20], idPairs: $this->idPairs());

		$this->assertSame(expected: ['1_1', '2_3'], actual: $this->namesOf(idPairs: $kept));
		$this->assertCount(expectedCount: 1, haystack: $this->prepared);
		$this->assertStringContainsString(needle: '`oc_openregister_table_1_2`', haystack: $this->prepared[0]);
	}//end testEmptyTablesAreLeftOutWithOneProbeStatement()

	public function testNoTableHoldingRowsLeavesNoPair(): void {
		$mapper = $this->makeMapper(holding: []);

		$this->assertSame(expected: [], actual: $this->idPairsWithRows(mapper: $mapper, query: ['_search' => 'zzz'], idPairs: $this->idPairs()));
	}//end testNoTableHoldingRowsLeavesNoPair()

	public function testAQueryKeyOutsideTheSafeKeysKeepsEveryPairWithoutProbing(): void {
		$mapper = $this->makeMapper(holding: []);

		$kept = $this->idPairsWithRows(mapper: $mapper, query: ['_search' => 'e', 'secret' => 'x'], idPairs: $this->idPairs());

		$this->assertSame(expected: ['1_1', '1_2', '2_3'], actual: $this->namesOf(idPairs: $kept));
		$this->assertSame(expected: [], actual: $this->prepared);
	}//end testAQueryKeyOutsideTheSafeKeysKeepsEveryPairWithoutProbing()

	public function testAFailedProbeKeepsEveryPair(): void {
		$mapper = $this->makeMapper(holding: [], fail: true);

		$kept = $this->idPairsWithRows(mapper: $mapper, query: ['_search' => 'e'], idPairs: $this->idPairs());

		$this->assertSame(expected: ['1_1', '1_2', '2_3'], actual: $this->namesOf(idPairs: $kept));
	}//end testAFailedProbeKeepsEveryPair()

	public function testASinglePairIsNotProbed(): void {
		$mapper = $this->makeMapper(holding: []);

		$kept = $this->idPairsWithRows(mapper: $mapper, query: ['_search' => 'e'], idPairs: [['registerId' => 1, 'schemaId' => 1]]);

		$this->assertSame(expected: ['1_1'], actual: $this->namesOf(idPairs: $kept));
		$this->assertSame(expected: [], actual: $this->prepared);
	}//end testASinglePairIsNotProbed()
}//end class
