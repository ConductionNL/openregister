<?php

/**
 * A newer seed object keeps the fields the administrator owns.
 *
 * 🔴 LIVE DEFECT (integriq#2459): an administrator switched integriq's
 * github-api source on; the next release shipped that source at a higher
 * version, and the upgrade wrote the shipped `isEnabled: false` back over it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\AdministratorOwnedFields;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * A version bump refreshes a seed through the real importFromJson(), the administrator's fields as stored.
 */
class ImportHandlerSeedAdministratorOwnedTest extends TestCase {

	private const SOURCE_UUID = '864ce612-62e3-4481-adf3-8e4e8a2ca246';

	private RegisterMapper&MockObject $registerMapper;

	private SchemaMapper&MockObject $schemaMapper;

	private IAppConfig&MockObject $appConfig;

	private ObjectService&MockObject $objectService;

	private ImportHandler $handler;

	/**
	 * Every app-config write, key => value.
	 *
	 * @var array<string, string>
	 */
	private array $configWrites = [];

	/**
	 * Every object saveObject was given, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	protected function setUp(): void {
		parent::setUp();

		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$mappingMapper = $this->createMock(MappingMapper::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->objectService = $this->createMock(ObjectService::class);

		// Nothing stored yet: no version, no hash, so the import runs. What the import writes reads back, so a
		// second import sees the shipped versions the first one remembered.
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->configWrites[$key] ?? '')
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->configWrites[$key] = $value;
				return true;
			}
		);
		$this->schemaMapper->method('getSlugToIdMap')->willReturn([]);
		$this->registerMapper->method('getSlugToIdMap')->willReturn([]);
		$mappingMapper->method('getSlugToIdMap')->willReturn([]);

		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('not found'));
		$this->registerMapper->method('createFromArray')->willReturnCallback(
			function (array $d): Register {
				$register = new Register();
				$register->hydrate(['slug' => $d['slug'], 'version' => '1.0.0']);
				$register->setId(23);
				return $register;
			}
		);
		$this->registerMapper->method('update')->willReturnArgument(0);
		$this->schemaMapper->method('createFromArray')->willReturnCallback(
			function (array $d): Schema {
				$schema = new Schema();
				$schema->hydrate(['slug' => $d['slug'], 'title' => $d['slug'], 'version' => '1.0.0', 'properties' => ($d['properties'] ?? [])]);
				$schema->setId(77);
				return $schema;
			}
		);
		$this->schemaMapper->method('update')->willReturnArgument(0);

		$this->handler = new ImportHandler(
			catalog: new \OCA\OpenRegister\Db\SchemaCatalog(
				registers: $this->registerMapper,
				schemas: $this->schemaMapper,
				tables: $this->createMock(MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords(
					configurations: $this->createMock(ConfigurationMapper::class),
					mappings: $mappingMapper,
					appConfig: $this->appConfig
				),
				schemaSteps: new \OCA\OpenRegister\Service\Configuration\SchemaImportSteps(),
				objectService: $this->objectService,
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $this->createMock(LoggerInterface::class))
			)
		);
	}//end setUp()

	/**
	 * The instance holds the github-api source, switched on by the administrator.
	 *
	 * @return void
	 */
	private function instanceHoldsEnabledSource(): void {
		$this->objectService->method('searchObjects')->willReturnCallback(
			static function (array $query): array {
				if (($query['@self']['slug'] ?? '') !== 'github-api') {
					return [];
				}

				return [[
					'@self' => ['id' => self::SOURCE_UUID, 'version' => '1.0.0', 'slug' => 'github-api'],
					'id' => self::SOURCE_UUID,
					'name' => 'GitHub API',
					'location' => 'https://api.github.com',
					'isEnabled' => true,
				]];
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$this->saved[] = $object;
				$entity = new ObjectEntity();
				$entity->setUuid($options->uuid ?? 'random');
				return $entity;
			}
		);
	}//end instanceHoldsEnabledSource()

	/**
	 * Import integriq's source seed at `$version`, `isEnabled` marked as the administrator's or not.
	 *
	 * @param string $version The shipped `@self.version`.
	 * @param bool   $marked  Whether the schema marks `isEnabled` as the administrator's.
	 *
	 * @return array<string, mixed> The import result.
	 */
	private function importSource(string $version, bool $marked): array {
		$isEnabled = ['type' => 'boolean'];
		if ($marked === true) {
			$isEnabled[AdministratorOwnedFields::KEYWORD] = true;
		}

		$data = [
			'appId' => 'integriq',
			'version' => '0.4.60',
			'components' => [
				'schemas' => [
					'source' => ['slug' => 'source', 'title' => 'Source', 'properties' => ['name' => ['type' => 'string'], 'location' => ['type' => 'string'], 'isEnabled' => $isEnabled]],
				],
				'registers' => ['integriq' => ['slug' => 'integriq', 'version' => '1.0.0', 'schemas' => ['source']]],
				'objects' => [
					[
						'@self' => ['register' => 'integriq', 'schema' => 'source', 'slug' => 'github-api', 'version' => $version],
						'id' => self::SOURCE_UUID,
						'uuid' => self::SOURCE_UUID,
						'name' => 'GitHub API',
						'location' => 'https://api.github.com/v4',
						'isEnabled' => false,
					],
				],
			],
		];

		return $this->handler->importFromJson(data: $data, configuration: new Configuration(), appId: 'integriq', version: '0.4.60');
	}//end importSource()

	/**
	 * 🔴 A newer seed refreshes the app's fields and keeps the administrator's switch.
	 *
	 * @return void
	 */
	public function testANewerSeedKeepsTheAdministratorsSwitch(): void {
		$this->instanceHoldsEnabledSource();
		$this->configWrites['imported_seed_versions_integriq'] = (string)json_encode(['23/77/github-api' => '1.0.0']);

		$this->importSource(version: '1.0.1', marked: true);

		$this->assertCount(1, $this->saved);
		$this->assertTrue($this->saved[0]['isEnabled'], 'the administrator switched the source on, and it stays on');
		$this->assertSame('https://api.github.com/v4', $this->saved[0]['location'], 'the app-owned field is refreshed');
	}//end testANewerSeedKeepsTheAdministratorsSwitch()

	/**
	 * Without the mark the shipped value is written, as before.
	 *
	 * @return void
	 */
	public function testAnUnmarkedFieldTakesTheShippedValue(): void {
		$this->instanceHoldsEnabledSource();
		$this->configWrites['imported_seed_versions_integriq'] = (string)json_encode(['23/77/github-api' => '1.0.0']);

		$this->importSource(version: '1.0.1', marked: false);

		$this->assertCount(1, $this->saved);
		$this->assertFalse($this->saved[0]['isEnabled']);
	}//end testAnUnmarkedFieldTakesTheShippedValue()

	/**
	 * Changed shipped content at the same version keeps the administrator's switch too.
	 *
	 * @return void
	 */
	public function testChangedContentAtTheSameVersionKeepsTheAdministratorsSwitch(): void {
		$this->instanceHoldsEnabledSource();
		$this->configWrites['imported_seed_versions_integriq'] = (string)json_encode(['23/77/github-api' => '1.0.0']);
		$this->configWrites['imported_seed_hashes_integriq'] = (string)json_encode(['23/77/github-api' => 'an-older-hash']);

		$this->importSource(version: '1.0.0', marked: true);

		$this->assertCount(1, $this->saved);
		$this->assertTrue($this->saved[0]['isEnabled']);
		$this->assertSame('https://api.github.com/v4', $this->saved[0]['location']);
	}//end testChangedContentAtTheSameVersionKeepsTheAdministratorsSwitch()
}//end class
