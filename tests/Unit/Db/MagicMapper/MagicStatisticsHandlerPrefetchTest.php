<?php

/**
 * MagicStatisticsHandler: a pair whose register cannot be read is left out of
 * the batched count, a memoised pair count is answered from the memo, and an
 * unknown metadata column is reported once.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator;
use OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableSql;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator::class)]
class MagicStatisticsHandlerPrefetchTest extends TestCase {

	/**
	 * A handler on the given catalog and logger.
	 *
	 * @param SchemaCatalogInterface $catalog The catalog.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @return MagicStatisticsHandler
	 */
	private function handler(SchemaCatalogInterface $catalog, LoggerInterface $logger): MagicStatisticsHandler {
		return new MagicStatisticsHandler(
			new MagicTableSql(db: $this->createMock(IDBConnection::class), config: $this->createMock(IConfig::class), logger: $logger),
			$catalog,
			$this->createMock(DateTimeNormalizerInterface::class),
			$this->createMock(SchemaTypeConverterInterface::class)
		);
	}//end handler()

	/**
	 * A pair whose register cannot be read is left out; the rest are counted in one batch.
	 *
	 * @return void
	 */
	public function testAnUnreadablePairIsLeftOutOfTheBatch(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			static function (string|int $id): Register {
				if ((int) $id === 99) {
					throw new Exception('gone');
				}

				$register = new Register();
				$register->setId((int) $id);
				return $register;
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (string|int $id): Schema {
				$schema = new Schema();
				$schema->setId((int) $id);
				return $schema;
			}
		);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);

		$handler = $this->handler(catalog: $catalog, logger: $this->createMock(LoggerInterface::class));
		$asked = [];
		$handler->setBatchCountCallback(
			static function (array $tables) use (&$asked): array {
				$asked = array_keys($tables);
				foreach ($tables as $table) {
					TestCase::assertInstanceOf(RegisterSchema::class, $table);
				}

				return ['1:10' => 3, '1:11' => 0];
			}
		);

		$counts = (new ReflectionMethod(MagicStatisticsHandler::class, 'prefetchCounts'))->invoke($handler, [[1, 10], [1, 11], [99, 10]], '');

		$this->assertSame(['1:10', '1:11'], $asked);
		$this->assertSame(['1:10' => 3, '1:11' => 0], $counts);
	}//end testAnUnreadablePairIsLeftOutOfTheBatch()

	/**
	 * A pair count already in the memo is answered from it, without reading anything.
	 *
	 * @return void
	 */
	public function testAMemoisedPairCountIsAnsweredFromTheMemo(): void {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->expects($this->never())->method('registers');
		$handler = $this->handler(catalog: $catalog, logger: $this->createMock(LoggerInterface::class));
		(new ReflectionProperty(MagicStatisticsHandler::class, 'pairCountMemo'))->setValue($handler, ['4:7' => 12]);

		$this->assertSame(12, (new ReflectionMethod(MagicStatisticsHandler::class, 'cachedPairCount'))->invoke($handler, [4, 7]));
	}//end testAMemoisedPairCountIsAnsweredFromTheMemo()

	/**
	 * An unknown metadata column is reported once per process.
	 *
	 * @return void
	 */
	public function testAnUnknownMetadataColumnIsReportedOnce(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');
		$rows = new MagicRowHydrator(
			logger: $logger,
			dateTimeNormalizer: $this->createMock(DateTimeNormalizerInterface::class),
			schemaTypeConverter: $this->createMock(SchemaTypeConverterInterface::class),
		);
		$skip = new ReflectionMethod(MagicRowHydrator::class, 'skipUnknownMetadataField');
		$field = '_unknown_'.bin2hex(random_bytes(4));

		$skip->invoke($rows, $field);
		$skip->invoke($rows, $field);
	}//end testAnUnknownMetadataColumnIsReportedOnce()
}//end class
