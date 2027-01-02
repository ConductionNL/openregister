<?php

/**
 * Golden characterization test for ImportHandler::importFromJson().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use Exception;
use GuzzleHttp\Client;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\UploadHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Runs importFromJson() over a fixed corpus and compares the result summary,
 * every log line, every app-config write and every register and schema write
 * with `fixtures/import-from-json-golden.json`. Set `OR_GOLDEN_WRITE=1` to
 * regenerate the fixture.
 */
#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportReferenceMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportComponent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedReferenceIndex::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedVersionLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedSeedContent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ListedSeed::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedRelatedItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportDuplicates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedSchemaBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\AppConfigurationRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\RejectedSchemaReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ForeignSeedSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ArrayStructure::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\ExactKeyHydration::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedImport::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\FirstPassWrites::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\MockImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\TraceArguments::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\UnenforcedRbacDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\TopLevelConfigurationFold::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\AppImportJobRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\AppSchemaBySlug::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationJsonImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ImportActingUser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedMappings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ListedObjectLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ListedObjectsPass::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\OwnUnlinkedSchemas::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\RegisterSchemaLinks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\RegisterScopedSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\SeedReferenceTargets::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\SeedSlugs::class)]
class ImportHandlerImportFromJsonGoldenTest extends TestCase {

	/**
	 * Calls recorded during one case.
	 *
	 * @var array<int, mixed>
	 */
	private array $calls = [];

	/**
	 * Next schema id to hand out.
	 *
	 * @var integer
	 */
	private int $nextId = 100;

	/**
	 * Per schema slug, what the mapper reports its save ignored.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $discardedBySlug = [];

	/**
	 * The slug of the schema the mapper saved last.
	 *
	 * @var string
	 */
	private string $lastSaved = '';

	/**
	 * Per schema slug, what the first save (from the imported data) reports it ignored.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $firstSaveDropped = [];

	/**
	 * The slug of a schema just created and not yet asked about, or null.
	 *
	 * @var string|null
	 */
	private ?string $justCreated = null;

	/**
	 * Path of the golden file.
	 *
	 * @return string
	 */
	private static function goldenPath(): string {
		return __DIR__.'/fixtures/import-from-json-golden.json';
	}//end goldenPath()

	/**
	 * The configuration every case imports, with one rejected schema, a register naming
	 * a missing schema, a mapping and one listed object declared in both locations.
	 *
	 * @return array
	 */
	private static function configuration(): array {
		$object = ['@self' => ['uuid' => 'u-1', 'register' => 'reg', 'schema' => 'alpha', 'slug' => 'one'], 'name' => 'One'];
		$second = ['@self' => ['register' => 'reg', 'schema' => 'alpha', 'slug' => 'two'], 'name' => 'Two'];
		return [
			'x-openregister' => ['type' => 'mock'],
			'components' => [
				'schemas' => [
					'alpha' => ['title' => 'Alpha', 'version' => '1.0.0', 'properties' => ['name' => ['type' => 'string']]],
					'broken' => ['slug' => 'broken', 'version' => '1.0.0', 'properties' => [], 'configuration' => ['objectDescriptionField' => 'x']],
					'gamma' => ['slug' => 'gamma', 'title' => 'Gamma', 'version' => '1.0.0', 'properties' => []],
				],
				'registers' => [
					'Reg' => ['slug' => 'reg', 'title' => 'Reg', 'version' => '1.0.0', 'schemas' => ['alpha', 'broken', 'missing']],
					'Typed' => ['slug' => 'typed', 'title' => 'Typed', 'version' => '1.0.0', 'type' => 'own'],
				],
				'mappings' => [
					'map-one' => ['slug' => 'map-one', 'version' => '1.0.0', 'mapping' => []],
				],
				'objects' => [$object, $second, ['@self' => ['register' => 'reg']]],
			],
			'objects' => [$object, 'not-an-object'],
		];
	}//end configuration()

