<?php

/**
 * A named aggregation binds the period a caller picks into its declared filter.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/aggregation-period-binding/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use OCA\OpenRegister\Service\Aggregation\AggregationPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Aggregation\AggregationRunner::class)]
#[CoversClass(\OCA\OpenRegister\Service\Aggregation\AggregationPeriod::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\MetricExpressionEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PlaceholderResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\CrossSchemaTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationPresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\AggregationSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\BooleanFilterValues::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\NativeAggregationRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\RequestedNarrowing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\ResultGrouping::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Aggregation\RowAggregation::class)]
class AggregationRunnerPeriodTest extends TestCase {

	/**
	 * The filter of the last read the runner made.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $readFilter = null;

	/**
	 * The filters the cache was asked for, one per run.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $cacheKeys = [];

	/**
	 * A schema declaring a count over a period.
	 *
	 * @return Schema The schema.
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('order');
		$schema->setProperties(['orderDate' => ['type' => 'string', 'format' => 'date']]);
		$schema->setConfiguration(
			[
				'x-openregister-aggregations' => [
					'inPeriod' => [
						'metric' => 'count',
						'filter' => ['orderDate' => ['gte' => '@period.from', 'lt' => '@period.to']],
					],
					'plain' => ['metric' => 'count'],
				],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * A register carrying the schema.
	 *
	 * @return Register The register.
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('shop');
		$register->setSchemas([7]);

		return $register;
	}//end register()

	/**
	 * A runner whose reads and cache lookups are recorded.
	 *
	 * @return AggregationRunner The runner.
	 */
	private function runner(): AggregationRunner {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturn(true);
		$propertyRbac = $this->createMock(PropertyRbacHandler::class);
		$propertyRbac->method('canReadProperty')->willReturn(true);

		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->method('callerQualifiesForAction')->willReturn(true);
		$magicMapper->method('findAllInRegisterSchemaTable')->willReturnCallback(
			function (RegisterSchema $table, ListQuery $listing): array {
				$this->readFilter = $listing->filters;
				return [];
			}
		);

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($this->register());
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($this->schema());
		$schemaMapper->method('findInIds')->willReturn($this->schema());

		// An unknown platform sends the run down the PHP fallback, which reads through the mapper.
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new \stdClass());

		$cache = $this->createMock(AggregationCache::class);
		$cache->method('get')->willReturnCallback(
			function ($slot): ?array {
				$this->cacheKeys[] = $slot->filter;
				return null;
			}
		);

		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $registerMapper, schemas: $schemaMapper, tables: $magicMapper),
					db: $db
				),
				cache: $cache
			),
			access: new AggregationAccess(
				permissionHandler: $permissions,
				organizationHandler: $this->createMock(MagicOrganizationHandler::class),
				propertyRbac: $propertyRbac,
				explicitReveal: new ExplicitReveal()
			),
			caller: new AggregationCaller(
				userSession: $session,
				organisationService: $this->createMock(OrganisationService::class),
				placeholders: new PlaceholderResolver($session)
			),
			presentation: new AggregationPresentation(
				translationHandler: $this->createMock(TranslationHandler::class),
				languageService: $this->createMock(LanguageService::class)
			)
		);
	}//end runner()

	/**
	 * Run the period aggregation with the given period.
	 *
	 * @param array<string, mixed> $period The caller's bounds.
	 *
	 * @return AggregationRunner The runner it ran on.
	 */
	private function runWith(array $period): AggregationRunner {
		$runner = $this->runner();
		$runner->run(
			ref: new NamedAggregationRef(register: 'shop', schema: 'order', name: 'inPeriod'),
			options: new NamedAggregationOptions(bypassRbac: false, period: $period)
		);

		return $runner;
	}//end runWith()

	/**
	 * A caller's period narrows the declared filter.
	 *
	 * @return void
	 */
	public function testACallersPeriodNarrowsADeclaredFilter(): void {
		$this->runWith(['from' => '2026-01-01', 'to' => '2026-04-01']);

		$this->assertSame(['gte' => '2026-01-01', 'lt' => '2026-04-01'], $this->cacheKeys[0]['filter']['orderDate'] ?? null);
	}//end testACallersPeriodNarrowsADeclaredFilter()

	/**
	 * A bound that is not an ISO-8601 date is refused and nothing runs.
	 *
	 * @return void
	 */
	public function testABoundThatIsNotADateIsRefused(): void {
		foreach (['2026-01-01; DROP TABLE x', '2026-02-30', '01/02/2026', '1 OR 1=1'] as $bad) {
			$this->readFilter = null;
			try {
				$this->runWith(['from' => $bad, 'to' => '2026-04-01']);
				$this->fail('the bound '.$bad.' was accepted');
			} catch (\InvalidArgumentException $e) {
				$this->assertStringContainsString('period.from', $e->getMessage());
			}

			$this->assertNull($this->readFilter, 'nothing ran');
		}
	}//end testABoundThatIsNotADateIsRefused()

	/**
	 * A missing bound is refused, not widened.
	 *
	 * @return void
	 */
	public function testAMissingBoundIsRefusedNotWidened(): void {
		foreach ([[], ['from' => '2026-01-01'], ['to' => '2026-04-01']] as $period) {
			$this->readFilter = null;
			try {
				$this->runWith($period);
				$this->fail('a run without both bounds went through');
			} catch (\InvalidArgumentException $e) {
				$expected = (isset($period['from']) === true) ? 'period.to' : 'period.from';
				$this->assertStringContainsString($expected, $e->getMessage());
			}

			$this->assertNull($this->readFilter, 'nothing ran');
		}
	}//end testAMissingBoundIsRefusedNotWidened()

	/**
	 * Two periods give two cache keys.
	 *
	 * @return void
	 */
	public function testTheCacheKeepsWindowsApart(): void {
		$this->runWith(['from' => '2026-01-01', 'to' => '2026-04-01']);
		$this->runWith(['from' => '2026-04-01', 'to' => '2026-07-01']);

		$this->assertCount(2, $this->cacheKeys);
		$this->assertNotSame($this->cacheKeys[0]['filter'], $this->cacheKeys[1]['filter']);
	}//end testTheCacheKeepsWindowsApart()

	/**
	 * A filter without placeholders is untouched and needs no period.
	 *
	 * @return void
	 */
	public function testAFilterWithoutPlaceholdersIsUnchanged(): void {
		$filter = ['status' => 'open', 'orderDate' => ['gte' => '2026-01-01']];

		$this->assertSame($filter, (new AggregationPeriod(bounds: []))->bind(filter: $filter));
		$period = new AggregationPeriod(bounds: ['from' => '2026-01-01T10:00:00Z']);
		$this->assertSame(['d' => ['2026-01-01T10:00:00Z']], $period->bind(filter: ['d' => ['@period.from']]));
	}//end testAFilterWithoutPlaceholdersIsUnchanged()
}//end class
