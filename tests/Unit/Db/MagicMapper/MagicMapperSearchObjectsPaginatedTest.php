<?php

/**
 * OpenRegister - the route MagicMapper::searchObjectsPaginated() takes and what it returns.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Support\MagicMapperFields;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionProperty;
use RuntimeException;
use Stringable;

/**
 * Pins, for each way into the method, the calls it makes with their arguments and
 * order, the log lines, and the response with timings recorded by key only.
 *
 * Expected values live in `fixtures/search-objects-paginated.php`, one entry per case.
 */
class MagicMapperSearchObjectsPaginatedTest extends TestCase {

	/**
	 * The calls made, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * Every case: the call arguments and, optionally, failures and stored objects.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function cases(): array {
		return [
			'no context'                         => ['search' => []],
			'register only'                      => ['search' => ['register' => 1]],
			'schema only'                        => ['search' => ['schema' => 2]],
			'single from @self'                  => ['search' => ['@self' => ['register' => 1, 'schema' => 2], '_limit' => 5], 'count' => ['x' => 1]],
			'single from underscore keys'        => ['search' => ['_register' => '1', '_schema' => '2']],
			'single from plain keys'             => ['search' => ['register' => 1, 'schema' => 2], 'rbac' => false, 'multitenancy' => false],
			'@self wins over underscore'         => ['search' => ['@self' => ['register' => 1, 'schema' => 2], '_register' => 9, '_schema' => 9]],
			'single register lookup fails'       => ['search' => ['register' => 404, 'schema' => 2]],
			'single schema lookup fails'         => ['search' => ['register' => 1, 'schema' => 404]],
			'single lookup fails with search'    => ['search' => ['register' => 404, 'schema' => 2, '_search' => 'x', '_ids' => ['u1']]],
			'schema list in @self'               => ['search' => ['@self' => ['schema' => [2, 3]], 'register' => 1]],
			'empty schema list'                  => ['search' => ['@self' => ['schema' => []], 'register' => 1]],
			'multi with registers'               => ['search' => ['_schemas' => [2, 3], '_registers' => ['1', '5']], 'ids' => ['a'], 'uses' => 'u'],
			'multi with one register'            => ['search' => ['@self' => ['schemas' => ['2']], 'register' => '1']],
			'multi registers win over register'  => ['search' => ['_schemas' => [2], 'register' => 1, '_registers' => [5]]],
			'multi empty registers list'         => ['search' => ['_schemas' => [2], 'register' => 1, '_registers' => []]],
			'multi without registers'            => ['search' => ['_schemas' => [2, 3]], 'activeOrg' => 'org-1'],
			'multi schemas not a list'           => ['search' => ['_schemas' => '2', 'register' => 1, 'schema' => 2]],
			'multi but a schema is named'        => ['search' => ['_schemas' => [2, 3], 'schema' => 2, 'register' => 1]],
			'ids'                                => ['search' => ['_ids' => ['u1', 'u2']], 'stored' => ['u1' => [1, 2], 'u2' => [5, 3]]],
			'ids with failed single lookup'      => ['search' => ['_ids' => ['u1'], 'register' => 404, 'schema' => 2], 'stored' => ['u1' => [1, 2]]],
			'empty ids'                          => ['search' => ['_ids' => []]],
			'relations'                          => ['search' => ['_relations_contains' => 'rel-1'], 'stored' => ['r1' => [1, 2]], 'rbac' => false],
			'relations with a register'          => ['search' => ['_relations_contains' => 'rel-1', 'register' => 1]],
			'relations empty'                    => ['search' => ['_relations_contains' => '']],
			'relations not a string'             => ['search' => ['_relations_contains' => ['rel-1']]],
			'text search'                        => ['search' => ['_search' => 'zaak', '_limit' => 3], 'count' => ['_search' => 'zaak']],
			'text search no pairs'               => ['search' => ['_search' => 'zaak'], 'pairs' => []],
			'text search blank'                  => ['search' => ['_search' => '   ']],
			'text search with a schema'          => ['search' => ['_search' => 'zaak', 'schema' => 2]],
			'ids before relations before search' => ['search' => ['_ids' => ['u1'], '_relations_contains' => 'r', '_search' => 's']],
		];
	}//end cases()

	/**
	 * Every case paired with its expected outcome.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function casesWithExpectations(): array {
		$expected = require __DIR__.'/fixtures/search-objects-paginated.php';
		$pairs    = [];
		foreach (self::cases() as $name => $case) {
			$pairs[$name] = [$case, $expected[$name] ?? ['missing expectation' => $name]];
		}

		return $pairs;
	}//end casesWithExpectations()

	/**
	 * The search takes the recorded route and answers the recorded response.
	 *
	 * @param array<string, mixed> $case     The case
	 * @param array<string, mixed> $expected The recorded calls and response
	 *
	 * @return void
	 */
	#[DataProvider('casesWithExpectations')]
	public function testSearchTakesTheRecordedRoute(array $case, array $expected): void {
		$this->assertSame($expected, $this->runCase(case: $case));
	}//end testSearchTakesTheRecordedRoute()

