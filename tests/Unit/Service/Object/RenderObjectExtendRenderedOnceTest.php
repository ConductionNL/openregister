<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\LanguageService;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\LinkedEntityEnricher;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Relation\LinkExposure;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCA\OpenRegister\Service\UrnService;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Within one page render an extended object with nothing further to extend renders once;
 * an extend that reaches further, and a single read, render as before.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-list-renders-each-extended-object-once
 *
 * @covers \OCA\OpenRegister\Service\Object\RenderObject
 * @covers \OCA\OpenRegister\Service\Object\ExtendTargetReads
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Formats\UuidFormat
 * @uses \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses \OCA\OpenRegister\Service\Archival\ArchivalDecisionResolver
 * @uses \OCA\OpenRegister\Service\Archival\UnestablishedValues
 * @uses \OCA\OpenRegister\Service\Object\InverseObjectHooks
 * @uses \OCA\OpenRegister\Service\Object\InverseRelationCache
 * @uses \OCA\OpenRegister\Service\Object\InverseRelationPreload
 * @uses \OCA\OpenRegister\Service\Object\InverseRenderSupport
 * @uses \OCA\OpenRegister\Service\Object\InverseSchemaLookups
 * @uses \OCA\OpenRegister\Service\Object\RenderContext
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitReveal
 * @uses \OCA\OpenRegister\Service\Relation\LinkExposure
 * @uses \OCA\OpenRegister\Service\Relation\RelationAnnotationValidator
 * @uses \OCA\OpenRegister\Service\Relation\RelationTypeResolver
 * @uses \OCA\OpenRegister\Service\SystemOperationContext
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization
 * @uses \OCA\OpenRegister\Kernel\Contracts\RenderSelection
 * @uses \OCA\OpenRegister\Service\Archival\ArchivalDecisionSources
 * @uses \OCA\OpenRegister\Service\Archival\ArchivalText
 * @uses \OCA\OpenRegister\Service\Object\EntityRead
 * @uses \OCA\OpenRegister\Service\Object\ExtendDotRequest
 * @uses \OCA\OpenRegister\Service\Object\RecordAnnotations
 * @uses \OCA\OpenRegister\Service\Object\RecurrenceOccurrences
 * @uses \OCA\OpenRegister\Service\Object\RenderDerivations
 * @uses \OCA\OpenRegister\Service\Object\RenderEnrichers
 * @uses \OCA\OpenRegister\Service\Object\RenderFileSources
 * @uses \OCA\OpenRegister\Service\Object\RenderMappers
 * @uses \OCA\OpenRegister\Service\Object\RenderPath
 * @uses \OCA\OpenRegister\Service\Object\RenderPreloads
 * @uses \OCA\OpenRegister\Service\Object\RenderReadExtensions
 * @uses \OCA\OpenRegister\Service\Object\RenderRequest
 * @uses \OCA\OpenRegister\Service\Object\RenderRun
 * @uses \OCA\OpenRegister\Service\Object\RenderRuntime
 * @uses \OCA\OpenRegister\Service\Object\RenderStores
 * @uses \OCA\OpenRegister\Service\Object\RenderTranslations
 * @uses \OCA\OpenRegister\Service\Object\TranslationScope
 * @uses \OCA\OpenRegister\Service\Relation\DescribeRun
 * @uses \OCA\OpenRegister\Service\Relation\RelationValueReader
 * @uses \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions
 * @uses \OCA\OpenRegister\Service\Object\PermissionCheckOptions
 * @uses \OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators
 * @uses \OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator
 * @uses   \OCA\OpenRegister\Service\Schemas\UniqueConstraintDeclarations
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 * @uses \OCA\OpenRegister\Service\Relation\RelationPropertyShape
 * @uses \OCA\OpenRegister\Service\Object\LanguageMetaSubject
 */
class RenderObjectExtendRenderedOnceTest extends TestCase {
	private const STATUS = '22222222-2222-4222-8222-222222222222';

	/** @var CacheHandler&MockObject */
	private CacheHandler $cache;

