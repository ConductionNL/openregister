<?php

/**
 * AppRegisterImport — hands a register document to the Kernel import port.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\AppRegisterImport;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Verifies the importer looks the port up per call and passes the document on.
 */
class AppRegisterImportTest extends TestCase {

	/**
	 * The port receives the app id, data, version and force flag; its result comes back.
	 *
	 * @return void
	 */
	public function testRunPassesTheDocumentToTheImportPort(): void {
		$seen = null;
		$port = new class ($seen) {

			public function __construct(public mixed &$seen) {
			}

			public function importApp(object $import): array {
				$this->seen = $import;
				return ['version' => '1.2.3'];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with('OCA\OpenRegister\Kernel\Contracts\Core\AppConfigurationImportInterface')
			->willReturn($port);

		$importer = new AppRegisterImport(container: $container, appManager: $this->createMock(IAppManager::class), appId: 'myapp');
		$result = $importer->run(data: ['info' => 'x'], version: '1.2.3', force: true);

		$this->assertSame(['version' => '1.2.3'], $result);
		$this->assertSame('myapp', $seen->appId);
		$this->assertSame(['info' => 'x'], $seen->data);
		$this->assertSame('1.2.3', $seen->version);
		$this->assertTrue($seen->force);
	}//end testRunPassesTheDocumentToTheImportPort()

	/**
	 * An import that returns nothing comes back as an empty array.
	 *
	 * @return void
	 */
	public function testRunReturnsAnEmptyArrayWhenThePortReturnsNothing(): void {
		$port = new class () {

			public function importApp(object $import): ?array {
				return null;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($port);

		$importer = new AppRegisterImport(container: $container, appManager: $this->createMock(IAppManager::class), appId: 'myapp');

		$this->assertSame([], $importer->run(data: [], version: '0', force: false));
	}//end testRunReturnsAnEmptyArrayWhenThePortReturnsNothing()
}//end class
