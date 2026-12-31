<?php

/**
 * Golden for MagicMapper::ultraFastBulkSave().
 *
 * Records, per scenario, every register and schema lookup, table check,
 * bulk upsert, log line and the result, so a decomposition keeps the
 * grouping of mixed-schema saves exactly. Re-record with UPDATE_GOLDEN=1.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand;
use OCA\OpenRegister\Db\MagicMapper\MagicBulkSaveGroup;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverter;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * ultraFastBulkSave, recorded per scenario.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkSaveGroup::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicFacetHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicStatisticsHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\PropertyReadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowQueryApplier::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\BulkUpsertCommand::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkPropertyColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkRowPreparer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkTableColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicExpiredRowPurge::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPacketSizing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRowHydrator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchColumns::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchCore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicSearchSettings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCatalogQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUpsertLog::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundaryRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsEntityCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowExistsClause::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterApplication::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilterReading::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReadRefusal::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceJoins::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSqlParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowSubqueries::class)]
class MagicMapperUltraFastBulkSaveGoldenTest extends TestCase {

	private const FIXTURE = __DIR__ . '/fixtures/ultra-fast-bulk-save-golden.json';

	/**
	 * Everything the mapper did, in order.
	 *
	 * @var array<int, string>
	 */
	private array $trace = [];

	public function testUltraFastBulkSaveMatchesGolden(): void {
		$obj = static fn (string $id, $register, $schema): array => ['id' => $id, '@self' => array_filter(['register' => $register, 'schema' => $schema], static fn ($v) => $v !== null)];
		$scenarios = [
			'empty, no context' => [[], [], null, null],
			'one schema, given' => [[$obj('a', 1, 2)], [], 1, 2],
			'one schema, resolved' => [[$obj('a', 1, 2), $obj('b', 1, 2)], [], null, null],
			'mixed schemas' => [[$obj('a', 1, 2), $obj('b', 1, 3), $obj('c', 1, 2)], [], null, null],
			'mixed, given register' => [[$obj('a', 1, 2), $obj('b', 4, 3)], [], 7, null],
			'given register fills a missing one' => [[$obj('a', null, 2), $obj('b', 7, 2)], [], 7, null],
			'mixed, register from object only' => [[$obj('a', null, 2), $obj('b', 1, 3)], [], null, null],
			'mixed, unknown register' => [[$obj('a', 99, 2), $obj('b', 1, 3)], [], null, null],
			'mixed, unknown schema' => [[$obj('a', 1, 98), $obj('b', 1, 3)], [], null, null],
			'mixed, one without schema' => [[$obj('a', 1, 2), $obj('x', 1, null), $obj('b', 1, 3)], [], null, null],
			'without schema, one group' => [[$obj('a', 1, 2), $obj('x', 1, null)], [], null, null],
			'given schema, mixed objects' => [[$obj('a', 1, 2), $obj('b', 1, 3)], [], 1, 2],
			'updates only' => [[], [$obj('u', 1, 2)], 1, 2],
			'mixed with updates' => [[$obj('a', 1, 2), $obj('b', 1, 3)], [$obj('u', 1, 2)], null, null],
		];

		$actual = [];
		// The legacy update list (second column) is not read; it stays so the golden keeps its scenarios.
		foreach ($scenarios as $name => [$inserts, , $registerId, $schemaId]) {
			foreach ([true, false] as $preUpdate) {
				$this->trace = [];
				$outcome = [];
				try {
					$group           = new MagicBulkSaveGroup(insertObjects: $inserts, needsPreUpdateState: $preUpdate);
					$group->register = $registerId === null ? null : $this->register($registerId);
					$group->schema   = $schemaId === null ? null : $this->schema($schemaId);
					$result          = $this->mapper()->ultraFastBulkSaveGroup($group);
					$outcome['result'] = $result;
				} catch (Exception $e) {
					$outcome['thrown'] = get_class($e) . ': ' . $e->getMessage();
				}

				$outcome['trace'] = $this->trace;
				$actual[$name . ($preUpdate === true ? '' : ' / no pre-update state')] = $outcome;
			}
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
			$this->addToAssertionCount(1);
			return;
		}

		$expected = json_decode((string) file_get_contents(self::FIXTURE), true);
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name] ?? null, $name);
		}

		$this->assertSame(array_keys($expected), array_keys($actual));
	}//end testUltraFastBulkSaveMatchesGolden()

	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		return $register;
	}//end register()

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		return $schema;
	}//end schema()

	/**
	 * The mapper under test; ids 98 and 99 are not found.
	 *
	 * @return MagicMapper The mapper.
	 */
	private function mapper(): MagicMapper {
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturnCallback(
			function ($id): Register {
				$this->trace[] = 'find register ' . var_export($id, true);
				if ((int) $id === 99) {
					throw new Exception('no register');
				}

				return $this->register((int) $id);
			}
		);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturnCallback(
			function ($id): Schema {
				$this->trace[] = 'find schema ' . var_export($id, true);
				if ((int) $id === 98) {
					throw new Exception('no schema');
				}

				return $this->schema((int) $id);
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error', 'debug', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					unset($context['file'], $context['line']);
					$this->trace[] = $level . ' ' . $message . ' ' . json_encode($context);
				}
			);
		}

		$container = $this->createMock(ContainerInterface::class);
		$services = [
			DateTimeNormalizerInterface::class => $this->createMock(DateTimeNormalizer::class),
			ConditionMatcher::class => $this->createMock(ConditionMatcher::class),
			SchemaTypeConverterInterface::class => $this->createMock(SchemaTypeConverter::class),
		];
		$container->method('get')->willReturnCallback(static fn (string $id) => ($services[$id] ?? null));

		$mapper = $this->getMockBuilder(MagicMapper::class)
			->setConstructorArgs(
				[
					$this->createMock(IDBConnection::class),
					new MagicMapperLookups(
						$schemaMapper,
						$registerMapper,
						$container
					),
					new MagicMapperIdentity(
						$this->createMock(IUserSession::class),
						$this->createMock(IGroupManager::class),
						$this->createMock(IUserManager::class)
					),
					new MagicMapperRuntime(
						$this->createMock(IConfig::class),
						$this->createMock(IAppConfig::class),
						$this->createMock(IEventDispatcher::class),
						$logger
					),
				]
			)
			->onlyMethods(['ensureTableForRegisterSchema', 'bulkUpsert'])
			->getMock();

		$mapper->method('ensureTableForRegisterSchema')->willReturnCallback(
			function (Register $register, Schema $schema): bool {
				$this->trace[] = 'ensure table ' . $register->getId() . '_' . $schema->getId();
				return true;
			}
		);
		$mapper->method('bulkUpsert')->willReturnCallback(
			function (BulkUpsertCommand $command): array {
				[$objects, $tableName, $needsPreUpdateState] = [$command->objects, $command->tableName, $command->needsPreUpdateState];
				$ids = array_map(static fn (array $o): string => $o['id'], $objects);
				$this->trace[] = 'upsert ' . $tableName . ' ' . implode(',', $ids) . ' pre=' . var_export($needsPreUpdateState, true);
				return array_map(static fn (string $id): string => $tableName . ':' . $id, $ids);
			}
		);

		return $mapper;
	}//end mapper()
}//end class