	/**
	 * The corpus: name => [appId, version, force, stored hash kind].
	 *
	 * @return array<string, array{0: ?string, 1: ?string, 2: bool, 3: string}>
	 */
	private static function corpus(): array {
		return [
			'app-version' => ['app', '1.0.0', false, 'none'],
			'app-version-forced' => ['app', '1.0.0', true, 'same'],
			'unchanged' => ['app', '1.0.0', false, 'same'],
			'changed-hash' => ['app', '1.0.0', false, 'other'],
			'from-data' => [null, null, false, 'none'],
			'no-version' => ['app', null, true, 'none'],
		];
	}//end corpus()

	/**
	 * Case names for the data provider.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function cases(): array {
		$cases = [];
		foreach (array_keys(self::corpus()) as $name) {
			$cases[$name] = [$name];
		}

		return $cases;
	}//end cases()

	/**
	 * Each case imports, logs and stores as recorded.
	 *
	 * @param string $name The case name.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testImportFromJsonMatchesGolden(string $name): void {
		$actual = $this->runCase(case: self::corpus()[$name]);

		if (getenv('OR_GOLDEN_WRITE') === '1') {
			$golden = [];
			if (is_file(self::goldenPath()) === true) {
				$golden = json_decode((string)file_get_contents(self::goldenPath()), true);
			}

			$golden[$name] = $actual;
			ksort($golden);
			file_put_contents(self::goldenPath(), json_encode($golden, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
			$this->markTestSkipped('golden written');
		}

		$golden = json_decode((string)file_get_contents(self::goldenPath()), true);
		$this->assertArrayHasKey($name, $golden);
		$this->assertSame($golden[$name], $actual);
	}//end testImportFromJsonMatchesGolden()

	/**
	 * The advisory annotations each schema's save ignored reach the import result as
	 * `warnings`, and the schemas are imported all the same (aggregation-dialect-repair, Fix 4).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md
	 */
	public function testDiscardedAnnotationsReachTheImportResult(): void {
		$this->discardedBySlug = [
			'alpha' => [['family' => 'aggregations', 'schema' => 'alpha', 'messages' => ['Unknown filter field "x".']]],
			'gamma' => [
				['family' => 'calculations', 'schema' => 'gamma', 'messages' => ['Unknown op.']],
				['family' => 'quality', 'schema' => 'gamma', 'messages' => ['Bad weight.']],
			],
		];
		$data = self::configuration();
		$handler = $this->handler(stored: ['kind' => 'none', 'data' => $data]);

		$result = $handler->importFromJson(data: $data, configuration: new Configuration(), owner: 'owner', appId: 'app', version: '1.0.0', force: false);

		self::assertSame(
			[
				['family' => 'aggregations', 'schema' => 'alpha', 'messages' => ['Unknown filter field "x".']],
				['family' => 'calculations', 'schema' => 'gamma', 'messages' => ['Unknown op.']],
				['family' => 'quality', 'schema' => 'gamma', 'messages' => ['Bad weight.']],
			],
			$result['warnings']
		);
		self::assertContains('alpha', array_map(static fn (Schema $schema): string => (string)$schema->getSlug(), $result['schemas']));
	}//end testDiscardedAnnotationsReachTheImportResult()

	/**
	 * What only the first save of a schema ignored is kept next to what the second save ignored,
	 * each entry once; another schema's entry in the first save's list is left out (openregister#3985).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/annotation-validation-surfacing/spec.md#requirement-a-dropped-configuration-key-is-named-in-the-warnings-of-a-save-and-an-import
	 */
	public function testWhatOnlyTheFirstSaveIgnoredReachesTheImportResult(): void {
		$both = ['family' => 'aggregations', 'schema' => 'alpha', 'messages' => ['Unknown filter field "x".']];
		$firstOnly = ['family' => 'calculations', 'schema' => 'alpha', 'messages' => ['Unknown op.']];
		$secondOnly = ['family' => 'quality', 'schema' => 'alpha', 'messages' => ['Bad weight.']];
		$this->firstSaveDropped = [
			'alpha' => [$both, $firstOnly, ['family' => 'quality', 'schema' => 'other', 'messages' => ['Not this schema.']]],
		];
		$this->discardedBySlug = ['alpha' => [$secondOnly, $both]];
		$data = self::configuration();
		$handler = $this->handler(stored: ['kind' => 'none', 'data' => $data]);

		$result = $handler->importFromJson(data: $data, configuration: new Configuration(), owner: 'owner', appId: 'app', version: '1.0.0', force: false);

		self::assertSame([$secondOnly, $both, $firstOnly], $result['warnings']);
	}//end testWhatOnlyTheFirstSaveIgnoredReachesTheImportResult()

