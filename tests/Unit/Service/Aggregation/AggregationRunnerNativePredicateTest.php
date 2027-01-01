<?php

/**
 * Characterisation tests for the native-SQL predicates AggregationRunner adds.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\Aggregation\NativeAggregationQuery;
use OCA\OpenRegister\Service\Aggregation\NativeAggregationRequest;
use OCA\OpenRegister\Service\Aggregation\NativeFilterColumn;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Pins that buildNativeWhere() applies the shared draft lens with the
 * caller's binding (the lens itself is pinned in ScanListLensesTest), and
 * addOperatorPredicates() for every operator it knows, in map order, plus one
 * it does not.
 */
class AggregationRunnerNativePredicateTest extends TestCase {

	/**
	 * An organisation handler that puts no boundary on the scan.
	 *
	 * @return MagicOrganizationHandler
	 */
	private function organisationHandler(): MagicOrganizationHandler {
		$handler = $this->createMock(MagicOrganizationHandler::class);
		$handler->method('resolveOrganizationScope')->willReturn(['mode' => OrganisationScopeResolverInterface::SCOPE_ALL, 'uuids' => []]);

		return $handler;
	}

	/**
	 * A runner whose session holds the given user id (null: nobody signed in).
	 *
	 * @param string|null $uid           The caller's id.
	 * @param bool        $statusMissing Whether the table lacks the `_status` column.
	 *
	 * @return AggregationRunner
	 */
	private function runner(?string $uid, bool $statusMissing = false): AggregationRunner {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->with('register_1_schema_2')->willReturn($statusMissing === true ? ['_status'] : ['_other']);
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->method('getMetadataColumnHealer')->willReturn($healer);

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		return new AggregationRunner(
			sources: new AggregationSources(
				catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $magicMapper),
				db: $this->createMock(IDBConnection::class)
			),
			cache: $this->createMock(AggregationCache::class),
			access: new AggregationAccess(
				permissionHandler: $this->createMock(PermissionHandler::class),
				organizationHandler: $this->organisationHandler()
			),
			caller: new AggregationCaller(
				userSession: $userSession,
				organisationService: $this->createMock(OrganisationService::class),
				placeholders: new PlaceholderResolver($userSession)
			),
			presentation: new AggregationPresentation(
				translationHandler: $this->createMock(TranslationHandler::class),
				languageService: $this->createMock(LanguageService::class)
			)
		);
	}

	private function query(): NativeAggregationQuery {
		return new NativeAggregationQuery(platform: 'postgres', quote: '"', tableName: 'register_1_schema_2', metric: 'count');
	}

	/**
	 * Run buildNativeWhere() and return the WHERE clause and its bindings.
	 *
	 * @param AggregationRunner $runner The runner.
	 *
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function lifecyclePredicates(AggregationRunner $runner): array {
		$query = $this->query();
		(new ReflectionMethod(AggregationRunner::class, 'buildNativeWhere'))->invoke($runner, $query, new NativeAggregationRequest(register: new Register(), schema: new Schema(), spec: ['rowRbac' => false]));

		return [$query->whereSql(), $query->bindings()];
	}

	public function testTheDraftLensIsLeftOutWithoutAStatusColumn(): void {
		[$sql, $bindings] = $this->lifecyclePredicates($this->runner(uid: 'alice', statusMissing: true));

		$this->assertStringContainsString('_deleted', $sql);
		$this->assertStringNotContainsString('_status', $sql);
		$this->assertSame([], $bindings);
	}

	public function testTheDraftLensBindsTheSignedInCaller(): void {
		[$named, $bindings] = $this->lifecyclePredicates($this->runner(uid: 'alice'));
		[$anonymous, $anonymousBindings] = $this->lifecyclePredicates($this->runner(uid: null));

		$this->assertStringEndsWith(' OR _owner = ?)', $named);
		$this->assertSame(['alice'], $bindings);
		$this->assertStringContainsString('_status', $anonymous);
		$this->assertSame([], $anonymousBindings);
	}

	public function testOperatorPredicatesFollowTheMapOrder(): void {
		$query = $this->query();
		$target = new NativeFilterColumn(query: $query, column: '"c"');
		(new ReflectionMethod(AggregationRunner::class, 'addOperatorPredicates'))->invoke(
			$this->runner(uid: null),
			$target,
			['isnull' => true, 'gte' => 1, 'like' => 'x', 'in' => 'not-a-list', 'lt' => 5, 'isnull ' => 1, 'ne' => 'z', 'gt' => 0, 'lte' => 9]
		);
		$query->where(predicate: 'END');
		$sql = $query->whereSql();

		$this->assertStringStartsWith('"c" IS NULL AND "c" >= ? AND ', $sql);
		$this->assertStringEndsWith(' AND "c" < ? AND "c" <> ? AND "c" > ? AND "c" <= ? AND END', $sql);
		$this->assertStringNotContainsString('like', $sql);
		$this->assertSame(['1', '5', 'z', '0', '9'], array_slice($query->bindings(), -5));
	}

	/**
	 * Scenario: Range filter with placeholder binding.
	 *
	 * A declared `gte: $startOfMonth` is resolved to the first day of the current month
	 * before it is bound, and the native SQL carries the comparison on the column.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 *
	 * @return void
	 */
	public function testARangeFilterBindsThePlaceholderToTheStartOfTheMonth(): void {
		$runner   = $this->runner(uid: 'alice');
		$caller   = (new \ReflectionProperty(AggregationRunner::class, 'caller'))->getValue($runner);
		$resolved = $caller->placeholders->resolveArray(['created_at' => ['gte' => '$startOfMonth']]);

		$query = $this->query();
		(new ReflectionMethod(AggregationRunner::class, 'addNativeFilterPredicates'))->invoke($runner, $query, $resolved);

		$this->assertSame(expected: '"created_at" >= ?', actual: $query->whereSql());
		$this->assertCount(expectedCount: 1, haystack: $query->bindings());
		$this->assertMatchesRegularExpression(pattern: '/^' . date('Y-m') . '-01T00:00:00/', string: $query->bindings()[0]);
	}//end testARangeFilterBindsThePlaceholderToTheStartOfTheMonth()

	public function testAnIsnullFalseOperatorAsksForAValue(): void {
		$query = $this->query();
		(new ReflectionMethod(AggregationRunner::class, 'addOperatorPredicates'))->invoke(
			$this->runner(uid: null),
			new NativeFilterColumn(query: $query, column: '"c"'),
			['isnull' => false]
		);

		$this->assertSame('"c" IS NOT NULL', $query->whereSql());
		$this->assertSame([], $query->bindings());
	}

	/**
	 * Run addNativeFilterPredicates() for a filter over a schema declaring the given properties.
	 *
	 * @param array<string, mixed> $filter     The filter map.
	 * @param array<string, mixed> $properties The schema's declared properties.
	 *
	 * @return NativeAggregationQuery The query with the filter's predicates.
	 */
	private function filtered(array $filter, array $properties): NativeAggregationQuery {
		$schema = new Schema();
		$schema->setProperties($properties);
		$query = $this->query();
		$keyed = (new ReflectionMethod(AggregationRunner::class, 'identifierFilterKeys'))->invoke(null, $filter, $schema);
		(new ReflectionMethod(AggregationRunner::class, 'addNativeFilterPredicates'))->invoke($this->runner(uid: null), $query, $keyed);

		return $query;
	}

	/**
	 * An `id` the schema does not declare selects on the `_uuid` column.
	 *
	 * @return void
	 */
	public function testAnUndeclaredIdFilterSelectsOnTheUuidColumn(): void {
		$query = $this->filtered(filter: ['id' => 'abc-123'], properties: ['title' => ['type' => 'string']]);

		$this->assertSame(expected: '"_uuid" = ?', actual: $query->whereSql());
		$this->assertSame(expected: ['abc-123'], actual: $query->bindings());
	}

	/**
	 * A `uuid` the schema does not declare selects on the `_uuid` column.
	 *
	 * @return void
	 */
	public function testAnUndeclaredUuidFilterSelectsOnTheUuidColumn(): void {
		$query = $this->filtered(filter: ['uuid' => 'abc-123'], properties: []);

		$this->assertSame(expected: '"_uuid" = ?', actual: $query->whereSql());
	}

	/**
	 * A declared `id` property keeps its own column, and other keys are snake-cased.
	 *
	 * @return void
	 */
	public function testADeclaredIdPropertyKeepsItsOwnColumn(): void {
		$query = $this->filtered(filter: ['id' => 'x', 'camelName' => 'y'], properties: ['id' => ['type' => 'string']]);

		$this->assertSame(expected: '"id" = ? AND "camel_name" = ?', actual: $query->whereSql());
	}
}//end class