	/** @var int How often the status object went through a render. */
	private int $statusRenders = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->statusRenders = 0;
		$this->cache = $this->createMock(CacheHandler::class);
		$this->cache->method('preloadObjects')->willReturnCallback(fn (): array => [$this->statusObject()]);
		$this->cache->method('getObject')->willReturnCallback(fn (): ObjectEntity => $this->statusObject());
	}

	/**
	 * The status object every row points at.
	 *
	 * @return ObjectEntity
	 */
	private function statusObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::STATUS);
		$object->setRegister('1');
		$object->setSchema('7');
		$object->setObject(['name' => 'Open', 'next' => self::STATUS]);

		return $object;
	}

	/**
	 * Rows pointing at the status.
	 *
	 * @param int $count How many.
	 *
	 * @return list<ObjectEntity>
	 */
	private function rows(int $count): array {
		$rows = [];
		for ($i = 1; $i <= $count; $i++) {
			$row = new ObjectEntity();
			$row->setUuid(sprintf('11111111-1111-4111-8111-%012d', $i));
			$row->setRegister('1');
			$row->setSchema('1');
			$row->setObject(['status' => self::STATUS]);
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * A schema with an id and properties.
	 *
	 * @param int   $id         The id.
	 * @param array $properties The properties.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, array $properties = []): Schema {
		$schema = new Schema();
		(new ReflectionProperty(Schema::class, 'id'))->setValue($schema, $id);
		$schema->setProperties($properties);

		return $schema;
	}

	/**
	 * A renderer whose schema mapper knows the parent schema (1), `statusType` (7) and schema 8.
	 *
	 * @return RenderObject
	 */
	private function renderer(): RenderObject {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			static function ($id): Schema {
				return match ((string)$id) {
					'1' => self::schema(1, ['status' => ['type' => 'string', '$ref' => 'statusType']]),
					'7', 'statusType' => self::schema(7, ['name' => ['type' => 'string'], 'next' => ['type' => 'string', '$ref' => 'statusType']]),
					default => throw new DoesNotExistException('no schema ' . $id),
				};
			}
		);

		$properties = $this->createMock(PropertyRbacHandler::class);
		$properties->method('stripWriteOnlyProperties')->willReturnCallback(
			static fn (Schema $schema, array $object): array => array_diff_key($object, ['secret' => true])
		);

		$translations = $this->createMock(TranslationHandler::class);
		$translations->method('resolveTranslationsForRender')->willReturnCallback(
			function (array $objectData): array {
				if (($objectData['name'] ?? null) === 'Open') {
					$this->statusRenders++;
				}

				return $objectData;
			}
		);

		$dependencies = [
			'fileMapper' => $this->createMock(FileMapper::class),
			'objectEntityMapper' => $this->createMock(MagicMapper::class),
			'registerMapper' => $this->createMock(RegisterMapper::class),
			'schemaMapper' => $schemas,
			'systemTagManager' => $this->createMock(ISystemTagManager::class),
			'systemTagMapper' => $this->createMock(ISystemTagObjectMapper::class),
			'cacheHandler' => $this->createMock(CacheHandler::class),
			'objectCacheService' => $this->cache,
			'propertyRbacHandler' => $properties,
			'logger' => new NullLogger(),
			'fileService' => $this->createMock(FileService::class),
			'computedFieldHandler' => $this->createMock(ComputedFieldHandler::class),
			'translationHandler' => $translations,
			'linkedEntityEnricher' => $this->createMock(LinkedEntityEnricher::class),
			'calculationEvaluator' => $this->createMock(CalculationEvaluator::class),
			'urnService' => $this->createMock(UrnService::class),
			'translationStatus' => $this->createMock(TranslationStatusService::class),
			'translationMapper' => $this->createMock(TranslationMapper::class),
			'languageService' => $this->createMock(LanguageService::class),
			'container' => null,
		];

		return new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
						registers: $dependencies['registerMapper'],
						schemas: $dependencies['schemaMapper'],
						tables: $dependencies['objectEntityMapper']
					),
					objectCacheService: $dependencies['objectCacheService']
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $dependencies['fileMapper'],
					fileService: $dependencies['fileService'],
					systemTagManager: $dependencies['systemTagManager'],
					systemTagMapper: $dependencies['systemTagMapper']
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $dependencies['translationHandler'],
					translationStatus: $dependencies['translationStatus'],
					translationMapper: $dependencies['translationMapper'],
					languageService: $dependencies['languageService']
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $dependencies['computedFieldHandler'],
					calculationEvaluator: $dependencies['calculationEvaluator'],
					linkedEntityEnricher: $dependencies['linkedEntityEnricher'],
					urnService: $dependencies['urnService']
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $dependencies['logger'],
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(),
				container: $dependencies['container']
			),
			propertyRbacHandler: $dependencies['propertyRbacHandler']
		);
	}

	/**
	 * The status each rendered row carries.
	 *
	 * @param list<ObjectEntity> $rendered The rendered rows.
	 *
	 * @return list<mixed>
	 */
	private static function statuses(array $rendered): array {
		return array_map(static fn (ObjectEntity $row): mixed => ($row->jsonSerialize()['status'] ?? null), $rendered);
	}

	public function testAPageRendersAnExtendedObjectOnceForEveryRow(): void {
		$rendered = $this->renderer()->renderRows(entities: $this->rows(count: 3), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['status']));

		$this->assertSame(1, $this->statusRenders);
		$statuses = self::statuses(rendered: $rendered);
		$this->assertCount(3, $statuses);
		$this->assertSame('Open', $statuses[0]['name'] ?? null);
		$this->assertSame($statuses[0], $statuses[1]);
		$this->assertSame($statuses[0], $statuses[2]);
	}

	public function testTheRowsCarryWhatAPerRowRenderGives(): void {
		$page = self::statuses(rendered: $this->renderer()->renderRows(entities: $this->rows(count: 2), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['status'])));
		$single = $this->renderer()->renderEntity(entity: $this->rows(count: 1)[0], _extend: ['status'])->jsonSerialize()['status'];

		$this->assertSame($single, $page[0]);
		$this->assertSame($single, $page[1]);
	}

	public function testAnExtendThatReachesFurtherRendersPerRow(): void {
		$this->renderer()->renderRows(entities: $this->rows(count: 3), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['status', 'status.next']));

		$this->assertGreaterThanOrEqual(3, $this->statusRenders);
	}

	public function testTheNextPageRendersAgain(): void {
		$renderer = $this->renderer();
		$renderer->renderRows(entities: $this->rows(count: 2), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['status']));
		$renderer->renderRows(entities: $this->rows(count: 2), selection: \OCA\OpenRegister\Kernel\Contracts\RenderSelection::fromQuery(query: [], extend: ['status']));

		$this->assertSame(2, $this->statusRenders);
	}

	public function testSingleReadsRenderEachTime(): void {
		$renderer = $this->renderer();
		$renderer->renderEntity(entity: $this->rows(count: 1)[0], _extend: ['status']);
		$renderer->renderEntity(entity: $this->rows(count: 1)[0], _extend: ['status']);

		$this->assertSame(2, $this->statusRenders);
	}
}
