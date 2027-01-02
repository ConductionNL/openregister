<?php

/**
 * A demo (`type: mock`) import onto an installed register fills the app's own
 * schemas: before, it ran under `<app>.demo`, found no schema owned by that
 * app id, and created a copy of every schema, linked into the real register.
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

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * The fake persistence layer keeps the SAME object identities across several
 * `importFromJson()` calls, which is the only way to observe behaviour that
 * only appears on a RE-import. Stateless mocks cannot express it.
 */
class ImportHandlerMockImportTargetTest extends TestCase {

	/** @var SchemaMapper&MockObject */
	private SchemaMapper $schemaMapper;

	/** @var RegisterMapper&MockObject */
	private RegisterMapper $registerMapper;

	private ImportHandler $handler;

	/** @var array<int, Schema> id => Schema, the fake schemas "table". */
	private array $schemaStore = [];

	/** @var array<string, Register> slug(lower) => Register, the fake registers "table". */
	private array $registerStore = [];

	private int $nextSchemaId = 100;

	private int $nextRegisterId = 200;

	/** Number of RegisterMapper::update() calls, to prove a no-op stays a no-op. */
	private int $registerUpdateCalls = 0;

	/**
	 * Wire an ImportHandler over in-memory schema/register "tables" that
	 * behave like the queries this code path relies on.
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);

		$objectEntityMapper = $this->createMock(MagicMapper::class);
		$configurationMapper = $this->createMock(ConfigurationMapper::class);
		$mappingMapper = $this->createMock(MappingMapper::class);
		$appConfig = $this->createMock(IAppConfig::class);
		$logger = $this->createMock(LoggerInterface::class);
		$objectService = $this->createMock(ObjectService::class);

		$appConfig->method('getValueString')->willReturn('');
		$appConfig->method('setValueString')->willReturn(true);
		$mappingMapper->method('getSlugToIdMap')->willReturn([]);

		// --- SchemaMapper fake -------------------------------------------------

		$this->schemaMapper->method('getSlugToIdMap')->willReturn([]);

		$this->schemaMapper->method('findBySlugInIds')->willReturnCallback(
			function (string $slug, array $schemaIds): ?Schema {
				foreach ($schemaIds as $id) {
					$candidate = ($this->schemaStore[$id] ?? null);
					if ($candidate !== null && strtolower((string)$candidate->getSlug()) === strtolower($slug)) {
						return $candidate;
					}
				}

				return null;
			}
		);

		$this->schemaMapper->method('findByApplicationAndSlug')->willReturnCallback(
			function (string $slug, string $application): ?Schema {
				foreach ($this->schemaStore as $candidate) {
					if (strtolower((string)$candidate->getSlug()) === strtolower($slug)
						&& (string)$candidate->getApplication() === $application
					) {
						return $candidate;
					}
				}

				return null;
			}
		);

		// Same parameter-name contract as the RegisterMapper::find() double
		// below — SchemaMapper::find() additionally takes `$_extend`.
		$this->schemaMapper->method('find')->willReturnCallback(
			function (string|int $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true): Schema {
				foreach ($this->schemaStore as $candidate) {
					if (strtolower((string)$candidate->getSlug()) === strtolower((string)$id)) {
						return $candidate;
					}
				}

				throw new DoesNotExistException('schema not found: ' . $id);
			}
		);

		$this->schemaMapper->method('createFromArray')->willReturnCallback(
			function (array $data): Schema {
				$id = $this->nextSchemaId++;
				$schema = new Schema();
				$schema->setSlug($data['slug']);
				$schema->setTitle($data['title'] ?? $data['slug']);
				$schema->setVersion($data['version'] ?? '1.0.0');
				$schema->setProperties($data['properties'] ?? []);
				$this->setEntityId($schema, $id);
				$this->schemaStore[$id] = $schema;
				return $schema;
			}
		);

		$this->schemaMapper->method('updateFromArray')->willReturnCallback(
			function (int $id, array $data): Schema {
				$schema = $this->schemaStore[$id];
				if (isset($data['version']) === true) {
					$schema->setVersion($data['version']);
				}

				if (isset($data['properties']) === true) {
					$schema->setProperties($data['properties']);
				}

				return $schema;
			}
		);

		$this->schemaMapper->method('update')->willReturnArgument(0);

		// --- RegisterMapper fake -----------------------------------------------

		// The signature must mirror RegisterMapper::find() down to the parameter
		// NAMES. Production calls it as
		// `find(id: …, _rbac: false, _multitenancy: false)`, and PHPUnit
		// forwards an invocation's named arguments to the callback as named
		// arguments. A closure taking only `$id` therefore dies on "Unknown
		// named parameter $_rbac" — an Error, not a DoesNotExistException, so
		// the catch below it does not see it and the whole register import is
		// skipped by the per-register Throwable guard. The test then looks like
		// the fix failed when it was never reached.
		$this->registerMapper->method('find')->willReturnCallback(
			function (string|int $id, bool $_rbac = true, bool $_multitenancy = true): Register {
				$existing = ($this->registerStore[strtolower((string)$id)] ?? null);
				if ($existing !== null) {
					return $existing;
				}

				throw new DoesNotExistException('register not found: ' . $id);
			}
		);

		$this->registerMapper->method('createFromArray')->willReturnCallback(
			function (array $data): Register {
				$id = $this->nextRegisterId++;
				$register = new Register();
				$register->setSlug($data['slug']);
				$register->setVersion($data['version'] ?? '1.0.0');
				$register->setSchemas($data['schemas'] ?? []);
				$this->setEntityId($register, $id);
				$this->registerStore[strtolower($data['slug'])] = $register;
				return $register;
			}
		);

		$this->registerMapper->method('updateFromArray')->willReturnCallback(
			function (int $id, array $data): Register {
				foreach ($this->registerStore as $register) {
					if ($register->getId() === $id) {
						if (isset($data['schemas']) === true) {
							$register->setSchemas($data['schemas']);
						}

						if (isset($data['version']) === true) {
							$register->setVersion($data['version']);
						}

						return $register;
					}
				}

				throw new DoesNotExistException('register id not found: ' . $id);
			}
		);

		$this->registerMapper->method('update')->willReturnCallback(
			function (Register $register): Register {
				$this->registerUpdateCalls++;
				return $register;
			}
		);

		$this->handler = new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $this->registerMapper,
				schemas: $this->schemaMapper,
				tables: $objectEntityMapper
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $configurationMapper,
					mappings: $mappingMapper,
					appConfig: $appConfig
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $objectService,
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $logger)
			)
		);

	}//end setUp()

	/**
	 * Set the integer id on an Entity instance via reflection.
	 *
	 * @param object $entity The entity to stamp.
	 * @param int    $id     The id to set.
	 */
	private function setEntityId(object $entity, int $id): void {
		$ref = new ReflectionClass($entity);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($entity, $id);

	}//end setEntityId()

