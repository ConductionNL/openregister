<?php

/**
 * Characterisation test for ImportHandler::importMapping().
 *
 * Pins the outcome and every mapper and log call of a mapping import: no slug,
 * a new mapping with and without a version, a stale map entry whose lookup
 * fails, an existing mapping at the same, an older and a newer version, and a
 * forced import over an equal version.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use Exception;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\ImportedMappings;
use OCA\OpenRegister\Service\Configuration\ImportRun;
use OCA\OpenRegister\Service\Configuration\SchemaImportSteps;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ImportHandlerImportMappingCharacterisationTest extends TestCase {

	/** @var array<int, string> Every recorded call, in order. */
	private array $calls = [];

	/** @var array<int, Mapping> The stored mappings by id. */
	private array $stored = [];

	private function handler(): ImportHandler {
		$this->calls = [];
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					unset($context['line'], $context['file']);
					$this->calls[] = $level . ' ' . $message . ' ' . json_encode($context);
				}
			);
		}

		$mappings = $this->createMock(MappingMapper::class);
		$mappings->method('find')->willReturnCallback(
			function (int|string $id, bool $includeNullOrg = true): Mapping {
				$this->calls[] = 'mapping.find ' . json_encode([$id, $includeNullOrg]);
				if (isset($this->stored[(int)$id]) === false) {
					throw new Exception('no mapping ' . $id);
				}

				return $this->stored[(int)$id];
			}
		);
		$mappings->method('createFromArray')->willReturnCallback(
			function (array $data): Mapping {
				$this->calls[] = 'mapping.create ' . json_encode($data);
				$mapping = new Mapping();
				$mapping->setId(99);
				$mapping->setVersion($data['version'] ?? null);
				return $mapping;
			}
		);
		$mappings->method('updateFromArray')->willReturnCallback(
			function (int $id, array $data): Mapping {
				$this->calls[] = 'mapping.update ' . json_encode([$id, $data]);
				$mapping = new Mapping();
				$mapping->setId($id);
				$mapping->setVersion($data['version'] ?? null);
				return $mapping;
			}
		);

		return new ImportHandler(
			catalog: new SchemaCatalog(
				registers: $this->createMock(RegisterMapper::class),
				schemas: $this->createMock(SchemaMapper::class),
				tables: $this->createMock(MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new ConfigurationImportRecords(
					configurations: $this->createMock(ConfigurationMapper::class),
					mappings: $mappings,
					appConfig: $this->createMock(IAppConfig::class)
				),
				schemaSteps: new SchemaImportSteps(),
				objectService: $this->createMock(ObjectService::class),
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: '/tmp', logger: $logger)
			)
		);
	}//end handler()

	private static function mapping(int $id, ?string $version): Mapping {
		$mapping = new Mapping();
		$mapping->setId($id);
		$mapping->setVersion($version);
		return $mapping;
	}//end mapping()

	/**
	 * @return array<string, array{0: array, 1: array<string, int>, 2: ?string, 3: bool, 4: array<int, Mapping>, 5: ?array, 6: array<int, string>}>
	 */
	public static function cases(): array {
		return [
			'no slug or name is skipped' => [
				['title' => 'x'], [], '1.0.0', false, [],
				null,
				['warning [ImportHandler] Mapping has no slug or name — skipping []'],
			],
			'new mapping takes the run version' => [
				['slug' => 'adres'], [], '2.0.0', false, [],
				['id' => 99, 'version' => '2.0.0'],
				['mapping.create {"slug":"adres","configurations":["cfg-uuid"],"version":"2.0.0"}'],
			],
			'new mapping without any version gets 0.0.1' => [
				['name' => 'Adres'], [], null, false, [],
				['id' => 99, 'version' => '0.0.1'],
				['mapping.create {"name":"Adres","configurations":["cfg-uuid"],"version":"0.0.1"}'],
			],
			'new mapping keeps its own version' => [
				['slug' => 'adres', 'version' => '3.1.0'], [], '2.0.0', false, [],
				['id' => 99, 'version' => '3.1.0'],
				['mapping.create {"slug":"adres","version":"3.1.0","configurations":["cfg-uuid"]}'],
			],
			'a failing lookup falls through to create' => [
				['slug' => 'adres'], ['adres' => 7], '2.0.0', false, [],
				['id' => 99, 'version' => '2.0.0'],
				[
					'mapping.find [7,true]',
					'debug [ImportHandler] Existing mapping lookup failed, will create new {"slug":"adres","error":"no mapping 7"}',
					'mapping.create {"slug":"adres","configurations":["cfg-uuid"],"version":"2.0.0"}',
				],
			],
			'an equal version is skipped' => [
				['slug' => 'adres'], ['adres' => 7], '2.0.0', false, [7 => self::mapping(7, '2.0.0')],
				['id' => 7, 'version' => '2.0.0'],
				[
					'mapping.find [7,true]',
					"debug [ImportHandler] Skipping mapping 'adres': v2.0.0 <= v2.0.0 []",
				],
			],
			'an older version is skipped' => [
				['slug' => 'adres', 'version' => '1.0.0'], ['adres' => 7], '2.0.0', false, [7 => self::mapping(7, '2.0.0')],
				['id' => 7, 'version' => '2.0.0'],
				[
					'mapping.find [7,true]',
					"debug [ImportHandler] Skipping mapping 'adres': v1.0.0 <= v2.0.0 []",
				],
			],
			'a newer version updates' => [
				['slug' => 'adres'], ['adres' => 7], '2.1.0', false, [7 => self::mapping(7, '2.0.0')],
				['id' => 7, 'version' => '2.1.0'],
				[
					'mapping.find [7,true]',
					'mapping.update [7,{"slug":"adres","configurations":["cfg-uuid"],"version":"2.1.0"}]',
				],
			],
			'an existing mapping without a version is upgraded from 0.0.0' => [
				['slug' => 'adres'], ['adres' => 7], null, false, [7 => self::mapping(7, null)],
				['id' => 7, 'version' => '0.0.1'],
				[
					'mapping.find [7,true]',
					'mapping.update [7,{"slug":"adres","configurations":["cfg-uuid"],"version":"0.0.1"}]',
				],
			],
			'force updates over an equal version' => [
				['slug' => 'adres'], ['adres' => 7], '2.0.0', true, [7 => self::mapping(7, '2.0.0')],
				['id' => 7, 'version' => '2.0.0'],
				[
					'mapping.find [7,true]',
					'mapping.update [7,{"slug":"adres","configurations":["cfg-uuid"],"version":"2.0.0"}]',
				],
			],
		];
	}//end cases()

	#[DataProvider('cases')]
	public function testImportMappingIsCharacterised(
		array $data,
		array $map,
		?string $version,
		bool $force,
		array $stored,
		?array $expected,
		array $calls
	): void {
		$handler = $this->handler();
		$this->stored = $stored;
		$configuration = new Configuration();
		$configuration->setUuid('cfg-uuid');
		$run = new ImportRun(data: [], configuration: $configuration);
		$run->version        = $version;
		$run->force          = $force;
		$run->slugsAndIdsMap = $map;

		$result = self::importedMappingsOf($handler)->importOne(run: $run, data: $data);

		$actual = $result === null ? null : ['id' => $result->getId(), 'version' => $result->getVersion()];
		$this->assertSame($expected, $actual);
		$this->assertSame($calls, $this->calls);
	}//end testImportMappingIsCharacterised()

	/**
	 * The mapping importer over the handler's own mapping store and logger.
	 *
	 * @param ImportHandler $handler The handler under test.
	 *
	 * @return ImportedMappings
	 */
	private static function importedMappingsOf(ImportHandler $handler): ImportedMappings {
		$read = static fn (string $name): mixed => (new \ReflectionProperty(ImportHandler::class, $name))->getValue($handler);
		return new ImportedMappings(mappings: $read('mappingMapper'), logger: $read('logger'));
	}//end importedMappingsOf()
}//end class