	/**
	 * A schema declaring `x-property-rbac`, which nothing enforces, is imported with a warning (#4064).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-import-warns-about-x-property-rbac-which-is-not-enforced
	 */
	public function testAnUnenforcedPropertyRbacReachesTheImportWarnings(): void {
		$data = self::configuration();
		$data['components']['schemas']['gamma']['x-property-rbac'] = ['read' => ['anyOf' => [['match' => ['field' => 'learnerId', 'operator' => 'eq', 'value' => '$userId']]]]];
		$handler = $this->handler(stored: ['kind' => 'none', 'data' => $data]);

		$result = $handler->importFromJson(data: $data, configuration: new Configuration(), owner: 'owner', appId: 'app', version: '1.0.0', force: false);

		$rbac = array_values(array_filter($result['warnings'], static fn (array $warning): bool => $warning['family'] === 'property-rbac'));
		self::assertCount(1, $rbac);
		self::assertSame('gamma', $rbac[0]['schema']);
		self::assertStringContainsString('x-property-rbac on the schema is not enforced', $rbac[0]['messages'][0]);
		self::assertStringContainsString('every signed-in user', $rbac[0]['messages'][0]);
		self::assertContains('gamma', array_map(static fn (Schema $schema): string => (string)$schema->getSlug(), $result['schemas']));
	}//end testAnUnenforcedPropertyRbacReachesTheImportWarnings()

	/**
	 * Run one case and return what it recorded.
	 *
	 * @param array $case [appId, version, force, stored hash kind].
	 *
	 * @return array
	 */
	private function runCase(array $case): array {
		[$appId, $version, $force, $stored] = $case;
		$this->calls = [];
		$data = self::configuration();
		if ($appId === null) {
			$data['appId'] = 'data-app';
			$data['version'] = '2.0.0';
		}

		$handler = $this->handler(stored: ['kind' => $stored, 'data' => $data]);
		try {
			$result = $handler->importFromJson(
				data: $data,
				configuration: new Configuration(),
				owner: 'owner',
				appId: $appId,
				version: $version,
				force: $force
			);
			$this->calls[] = ['result' => $this->summary(result: $result)];
		} catch (\Throwable $e) {
			$this->calls[] = ['threw' => get_class($e), 'message' => $e->getMessage()];
		}

		return $this->calls;
	}//end runCase()

	/**
	 * The result, with entities reduced to their slugs.
	 *
	 * @param array $result The import result.
	 *
	 * @return array
	 */
	private function summary(array $result): array {
		$out = [];
		foreach ($result as $key => $value) {
			if (is_array($value) === true && in_array($key, ['registers', 'schemas', 'mappings', 'objects'], true) === true) {
				$value = array_map(fn ($entity) => is_object($entity) === true ? get_class($entity).':'.$entity->getSlug() : $entity, $value);
			}

			$out[$key] = $value;
		}

		return $out;
	}//end summary()