	/**
	 * Build a minimal Configuration entity.
	 *
	 * @param int    $id  The configuration id.
	 * @param string $app The owning app id.
	 *
	 * @return Configuration The entity.
	 */
	private function makeConfiguration(int $id, string $app = 'opencatalogi'): Configuration {
		$config = new Configuration();
		$config->setApp($app);
		$config->setRegisters([]);
		$config->setSchemas([]);
		$config->setObjects([]);
		$this->setEntityId($config, $id);
		return $config;
	}//end makeConfiguration()

	/**
	 * Build a one-register payload declaring the given schema slugs.
	 *
	 * The register version is passed separately from the schema version so a
	 * test can hold the register at a version the gate will skip while the
	 * schema set grows — exactly what a `register.d` fragment does.
	 *
	 * @param string        $registerSlug    The register slug.
	 * @param string        $registerVersion The register's declared version.
	 * @param array<string> $schemaSlugs     The schema slugs the register declares.
	 * @param string        $schemaVersion   The version every schema is declared at.
	 *
	 * @return array The import payload.
	 */
	private function makePayload(
		string $registerSlug,
		string $registerVersion,
		array $schemaSlugs,
		string $schemaVersion = '1.0.0',
	): array {
		$schemas = [];
		foreach ($schemaSlugs as $schemaSlug) {
			$schemas[$schemaSlug] = [
				'slug' => $schemaSlug,
				'title' => ucfirst($schemaSlug),
				'version' => $schemaVersion,
				'properties' => ['name' => ['type' => 'string', 'title' => 'Name']],
			];
		}

		return [
			'appId' => 'opencatalogi',
			'version' => '1.0.0',
			'components' => [
				'schemas' => $schemas,
				'registers' => [
					$registerSlug => [
						'slug' => $registerSlug,
						'title' => ucfirst($registerSlug),
						'version' => $registerVersion,
						'schemas' => $schemaSlugs,
					],
				],
			],
		];

	}//end makePayload()

