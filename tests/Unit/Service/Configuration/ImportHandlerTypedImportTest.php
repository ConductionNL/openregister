<?php

/**
 * ImportHandler's typed import: the deprecated importFromJson() wrapper hands every field to importConfiguration().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use Exception;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Service\Configuration\ConfigurationJsonImport;
use OCA\OpenRegister\Service\Configuration\ImportHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The wrapper and the typed form are one import: same fields in, same result out.
 */
#[CoversClass(ImportHandler::class)]
#[UsesClass(ConfigurationJsonImport::class)]
#[UsesClass(Configuration::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Configuration\ArrayStructure::class)]
final class ImportHandlerTypedImportTest extends TestCase {

	/**
	 * The deprecated wrapper passes the data, configuration, owner, app ID, version and force flag as one import.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @return void
	 */
	public function testTheWrapperHandsEveryFieldToTheTypedImport(): void {
		$configuration = new Configuration();
		$data          = ['components' => ['schemas' => []]];
		$received      = [];

		$handler = $this->getMockBuilder(className: ImportHandler::class)
			->disableOriginalConstructor()
			->onlyMethods(['importConfiguration'])
			->getMock();
		$handler->expects($this->once())->method('importConfiguration')->willReturnCallback(
			function (ConfigurationJsonImport $import) use (&$received): array {
				$received = [$import->data, $import->configuration, $import->owner(), $import->appId(), $import->version(), $import->force()];
				return ['schemas' => ['s']];
			}
		);

		$result = $handler->importFromJson(data: $data, configuration: $configuration, owner: 'me', appId: 'app', version: '1.0.0', force: true);

		self::assertSame(expected: ['schemas' => ['s']], actual: $result);
		self::assertSame(expected: [$data, $configuration, 'me', 'app', '1.0.0', true], actual: $received);
	}//end testTheWrapperHandsEveryFieldToTheTypedImport()

	/**
	 * The wrapper's defaults reach the typed import unchanged: no owner, app, version, and not forced.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @return void
	 */
	public function testTheWrapperDefaultsReachTheTypedImport(): void {
		$received = [];
		$handler  = $this->getMockBuilder(className: ImportHandler::class)
			->disableOriginalConstructor()
			->onlyMethods(['importConfiguration'])
			->getMock();
		$handler->method('importConfiguration')->willReturnCallback(
			function (ConfigurationJsonImport $import) use (&$received): array {
				$received = [$import->configuration, $import->owner(), $import->appId(), $import->version(), $import->force()];
				return [];
			}
		);

		$handler->importFromJson(data: ['components' => []]);

		self::assertSame(expected: [null, null, null, null, false], actual: $received);
	}//end testTheWrapperDefaultsReachTheTypedImport()

	/**
	 * The typed import refuses an import without a Configuration, before anything is read.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 *
	 * @return void
	 */
	public function testTheTypedImportRefusesAnImportWithoutAConfiguration(): void {
		$handler = $this->getMockBuilder(className: ImportHandler::class)
			->disableOriginalConstructor()
			->onlyMethods([])
			->getMock();

		$this->expectException(exception: Exception::class);
		$this->expectExceptionMessage(message: 'must be called with a Configuration entity');

		$handler->importConfiguration(import: new ConfigurationJsonImport(data: ['components' => []]));
	}//end testTheTypedImportRefusesAnImportWithoutAConfiguration()
}//end class
