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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * An extended reference is rendered in the reader's content language: its translatable
 * properties are resolved like the parent's, and so are those of a reference it extends in turn.
 *
 * The translation handler here plays the request's language resolution for `Accept-Language: en`
 * (English, else the Dutch fallback); the test proves the render hands every extended object to it.
 *
 * @spec openspec/specs/register-i18n/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ExtendTargetReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\UnestablishedValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\LinkExposure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalDecisionSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ArchivalText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\EntityRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendDotRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecordAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderDerivations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderEnrichers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderFileSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderTranslations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DescribeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationValueReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\LanguageMetaSubject::class)]
class RenderObjectExtendedReferenceLanguageTest extends TestCase {
	private const PERSON = '22222222-2222-4222-8222-222222222222';
	private const DEPARTMENT = '33333333-3333-4333-8333-333333333333';
	private const TEAM = '44444444-4444-4444-8444-444444444444';
	private const CATEGORIES = [
		'55555555-5555-4555-8555-555555555551' => ['nl' => 'Reizen', 'en' => 'Travel'],
		'55555555-5555-4555-8555-555555555552' => ['nl' => 'Identiteit'],
		'55555555-5555-4555-8555-555555555553' => ['nl' => 'Wonen', 'en' => 'Housing'],
	];

	/** @var CacheHandler&MockObject */
	private CacheHandler $cache;

	/** @var array<string, ObjectEntity> The referenced objects, by uuid. */
	private array $objects = [];

	/** @var list<string> The schemas whose data went through the language resolution, in order. */
	private array $resolvedSchemas = [];

	protected function setUp(): void {
		parent::setUp();
		$this->resolvedSchemas = [];
		$this->objects = [
			self::PERSON => self::object(
				uuid: self::PERSON,
				schema: '7',
				data: ['naam' => ['nl' => 'Jan de Vries', 'en' => 'John de Vries'], 'afdelingen' => [self::DEPARTMENT, self::TEAM]]
			),
			self::DEPARTMENT => self::object(uuid: self::DEPARTMENT, schema: '8', data: ['naam' => ['nl' => 'Burgerzaken', 'en' => 'Civil affairs']]),
			self::TEAM => self::object(uuid: self::TEAM, schema: '8', data: ['naam' => ['nl' => 'Vergunningen']]),
		];
		foreach (self::CATEGORIES as $uuid => $naam) {
			$this->objects[$uuid] = self::object(uuid: $uuid, schema: '9', data: ['naam' => $naam]);
		}
	}

	/**
	 * An object of a schema in register 1.
	 *
	 * @param string $uuid   The uuid.
	 * @param string $schema The schema id.
	 * @param array  $data   The stored data.
	 *
	 * @return ObjectEntity
	 */
	private static function object(string $uuid, string $schema, array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setRegister('1');
		$object->setSchema($schema);
		$object->setObject($data);

		return $object;
	}

	/**
	 * A `producten` object whose `eigenaar` references the person.
	 *
	 * @return ObjectEntity
	 */
	private static function product(): ObjectEntity {
		return self::object(
			uuid: '11111111-1111-4111-8111-111111111111',
			schema: '1',
			data: ['naam' => ['nl' => 'Paspoort', 'en' => 'Passport'], 'eigenaar' => self::PERSON, 'categorieen' => array_keys(self::CATEGORIES)]
		);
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
	 * Every language-keyed value resolved to English, or to Dutch when English is missing.
	 *
	 * @param array $objectData The data.
	 *
	 * @return array
	 */
	private static function inEnglish(array $objectData): array {
		foreach ($objectData as $key => $value) {
			if (is_array($value) === true && array_key_exists('nl', $value) === true) {
				$objectData[$key] = ($value['en'] ?? $value['nl']);
			}
		}

		return $objectData;
	}

	/**
	 * A renderer over `producten` (1), `personen` (7) and `afdelingen` (8), each with a translatable `naam`.
	 *
	 * @return RenderObject
	 */
	private function renderer(): RenderObject {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			static function ($id): Schema {
				return match ((string)$id) {
					'1' => self::schema(1, [
						'naam' => ['type' => 'string', 'translatable' => true],
						'eigenaar' => ['type' => 'string', '$ref' => 'personen'],
						'categorieen' => ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'categorieen']],
					]),
					'7', 'personen' => self::schema(7, [
						'naam' => ['type' => 'string', 'translatable' => true],
						'afdelingen' => ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'afdelingen']],
					]),
					'8', 'afdelingen' => self::schema(8, ['naam' => ['type' => 'string', 'translatable' => true]]),
					'9', 'categorieen' => self::schema(9, ['naam' => ['type' => 'string', 'translatable' => true]]),
					default => throw new DoesNotExistException('no schema ' . $id),
				};
			}
		);

		$cache = $this->createMock(CacheHandler::class);
		$cache->method('preloadObjects')->willReturnCallback(
			fn (array $identifiers): array => array_values(array_intersect_key($this->objects, array_flip(array_map('strval', $identifiers))))
		);
		$cache->method('getObject')->willReturnCallback(fn (int|string $identifier): ?ObjectEntity => ($this->objects[(string)$identifier] ?? null));
		$this->cache = $cache;

		$properties = $this->createMock(PropertyRbacHandler::class);
		$properties->method('stripWriteOnlyProperties')->willReturnCallback(static fn (Schema $schema, array $object): array => $object);

		$translations = $this->createMock(TranslationHandler::class);
		$translations->method('resolveTranslationsForRender')->willReturnCallback(
			function (array $objectData, \OCA\OpenRegister\Service\Object\TranslationScope $scope): array {
				$this->resolvedSchemas[] = (string)$scope->schema->getId();

				return self::inEnglish(objectData: $objectData);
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

	public function testAnExtendedReferenceIsResolvedToTheReadersLanguage(): void {
		$rendered = $this->renderer()->renderEntity(entity: self::product(), _extend: ['eigenaar'])->jsonSerialize();

		$this->assertSame('Passport', $rendered['naam']);
		$this->assertIsArray($rendered['eigenaar']);
		$this->assertSame('John de Vries', $rendered['eigenaar']['naam']);
	}

	public function testTheLanguageReachesEveryExtendedLevel(): void {
		$rendered = $this->renderer()->renderEntity(entity: self::product(), _extend: ['eigenaar', 'eigenaar.afdelingen'])->jsonSerialize();

		$this->assertSame('John de Vries', $rendered['eigenaar']['naam']);
		$this->assertSame(
			['Civil affairs', 'Vergunningen'],
			array_column($rendered['eigenaar']['afdelingen'], 'naam'),
			'Each extended department is in English, and the one without English falls back to Dutch.'
		);
		$this->assertSame(['1', '7', '8'], $this->sortedSchemas(), 'The product, the person and the departments were each resolved.');
	}

	public function testAListOfReferencesShowsEachInEnglishOrItsDutchFallback(): void {
		$rendered = $this->renderer()->renderEntity(entity: self::product(), _extend: ['categorieen'])->jsonSerialize();

		$this->assertSame(['Travel', 'Identiteit', 'Housing'], array_column($rendered['categorieen'], 'naam'));
	}

	/**
	 * The schemas that went through the language resolution, each once, sorted.
	 *
	 * @return list<string>
	 */
	private function sortedSchemas(): array {
		$schemas = array_values(array_unique($this->resolvedSchemas));
		sort($schemas);

		return $schemas;
	}
}