	/**
	 * Run one import as app `opencatalogi`.
	 *
	 * @param array $payload The payload to import.
	 *
	 * @return array The import result.
	 */
	private function import(array $payload): array {
		return $this->handler->importFromJson(
			data:          $payload,
			configuration: $this->makeConfiguration(1),
			owner:         'opencatalogi',
			appId:         'opencatalogi',
			version:       '1.0.0'
		);

	}//end import()

	/**
	 * The app's own import, then the demo import under `<app>.demo`.
	 *
	 * @param array<string, mixed> $demo The demo payload.
	 *
	 * @return array The demo import result.
	 */
	private function installThenImportDemo(array $demo): array {
		$this->handler->importFromJson(
			data: $this->makePayload('filinq', '1.0.0', ['template', 'document']),
			configuration: $this->makeConfiguration(1, 'filinq'),
			owner: 'filinq',
			appId: 'filinq',
			version: '1.0.0'
		);

		return $this->handler->importFromJson(
			data: $demo,
			configuration: $this->makeConfiguration(2, 'filinq.demo'),
			owner: 'filinq',
			appId: 'filinq.demo',
			version: '1.0.0'
		);
	}//end installThenImportDemo()

	/**
	 * A demo payload as the fleet's generated mock registers ship it: the
	 * register by slug without a schema list, the schemas at a higher version.
	 *
	 * @param array<string> $schemaSlugs The schema slugs it ships.
	 *
	 * @return array<string, mixed>
	 */
	private function demoPayload(array $schemaSlugs): array {
		$payload = $this->makePayload('filinq', '9.9.9', $schemaSlugs, '9.9.9');
		unset($payload['components']['registers']['filinq']['schemas']);
		$payload['x-openregister'] = ['type' => 'mock', 'app' => 'filinq'];
		return $payload;
	}//end demoPayload()

	/**
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function testADemoImportCreatesNoSchemaAndLeavesTheRegisterAlone(): void {
		$this->installThenImportDemo([]);
		$schemaCount = count($this->schemaStore);
		$linked = $this->registerStore['filinq']->getSchemas();
		$updates = $this->registerUpdateCalls;

		$this->handler->importFromJson(
			data: $this->demoPayload(['template', 'document']),
			configuration: $this->makeConfiguration(3, 'filinq.demo'),
			owner: 'filinq',
			appId: 'filinq.demo',
			version: '1.0.0'
		);

		$this->assertCount($schemaCount, $this->schemaStore, 'a demo import must not create twin schemas');
		$this->assertSame($linked, $this->registerStore['filinq']->getSchemas());
		$this->assertSame($updates, $this->registerUpdateCalls, 'the installed register is not rewritten');
		$this->assertSame('1.0.0', $this->registerStore['filinq']->getVersion());
		foreach ($this->schemaStore as $schema) {
			$this->assertSame('1.0.0', $schema->getVersion(), 'the app\'s own schema is not overwritten by demo data');
		}
	}//end testADemoImportCreatesNoSchemaAndLeavesTheRegisterAlone()

	/**
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function testASchemaTheRegisterDoesNotHoldIsReportedNotCreated(): void {
		$result = $this->installThenImportDemo($this->demoPayload(['template', 'unknownThing']));
		$this->assertCount(2, $this->schemaStore);
		$this->assertSame(1, $result['skipped']['schemas']);
	}//end testASchemaTheRegisterDoesNotHoldIsReportedNotCreated()

	/**
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function testADemoForANewRegisterStillCreatesItsOwn(): void {
		$payload = $this->makePayload('petstore-demo', '1.0.0', ['pet']);
		$payload['x-openregister'] = ['type' => 'mock', 'app' => 'petstore'];
		$this->handler->importFromJson(
			data: $payload,
			configuration: $this->makeConfiguration(4, 'petstore.demo'),
			owner: 'petstore',
			appId: 'petstore.demo',
			version: '1.0.0'
		);

		$this->assertArrayHasKey('petstore-demo', $this->registerStore);
		$this->assertCount(1, $this->schemaStore);
	}//end testADemoForANewRegisterStillCreatesItsOwn()
}//end class