	/**
	 * The handler under test, its collaborators recording into $this->calls.
	 *
	 * @param array $stored `kind`: none, same or other stored hash; `data`: the configuration.
	 *
	 * @return ImportHandler
	 */
	private function handler(array $stored): ImportHandler {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$mappingMapper = $this->createMock(MappingMapper::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$logger = $this->createMock(LoggerInterface::class);
		$objectService = $this->createMock(ObjectService::class);

		$schemaMapper->method('getSlugToIdMap')->willReturn([]);
		$registerMapper->method('getSlugToIdMap')->willReturn([]);
		$mappingMapper->method('getSlugToIdMap')->willReturn([]);
		$registerMapper->method('find')->willThrowException(new DoesNotExistException('not found'));
		$schemaMapper->method('find')->willThrowException(new DoesNotExistException('not found'));
		$schemaMapper->method('findBySlugInIds')->willReturn(null);
		$schemaMapper->method('findByApplicationAndSlug')->willReturn(null);
		$schemaMapper->method('createFromArray')->willReturnCallback(function (array $d): Schema {
			$this->justCreated = (string)$d['slug'];
			return $this->schema(op: 'schema.create', data: $d);
		});
		$schemaMapper->method('updateFromArray')->willReturnCallback(fn (int $id, array $d): Schema => $this->schema(op: 'schema.update', data: $d + ['id' => $id]));
		$schemaMapper->method('update')->willReturnCallback(function (Schema $schema): Schema {
			$this->lastSaved = (string)$schema->getSlug();
			return $schema;
		});
		$schemaMapper->method('discardedAnnotations')->willReturnCallback(function (): array {
			if ($this->justCreated !== null) {
				$created = $this->justCreated;
				$this->justCreated = null;
				return $this->firstSaveDropped[$created] ?? [];
			}

			return $this->discardedBySlug[$this->lastSaved] ?? [];
		});
		$registerMapper->method('createFromArray')->willReturnCallback(function (array $d): Register {
			$this->calls[] = ['register.create' => $d];
			$register = new Register();
			$register->hydrate(['slug' => $d['slug'], 'version' => '1.0.0']);
			$register->setId(1);
			return $register;
		});
		$registerMapper->method('update')->willReturnArgument(0);
		$mappingMapper->method('createFromArray')->willReturnCallback(function (array $d): Mapping {
			$this->calls[] = ['mapping.create' => $d];
			$mapping = new Mapping();
			$mapping->hydrate(['slug' => $d['slug'] ?? null, 'version' => '1.0.0']);
			$mapping->setId(7);
			return $mapping;
		});
		$objectService->method('saveObject')->willThrowException(new Exception('save refused'));

		$handler = new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $registerMapper,
				schemas: $schemaMapper,
				tables: $this->createMock(MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $this->createMock(ConfigurationMapper::class),
					mappings: $mappingMapper,
					appConfig: $appConfig
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $objectService,
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $logger)
			)
		);

		$hash = (new ReflectionMethod($handler, 'computeDefinitionHash'))->invoke($handler, $stored['data']);
		$hashes = ['none' => '', 'same' => $hash, 'other' => 'other-hash'];
		$appConfig->method('getValueString')->willReturnCallback(function (string $app, string $key) use ($hashes, $stored): string {
			$this->calls[] = ['config.get' => $key];
			if (str_ends_with($key, '_hash') === true) {
				return $hashes[$stored['kind']];
			}

			return '';
		});
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value) use ($hash): bool {
			$this->calls[] = ['config.set' => $key, 'value' => ($value === $hash) ? '<hash>' : $value];
			return true;
		});
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(function ($message, array $context = []) use ($level): void {
				unset($context['file'], $context['line'], $context['trace']);
				$this->calls[] = ['log' => $level, 'message' => $message, 'context' => $this->plain(value: $context)];
			});
		}

		return $handler;
	}//end handler()

	/**
	 * A schema the mapper writes, rejecting an `objectDescriptionField` that names no property.
	 *
	 * @param string $op   The recorded operation.
	 * @param array  $data The schema data.
	 *
	 * @return Schema
	 *
	 * @throws Exception When the description field names no property.
	 */
	private function schema(string $op, array $data): Schema {
		$this->calls[] = [$op => $this->plain(value: $data)];
		$field = ($data['configuration']['objectDescriptionField'] ?? '');
		if ($field !== '' && isset($data['properties'][$field]) === false) {
			throw new Exception("The value for objectDescriptionField ('{$field}') does not exist as a property in the schema.");
		}

		$schema = new Schema();
		$schema->hydrate(['slug' => $data['slug'], 'title' => $data['title'] ?? $data['slug'], 'version' => '1.0.0', 'properties' => []]);
		$schema->setId($data['id'] ?? $this->nextId++);
		return $schema;
	}//end schema()

	/**
	 * A value with objects reduced to their class name, so it can be stored as JSON.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function plain(mixed $value): mixed {
		if (is_array($value) === true) {
			return array_map(fn ($item) => $this->plain(value: $item), $value);
		}

		if (is_object($value) === true) {
			return get_class($value);
		}

		return $value;
	}//end plain()
}//end class