	/**
	 * Every case has a recorded expectation and every expectation a case.
	 *
	 * @return void
	 */
	public function testATextSearchLeavesOutTheTablesItMayNotRead(): void {
		$case = [
			'search'  => ['_search' => 'zaak'],
			'pairs'   => [['registerId' => 1, 'schemaId' => 2], ['registerId' => 1, 'schemaId' => 3]],
			'refused' => [2],
		];
		$this->runCase(case: $case);

		$across = array_values(array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'searchAcross ')));
		$this->assertCount(1, $across);
		$this->assertStringContainsString('"schema":"schema:3"', $across[0]);
		$this->assertStringNotContainsString('schema:2', $across[0]);
		$counts = array_values(array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countAcross ')));
		$this->assertCount(1, $counts);
		$this->assertStringContainsString('"schema":"schema:3"', $counts[0]);
		$this->assertStringNotContainsString('schema:2', $counts[0]);
	}//end testATextSearchLeavesOutTheTablesItMayNotRead()

	/**
	 * A text search across every table passes the caller's RBAC and multitenancy flags to the search and to its one count across the tables.
	 *
	 * @return void
	 */
	public function testATextSearchCarriesTheCallersFlags(): void {
		$case = [
			'search'       => ['_search' => 'zaak'],
			'count'        => ['_search' => 'zaak'],
			'pairs'        => [['registerId' => 1, 'schemaId' => 2], ['registerId' => 1, 'schemaId' => 3]],
			'rbac'         => false,
			'multitenancy' => false,
		];
		$result = $this->runCase(case: $case);

		$across = array_values(array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'searchAcross ')));
		$this->assertCount(1, $across);
		$this->assertStringContainsString('"_rbac":false,"_multitenancy":false', $across[0]);
		// The total is one count across the same tables, not one count per table.
		$counts = array_values(array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countAcross ')));
		$this->assertCount(1, $counts);
		$this->assertSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countTable ')));
		foreach ($counts as $count) {
			$this->assertStringContainsString('"_rbac":false,"_multitenancy":false', $count);
		}

		$this->assertSame(['magic_mapper'], [$result['response']['@self']['source'] ?? null]);
		$this->assertSame([], $result['response']['ignoredFilters'] ?? null);
	}//end testATextSearchCarriesTheCallersFlags()

	/**
	 * A text search whose UNION counted its own total answers with it and runs no second count.
	 *
	 * @return void
	 */
	public function testATextSearchTakesTheTotalItsStatementCounted(): void {
		$case = [
			'search'     => ['_search' => 'zaak', '_limit' => 1],
			'count'      => ['_search' => 'zaak'],
			'pairs'      => [['registerId' => 1, 'schemaId' => 2], ['registerId' => 1, 'schemaId' => 3]],
			'unionTotal' => 41,
		];
		$result = $this->runCase(case: $case);

		$this->assertSame(41, $result['response']['total']);
		$this->assertSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countAcross ')));
		$this->assertSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countTable ')));
	}//end testATextSearchTakesTheTotalItsStatementCounted()

	/**
	 * A text search no table holds answers from its one UNION statement with total 0 and runs no count.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#scenario-a-search-without-hits-runs-no-count-statement
	 *
	 * @return void
	 */
	public function testASearchWithoutHitsRunsNoCountStatement(): void {
		$case = [
			'search'     => ['_search' => 'case', '_limit' => 20],
			'count'      => ['_search' => 'case'],
			'pairs'      => [['registerId' => 1, 'schemaId' => 2], ['registerId' => 1, 'schemaId' => 3]],
			'unionTotal' => 0,
			'noRows'     => true,
		];
		$result = $this->runCase(case: $case);

		$this->assertSame(0, $result['response']['total']);
		$this->assertSame([], $result['response']['results']);
		$this->assertCount(1, array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'searchAcross ')));
		$this->assertSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countAcross ')));
		$this->assertSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countTable ')));
	}//end testASearchWithoutHitsRunsNoCountStatement()

	/**
	 * A text search that filters on a property is counted per table, before the search, whatever its statement counted.
	 *
	 * The per-table count is what refuses a filter on an encrypted property;
	 * the raw UNION arms do not repeat that refusal.
	 *
	 * @return void
	 */
	public function testAFilteredTextSearchIsCountedPerTableFirst(): void {
		$case = [
			'search'     => ['_search' => 'zaak', 'title' => 'x', '_limit' => 1],
			'count'      => ['_search' => 'zaak', 'title' => 'x'],
			'pairs'      => [['registerId' => 1, 'schemaId' => 2], ['registerId' => 1, 'schemaId' => 3]],
			'unionTotal' => 41,
		];
		$result = $this->runCase(case: $case);

		$this->assertSame(25, $result['response']['total']);
		$this->assertSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countAcross ')));
		$order = array_values(array_map(static fn (string $call): string => strtok($call, ' '), array_filter($this->calls, static fn (string $call): bool => preg_match('/^(countTable|searchAcross) /', $call) === 1)));
		$this->assertSame(['countTable', 'countTable', 'searchAcross'], $order);
	}//end testAFilteredTextSearchIsCountedPerTableFirst()

	/**
	 * A text search filtering on an encrypted property is refused by the per-table count, before any search runs.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#scenario-a-filter-on-an-encrypted-property-is-still-refused
	 *
	 * @return void
	 */
	public function testAFilterOnAnEncryptedPropertyIsStillRefusedBeforeTheSearch(): void {
		$case = [
			'search'     => ['_search' => 'e', 'title' => 'x', '_limit' => 1],
			'count'      => ['_search' => 'e', 'title' => 'x'],
			'pairs'      => [['registerId' => 1, 'schemaId' => 2], ['registerId' => 1, 'schemaId' => 3]],
			'unionTotal' => 41,
			'encrypted'  => 'title',
		];

		try {
			$this->runCase(case: $case);
			$this->fail('A filter on an encrypted property was not refused');
		} catch (\OCA\OpenRegister\Exception\EncryptedFieldFilterException $refusal) {
			$this->assertSame('title', $refusal->getProperty());
		}

		$this->assertNotSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'countTable ')));
		$this->assertSame([], array_filter($this->calls, static fn (string $call): bool => str_starts_with($call, 'searchAcross ')));
	}//end testAFilterOnAnEncryptedPropertyIsStillRefusedBeforeTheSearch()

	/**
	 * A `_where` tree counts as a property filter; metadata and `_`-prefixed keys do not.
	 *
	 * @return void
	 */
	public function testWhatCountsAsFilteringOnProperties(): void {
		$method = new \ReflectionMethod(MagicMapper::class, 'filtersOnProperties');

		$this->assertFalse($method->invoke(null, ['_search' => 'a', '_limit' => 5, '@self' => ['schema' => [2]], '_rbac' => true]));
		$this->assertTrue($method->invoke(null, ['_search' => 'a', 'title' => 'x']));
		$this->assertTrue($method->invoke(null, ['_search' => 'a', '_where' => '{"and":[]}']));
		$this->assertTrue($method->invoke(null, [0 => 'x']));
	}//end testWhatCountsAsFilteringOnProperties()

	public function testEveryCaseIsRecorded(): void {
		$expected = require __DIR__.'/fixtures/search-objects-paginated.php';
		$this->assertSame(array_keys(self::cases()), array_keys($expected));
	}//end testEveryCaseIsRecorded()

	/**
	 * Run one case: the calls, the log lines and the response.
	 *
	 * @param array<string, mixed> $case The case
	 *
	 * @return array<string, mixed>
	 */
	public function runCase(array $case): array {
		$this->calls = [];
		$logger      = new class extends AbstractLogger {
			/**
			 * The logged levels, messages and context.
			 *
			 * @var list<string>
			 */
			public array $lines = [];

			/**
			 * Record a log line.
			 *
			 * @param mixed             $level   The level
			 * @param string|Stringable $message The message
			 * @param array             $context The context
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context=[]): void {
				unset($context['file'], $context['line']);
				$this->lines[] = $level.': '.$message.' '.json_encode($context);
			}//end log()
		};

		$response = $this->mapper(case: $case, logger: $logger)->searchObjectsPaginated(
			searchQuery: $case['search'],
			countQuery: ($case['count'] ?? []),
			_activeOrgUuid: ($case['activeOrg'] ?? null),
			_rbac: ($case['rbac'] ?? true),
			_multitenancy: ($case['multitenancy'] ?? true),
			ids: ($case['ids'] ?? null),
			uses: ($case['uses'] ?? null)
		);

		return ['calls' => $this->calls, 'log' => $logger->lines, 'response' => $this->withoutTimings(value: $response)];
	}//end runCase()

	/**
	 * The rows of a cross-table search: none without tables, else the stored rows or a marker.
	 *
	 * @param array                     $pairs  The searched tables
	 * @param array<string, ObjectEntity> $stored The stored rows
	 *
	 * @return array
	 */
	private function acrossRows(array $pairs, array $stored): array {
		if ($pairs === []) {
			return [];
		}

		return (array_values($stored) ?: ['union-row']);
	}//end acrossRows()

	/**
	 * A mapper whose table-level calls are recorded and answered by the case.
	 *
	 * @param array<string, mixed> $case   The case
	 * @param AbstractLogger       $logger The logger
	 *
	 * @return MagicMapper
	 */
	private function mapper(array $case, AbstractLogger $logger): MagicMapper {
		$mapper = $this->getMockBuilder(MagicMapper::class)
			->disableOriginalConstructor()
			->onlyMethods(
				methods: [
					'searchObjectsInRegisterSchemaTable',
					'countObjectsInRegisterSchemaTable',
					'getIgnoredFilters',
					'findMultipleAcrossAllMagicTables',
					'findByRelationAcrossAllMagicTables',
					'searchAcrossMultipleTables',
					'countAcrossMultipleTables',
					'getAllRegisterSchemaPairs',
				]
			)
			->getMock();

		$stored = $this->storedObjects(stored: ($case['stored'] ?? []));
		$mapper->method('searchObjectsInRegisterSchemaTable')->willReturnCallback(
			fn (RegisterSchema $table, array $query): array => $this->record(
				name: 'searchTable',
				args: [$query, $table->register, $table->schema],
				answer: ['row-'.$table->schema->getId()]
			)
		);
		$mapper->method('countObjectsInRegisterSchemaTable')->willReturnCallback(
			function (...$args) use ($case): int {
				if (isset($case['encrypted']) === true && array_key_exists($case['encrypted'], $args[0]) === true) {
					$this->record(name: 'countTable', args: $args, answer: 0);
					throw new \OCA\OpenRegister\Exception\EncryptedFieldFilterException(property: $case['encrypted']);
				}

				return $this->record(name: 'countTable', args: $args, answer: (10 + (int)$args[2]->getId()));
			}
		);
		$mapper->method('getIgnoredFilters')->willReturnCallback(
			fn (): array => $this->record(name: 'getIgnoredFilters', args: [], answer: ['colour'])
		);
		$mapper->method('findMultipleAcrossAllMagicTables')->willReturnCallback(
			fn (...$args): array => $this->record(name: 'findMultiple', args: $args, answer: array_values($stored))
		);
		$mapper->method('findByRelationAcrossAllMagicTables')->willReturnCallback(
			fn (...$args): array => $this->record(name: 'findByRelation', args: $args, answer: array_values($stored))
		);
		$mapper->method('searchAcrossMultipleTables')->willReturnCallback(
			function (...$args) use ($mapper, $case, $stored): array {
				if (array_key_exists('unionTotal', $case) === true) {
					// The single-statement UNION path records the total it counted.
					(new \ReflectionMethod(MagicMapper::class, 'requestMemo'))->invoke($mapper)->unionRowTotal = ($case['unionTotal']);
				}

				$rows = $this->acrossRows(pairs: $args[1], stored: $stored);
				if (($case['noRows'] ?? false) === true) {
					$rows = [];
				}

				return $this->record(name: 'searchAcross', args: $args, answer: $rows);
			}
		);
		$mapper->method('countAcrossMultipleTables')->willReturnCallback(
			fn (...$args): int => $this->record(name: 'countAcross', args: $args, answer: (10 * count($args[1])))
		);
		$mapper->method('getAllRegisterSchemaPairs')->willReturnCallback(
			fn (): array => $this->record(
				name: 'getAllRegisterSchemaPairs',
				args: [],
				answer: ($case['pairs'] ?? [['registerId' => 1, 'schemaId' => 2], ['registerId' => 1, 'schemaId' => 404]])
			)
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willThrowException(new RuntimeException('no database'));
		// The row probe of a global text search finds a row in every table, so no pair is left out.
		$db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));
		$db->method('prepare')->willReturnCallback(
			function (): IPreparedStatement {
				$rows = [['probe_index' => '0'], ['probe_index' => '1']];
				$stmt = $this->createMock(IPreparedStatement::class);
				$stmt->method('execute')->willReturn($this->createMock(IResult::class));
				$stmt->method('fetch')->willReturnCallback(
					function () use (&$rows) {
						return (array_shift($rows) ?? false);
					}
				);
				return $stmt;
			}
		);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturn('oc_');
		$rbac = $this->createMock(MagicRbacHandler::class);
		$rbac->method('isAdmin')->willReturn(true);

		$collaborators = [
			'db'             => $db,
			'config'         => $config,
			'logger'         => $logger,
			'registerMapper' => $this->registerMapper(),
			'schemaMapper'   => $this->schemaMapper(),
			'rbacHandler'    => $rbac,
			'container'      => $this->container(refused: ($case['refused'] ?? [])),
		];
		foreach ($collaborators as $name => $value) {
			MagicMapperFields::set($name, $mapper, $value);
		}

		return $mapper;
	}//end mapper()

	/**
	 * A container that hands out a doelbinding guard which refuses only the given schemas.
	 *
	 * @param array<int, int> $refused The ids of the schemas a read may not run on.
	 *
	 * @return ContainerInterface
	 */
	private function container(array $refused): ContainerInterface {
		$guard = $this->createMock(PurposeGuard::class);
		$guard->method('allows')->willReturnCallback(
			static fn ($register, $schema): bool => in_array($schema->getId(), $refused, true) === false
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id) => ($id === ReadPurposeGuardInterface::class) ? $guard : null);

		return $container;
	}//end container()

	/**
	 * Record a call and return its answer.
	 *
	 * @param string $name   The call
	 * @param array  $args   Its arguments
	 * @param mixed  $answer The answer
	 *
	 * @return mixed
	 */
	private function record(string $name, array $args, mixed $answer): mixed {
		$this->calls[] = $name.' '.json_encode($this->describe(value: $args));
		return $answer;
	}//end record()

	/**
	 * A value with registers, schemas and objects reduced to their ids.
	 *
	 * @param mixed $value The value
	 *
	 * @return mixed
	 */
	private function describe(mixed $value): mixed {
		if ($value instanceof Register) {
			return 'register:'.$value->getId();
		}

		if ($value instanceof Schema) {
			return 'schema:'.$value->getId();
		}

		if ($value instanceof ObjectEntity) {
			return 'object:'.$value->getUuid();
		}

		if (is_array($value) === true) {
			return array_map(fn ($item) => $this->describe(value: $item), $value);
		}

		return $value;
	}//end describe()

	/**
	 * The response with every `*_ms` timing replaced by a marker.
	 *
	 * @param mixed $value The response
	 *
	 * @return mixed
	 */
	private function withoutTimings(mixed $value): mixed {
		if (is_array($value) === false) {
			return $this->describe(value: $value);
		}

		foreach ($value as $key => $item) {
			$value[$key] = $this->withoutTimings(value: $item);
			if (is_string($key) === true && str_ends_with($key, '_ms') === true) {
				$this->assertTrue(is_int($item) === true || is_float($item) === true, $key . ' is a measured time');
				$value[$key] = '<ms>';
			}
		}

		return $value;
	}//end withoutTimings()

	/**
	 * Objects stored across tables, keyed by uuid, each in a register and schema.
	 *
	 * @param array<string, array{0: int, 1: int}> $stored Uuid => [register id, schema id]
	 *
	 * @return array<string, ObjectEntity>
	 */
	private function storedObjects(array $stored): array {
		$objects = [];
		foreach ($stored as $uuid => [$registerId, $schemaId]) {
			$object = new ObjectEntity();
			$object->setUuid($uuid);
			$object->setRegister((string)$registerId);
			$object->setSchema((string)$schemaId);
			$objects[$uuid] = $object;
		}

		return $objects;
	}//end storedObjects()

	/**
	 * A register mapper that knows registers 1 and 5 (each holding schemas 2 and 3) and fails on others.
	 *
	 * @return RegisterMapper
	 */
	private function registerMapper(): RegisterMapper {
		$mapper = $this->createMock(RegisterMapper::class);
		$mapper->method('find')->willReturnCallback(
			function (...$args): Register {
				$this->calls[] = 'register find '.json_encode($args);
				$id = (int)$args[0];
				if (in_array($id, [1, 5], true) === false) {
					throw new RuntimeException('no register '.$id);
				}

				$register = new Register();
				$register->setId($id);
				$register->setTitle('register '.$id);
				$register->setSchemas([2, 3]);

				return $register;
			}
		);

		return $mapper;
	}//end registerMapper()

	/**
	 * A schema mapper that knows schemas 2 and 3 and fails on others.
	 *
	 * @return SchemaMapper
	 */
	private function schemaMapper(): SchemaMapper {
		$mapper = $this->createMock(SchemaMapper::class);
		$mapper->method('find')->willReturnCallback(
			function (...$args): Schema {
				$this->calls[] = 'schema find '.json_encode($args);
				$id = (int)$args[0];
				if (in_array($id, [2, 3], true) === false) {
					throw new RuntimeException('no schema '.$id);
				}

				$schema = new Schema();
				$schema->setId($id);
				$schema->setTitle('schema '.$id);

				return $schema;
			}
		);

		return $mapper;
	}//end schemaMapper()
}//end class
