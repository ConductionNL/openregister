<?php

/**
 * Golden test for MagicMapper::findInTable().
 *
 * Records every query-builder call, the table-handler and access-control
 * calls, the log lines and the found object (or the exception) per
 * identifier, served rows, flags and table state, so a decomposition keeps
 * the exact lookup. Re-record with UPDATE_GOLDEN=1.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Exception\ObjectLookupFailedException;
use OCA\OpenRegister\Db\MagicMapper\ReadPosture;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups;
use OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime;
use OCA\OpenRegister\Db\MagicMapper\MagicSearchHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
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
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicPgTrgmProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicUnaccentProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\SearchFolding::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableIndexer::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicBulkHandler::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicObjectLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperLookups::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicTableTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\MagicMappingConfig::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchGrammar::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\EmptyTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacAccessCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacFilterCall::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\RbacResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\TextSearchConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicNotSuppliedColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\ReadPosture::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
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
class MagicMapperFindInTableGoldenTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const FIXTURE = __DIR__ . '/fixtures/find-in-table-golden.json';

	private array $events = [];

	private ?\Throwable $failure = null;

	private static function rowSets(): array {
		return [
			'none' => [],
			'one' => [['_id' => 7, '_uuid' => 'uuid-7', '_slug' => 'seven', '_name' => 'Seven']],
			'id beats slug' => [
				['_id' => 3, '_uuid' => 'uuid-3', '_slug' => '7'],
				['_id' => 7, '_uuid' => 'uuid-7', '_slug' => 'x'],
			],
			'two slugs' => [
				['_id' => 3, '_uuid' => 'uuid-3', '_slug' => 'seven'],
				['_id' => 4, '_uuid' => 'uuid-4', '_slug' => 'seven'],
			],
			'query fails' => 'fail',
		];
	}//end rowSets()

	private static function flags(): array {
		return [
			'defaults' => [true, true, false, false],
			'no rbac' => [false, true, false, false],
			'bypass' => [false, false, false, false],
			'bypass in org context' => [false, false, false, true],
			'with deleted' => [true, true, true, false],
		];
	}//end flags()

	public function testFindInRegisterSchemaTableMatchesGolden(): void {
		$actual = [];
		foreach (['exists', 'missing magic', 'missing plain'] as $table) {
			foreach ([7, '7', 'uuid-7', 'seven', '007'] as $identifier) {
				foreach (self::rowSets() as $rowName => $rows) {
					foreach (self::flags() as $flagName => $flags) {
						$name = "{$table} / " . var_export($identifier, true) . " / {$rowName} / {$flagName}";
						$actual[$name] = $this->find(setup: [$table, $rows], call: [$identifier, $flags]);
					}
				}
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
	}//end testFindInRegisterSchemaTableMatchesGolden()

	/**
	 * A found row is returned, an empty result and an absent table read as not found, and any other
	 * query failure is refused as a failed lookup rather than reported as a missing object.
	 *
	 * @return void
	 */
	public function testOnlyAnAbsentObjectReadsAsNotFound(): void {
		$call = [7, [false, false, false, false]];

		$found = $this->find(setup: ['exists', self::rowSets()['one']], call: $call);
		$this->assertSame([7, 'uuid-7', 'seven', 'Seven', '1', '2'], $found['found'] ?? null);

		$none = $this->find(setup: ['exists', []], call: $call);
		$this->assertSame('OCP\\AppFramework\\Db\\DoesNotExistException: Object not found in magic table', $none['thrown'] ?? null);

		$absent = $this->createMock(\OCP\DB\Exception::class);
		$absent->method('getReason')->willReturn(\OCP\DB\Exception::REASON_DATABASE_OBJECT_NOT_FOUND);
		$this->failure = $absent;
		$this->assertStringStartsWith(
			'OCP\\AppFramework\\Db\\DoesNotExistException',
			(string)($this->find(setup: ['exists', 'fail'], call: $call)['thrown'] ?? '')
		);

		$lost = $this->createMock(\OCP\DB\Exception::class);
		$lost->method('getReason')->willReturn(\OCP\DB\Exception::REASON_CONNECTION_LOST);
		$this->failure = $lost;
		$this->assertStringStartsWith(
			ObjectLookupFailedException::class,
			(string)($this->find(setup: ['exists', 'fail'], call: $call)['thrown'] ?? '')
		);

		$this->failure = null;
		$this->assertSame(
			ObjectLookupFailedException::class.': database refused',
			$this->find(setup: ['exists', 'fail'], call: $call)['thrown'] ?? null
		);
	}//end testOnlyAnAbsentObjectReadsAsNotFound()

	private function find(array $setup, array $call): array {
		[$table, $rows] = $setup;
		[$identifier, [$rbac, $multitenancy, $deleted, $orgContext]] = $call;
		$this->events = [];
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$this->queuedRows = [$rows === 'fail' ? [] : $rows];

		$mapper = $this->makeMapper(table: $table, fail: $rows === 'fail');

		$register = new Register();
		$register->setId(1);
		if ($table === 'missing magic') {
			$register->setConfiguration(['schemas' => ['2' => ['magicMapping' => true]]]);
		}

		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('golden');

		$outcome = [];
		try {
			$lookup = fn () => $mapper->findInTable(new RegisterSchema(register: $register, schema: $schema), new MagicIdentifierFind(identifier: $identifier, includeDeleted: $deleted), _rbac: $rbac, _multitenancy: $multitenancy);
			if ($orgContext === true) {
				$found = (new OrganisationContext())->run('org-a', $lookup);
			} else {
				$found = $lookup();
			}

			$outcome['found'] = [$found->getId(), $found->getUuid(), $found->getSlug(), $found->getName(), $found->getRegister(), $found->getSchema()];
		} catch (\Throwable $e) {
			$outcome['thrown'] = get_class($e) . ': ' . $e->getMessage();
		}

		$outcome['events'] = $this->events;
		$outcome['queries'] = $this->queryLog;
		return $outcome;
	}//end find()

	private function makeMapper(string $table, bool $fail): MagicMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			function () use ($fail): IQueryBuilder {
				$qb = $this->recordingBuilder();
				if ($fail === true) {
					$qb = $this->failingBuilder(qb: $qb);
				}

				return $qb;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug', 'info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					unset($context['file'], $context['line']);
					$this->events[] = ['log' => $level, 'message' => $message, 'context' => $context];
				}
			);
		}

		$mapper = new MagicMapper(
			$db,
			new MagicMapperLookups(
				$this->createMock(SchemaMapper::class),
				$this->createMock(RegisterMapper::class),
				$this->container()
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
			)
		);

		$tables = $this->createMock(MagicTableHandler::class);
		$tables->method('existsTableForRegisterSchema')->willReturnCallback(
			function () use ($table): bool {
				$this->events[] = ['tableExists' => $table];
				return $table === 'exists';
			}
		);
		$tables->method('ensureTargetTable')->willReturnCallback(
			function (MagicTableTarget $target, bool $force = false): bool {
				$this->events[] = ['ensureTable' => [$target->register->getId(), $target->schema->getId(), $force]];
				return true;
			}
		);
		$tables->method('getTableNameForRegisterSchema')->willReturn('oc_openregister_table_1_2');

		$search = $this->createMock(MagicSearchHandler::class);
		$search->method('applyAccessControlToQuery')->willReturnCallback(
			function (TableFilterRun $run, ReadPosture $posture): void {
				$qb    = $run->qb;
				$table = $run->table;
				$schema = $table->schema;
				$_rbac = $posture->rbac;
				$_multitenancy = $posture->multitenancy;
				$registerId = $table->registerId;
				$tableName = $table->tableName;
				$this->events[] = ['accessControl' => [$schema->getId(), $_rbac, $_multitenancy, $registerId, $tableName]];
			}
		);

		foreach (['tableHandler' => $tables, 'searchHandler' => $search] as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end makeMapper()

	private function container(): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): ?object => match ($id) {
				\OCA\OpenRegister\Service\DateTimeNormalizerInterface::class => $this->createMock(\OCA\OpenRegister\Service\DateTimeNormalizer::class),
				\OCA\OpenRegister\Service\ConditionMatcher::class => $this->createMock(\OCA\OpenRegister\Service\ConditionMatcher::class),
				\OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface::class => $this->createMock(\OCA\OpenRegister\Service\Object\SchemaTypeConverter::class),
				default => null,
			}
		);
		return $container;
	}//end container()

	private function failingBuilder(IQueryBuilder $qb): IQueryBuilder {
		$qb->method('executeQuery')->willThrowException($this->failure ?? new \RuntimeException('database refused'));
		return $qb;
	}//end failingBuilder()
}//end class
