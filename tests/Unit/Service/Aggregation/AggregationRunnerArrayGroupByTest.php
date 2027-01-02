<?php

/**
 * Grouping on an array-type property counts each element, not each whole array.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/aggregation-api/spec.md#requirement-grouping-on-an-array-property-counts-each-element
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganizationHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationCache;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Aggregation\AggregationAccess;
use OCA\OpenRegister\Service\Aggregation\AggregationCaller;
use OCA\OpenRegister\Service\Aggregation\AggregationPresentation;
use OCA\OpenRegister\Service\Aggregation\AggregationReads;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * No `covers` metadata, deliberately (see AggregationRunnerMultiValueFilterTest).
 */
class AggregationRunnerArrayGroupByTest extends TestCase {

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function characters(): array {
		return [
			['name' => 'Anna', 'side' => 'north', 'items' => ['sword', 'rope']],
			['name' => 'Bram', 'side' => 'south', 'items' => ['rope', 'rope']],
			['name' => 'Cees', 'side' => 'north', 'items' => []],
			['name' => 'Dirk', 'side' => 'south', 'items' => [['uuid' => 'u-lamp', 'name' => 'Lamp']]],
		];
	}

	public function testGroupingOnAnArrayCountsEachDistinctElement(): void {
		$result = $this->runner(platform: SqlitePlatform::class)->runAdhoc(
			register: $this->register(),
			schema: $this->schema(),
			query: AggregationQuery::create(metric: 'count', layout: new AggregationLayout(groupBy: ['field' => 'items']))
		);

		$this->assertSame('php-fallback', $result['backend'], 'SQL GROUP BY would group whole arrays, so the runner defers');
		$counts = [];
		foreach ($result['groups'] as $group) {
			$counts[json_encode($group['key'])] = $group['value'];
		}

		$this->assertSame(['"sword"' => 1, '"rope"' => 2, 'null' => 1, '"u-lamp"' => 1], $counts);
	}

	/**
	 * On PostgreSQL a group-by on an array field is a shape the SQL path cannot
	 * translate: no statement is prepared, the PHP runner computes the counts and
	 * the response says so.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#unsupported-input-shape-falls-back-to-the-php-runner
	 *
	 * @return void
	 */
	public function testOnPostgresAnUntranslatableShapeFallsBackToThePhpRunner(): void {
		$result = $this->runner(platform: PostgreSQLPlatform::class)->runAdhoc(
			register: $this->register(),
			schema: $this->schema(),
			query: AggregationQuery::create(metric: 'count', layout: new AggregationLayout(groupBy: ['field' => 'items']))
		);

		$this->assertSame('php-fallback', $result['backend']);
		$counts = [];
		foreach ($result['groups'] as $group) {
			$counts[json_encode($group['key'])] = $group['value'];
		}

		$this->assertSame(['"sword"' => 1, '"rope"' => 2, 'null' => 1, '"u-lamp"' => 1], $counts);
	}//end testOnPostgresAnUntranslatableShapeFallsBackToThePhpRunner()

	public function testCrossTabWithAnArrayFieldCountsEveryCombination(): void {
		$result = $this->runner(platform: AbstractPlatform::class)->runAdhoc(
			register: $this->register(),
			schema: $this->schema(),
			query: AggregationQuery::create(metric: 'count', layout: new AggregationLayout(groupBy: ['fields' => ['side', 'items']]))
		);

		$counts = [];
		foreach ($result['groups'] as $group) {
			$counts[$group['keys']['side'].'/'.json_encode($group['keys']['items'])] = $group['value'];
		}

		$this->assertSame(
			['north/"sword"' => 1, 'north/"rope"' => 1, 'south/"rope"' => 1, 'north/null' => 1, 'south/"u-lamp"' => 1],
			$counts
		);
	}

	public function testScalarGroupingIsUnchanged(): void {
		$result = $this->runner(platform: AbstractPlatform::class)->runAdhoc(
			register: $this->register(),
			schema: $this->schema(),
			query: AggregationQuery::create(metric: 'count', layout: new AggregationLayout(groupBy: ['field' => 'side']))
		);

		$this->assertSame([['key' => 'north', 'value' => 2], ['key' => 'south', 'value' => 2]], $result['groups']);
	}

	/**
	 * @param class-string<AbstractPlatform> $platform The platform the connection reports.
	 */
	private function runner(string $platform): AggregationRunner {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn($this->createMock($platform));
		$db->expects($this->never())->method('prepare');

		$entities = [];
		foreach ($this->characters() as $row) {
			$entity = new ObjectEntity();
			$entity->setObject($row);
			$entities[] = $entity;
		}

		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->method('findAllInRegisterSchemaTable')->willReturn($entities);
		$magicMapper->method('getTableNameForRegisterSchema')->willReturn('register_1_schema_x');

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);
		$organisationService = $this->createMock(OrganisationService::class);
		$organisationService->method('getActiveOrganisation')->willReturn(null);
		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->method('hasPermission')->willReturn(true);
		$cache = $this->createMock(AggregationCache::class);
		$cache->method('get')->willReturn(null);
		$translationHandler = $this->createMock(TranslationHandler::class);
		$translationHandler->method('getTranslatableProperties')->willReturn([]);
		$languageService = $this->createMock(LanguageService::class);
		$languageService->method('shouldReturnAllTranslations')->willReturn(false);
		$orgHandler = $this->createMock(MagicOrganizationHandler::class);
		$orgHandler->method('resolveOrganizationScope')->willReturn(['mode' => MagicOrganizationHandler::SCOPE_IN, 'uuids' => ['org']]);

		return new AggregationRunner(
			reads: new AggregationReads(
				sources: new AggregationSources(
					catalog: new SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(\OCA\OpenRegister\Db\SchemaMapper::class), tables: $magicMapper),
					db: $db
				),
				cache: $cache
			),
			access: new AggregationAccess(permissionHandler: $permissionHandler, organizationHandler: $orgHandler),
			caller: new AggregationCaller(userSession: $userSession, organisationService: $organisationService, placeholders: new PlaceholderResolver($userSession)),
			presentation: new AggregationPresentation(translationHandler: $translationHandler, languageService: $languageService)
		);
	}

	private function register(): Register {
		$register = new Register();
		$register->setSlug('world');
		$register->setSchemas([1]);
		return $register;
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setSlug('character');
		$schema->setId(1);
		$schema->setProperties(
			[
				'name'  => ['type' => 'string'],
				'side'  => ['type' => 'string'],
				'items' => ['type' => 'array', 'items' => ['type' => 'string']],
			]
		);
		return $schema;
	}

}//end class
