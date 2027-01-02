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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\LocalConfigurationFile::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationFileImport::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\AppConfigurationRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportDuplicates::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\RejectedSchemaReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SchemaImportSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedRelatedItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedRegisterBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ShippedSchemaBaseline::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\AppImportJobRun::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterImport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ApplicationRegisterStore::class)]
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
				runtime: new \OCA\OpenRegister\Service\Configuration\ImportHandlerRuntime(appDataPath: sys_get_temp_dir(), logger: $logger)
			)
		);
	}//end handler()
}//end class
