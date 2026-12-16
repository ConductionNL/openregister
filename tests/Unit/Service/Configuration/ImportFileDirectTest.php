<?php

/**
 * Direct tests for ImportHandler::importFile's refusals.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use Exception;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Configuration\ConfigurationFileImport;
use OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use OCA\OpenRegister\Service\Configuration\SchemaImportSteps;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Configuration\ImportHandler
 * @uses   \OCA\OpenRegister\Service\Configuration\LocalConfigurationFile
 * @uses   \OCA\OpenRegister\Service\Configuration\ConfigurationFileImport
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Service\Configuration\AppConfigurationRecord
 * @uses \OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords
 * @uses \OCA\OpenRegister\Service\Configuration\ImportDuplicates
 * @uses \OCA\OpenRegister\Service\Configuration\ImportedSchemaShape
 * @uses \OCA\OpenRegister\Service\Configuration\RejectedSchemaReport
 * @uses \OCA\OpenRegister\Service\Configuration\SchemaImportSteps
 * @uses \OCA\OpenRegister\Service\Configuration\SeedRelatedItems
 * @uses \OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline
 * @uses \OCA\OpenRegister\Service\Configuration\ShippedSchemaBaseline
 * @uses \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Service\Configuration\ImportHandlerServices
 */
final class ImportFileDirectTest extends TestCase {

	/**
	 * Path => the reason the read refuses it.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refusedPaths(): array {
		return [
			'an absolute path'       => ['/etc/passwd', 'Invalid configuration file path: /etc/passwd'],
			'a path that climbs out' => ['apps/../../secret.json', 'Invalid configuration file path: apps/../../secret.json'],
			'a file that is not there' => ['apps/nothing-here-' . getmypid() . '.json', 'Configuration file not found: apps/nothing-here-'],
		];
	}//end refusedPaths()

	/**
	 * A file the read refuses is wrapped in one import failure that names the reason, and logged with the app and path.
	 *
	 * @param string $path   The configured file path.
	 * @param string $reason The read's own refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedPaths')]
	public function testARefusedFileFailsTheImportWithItsReason(string $path, string $reason): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged = [$message, $context['appId'] ?? null, $context['filePath'] ?? null];
			}
		);

		try {
			$this->handler(logger: $logger)->importFile(import: new ConfigurationFileImport(appId: 'dossiq', filePath: $path, version: '1.2.0'));
			$this->fail('the import of ' . $path . ' went ahead');
		} catch (Exception $e) {
			$this->assertStringStartsWith('Failed to import configuration from file: ' . $reason, $e->getMessage());
		}

		$this->assertStringStartsWith('[ImportHandler] Failed to import configuration from file: ' . $reason, $logged[0]);
		$this->assertSame('dossiq', $logged[1]);
		$this->assertSame($path, $logged[2]);
	}//end testARefusedFileFailsTheImportWithItsReason()

	/**
	 * The handler over mocked mappers, rooted in the temp directory.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return ImportHandler
	 */
	private function handler(LoggerInterface $logger): ImportHandler {
		return new ImportHandler(
			catalog: new SchemaCatalog(
				registers: $this->createMock(RegisterMapper::class),
				schemas: $this->createMock(SchemaMapper::class),
				tables: $this->createMock(MagicMapper::class)
			),
			services: new \OCA\OpenRegister\Service\Configuration\ImportHandlerServices(
				records: new ConfigurationImportRecords(
					configurations: $this->createMock(ConfigurationMapper::class),
					mappings: $this->createMock(MappingMapper::class),
					appConfig: $this->createMock(IAppConfig::class)
				),
				schemaSteps: new SchemaImportSteps(),
				objectService: $this->createMock(ObjectService::class),
				appDataPath: sys_get_temp_dir(),
				logger: $logger
			)
		);
	}//end handler()
}//end class
