<?php

/**
 * AppHostRegistrar hands every AppHost contract binding to the registration context.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\AppContainerLocator;
use OCA\OpenRegister\AppHost\AppHostRegistrar;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleManifestLoader;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleManifestLoaderInterface;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleManifestReader;
use OCA\OpenRegister\AppHost\Service\RegisterDocumentLoader;
use OCA\OpenRegister\AppHost\Service\RegisterDocumentLoaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\RegisterDocumentsInterface;
use OCA\OpenRegister\Kernel\Contracts\AppContainerFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TwigFunctionsInstallerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\OnDiskSchedulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ScheduleManifestReaderInterface;
use OCA\OpenRegister\Twig\MappingTwigInstaller;
use OCA\OpenRegister\Twig\MappingTwigInstallerInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * A leaf app's register() call must alias each contract to its service, and nothing else.
 */
class AppHostRegistrarTest extends TestCase {

	public function testRegisterAliasesEveryContractToItsServiceInOrder(): void {
		$calls = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->exactly(count: 8))
			->method('registerServiceAlias')
			->willReturnCallback(
				static function (string $alias, string $target) use (&$calls): void {
					$calls[] = [$alias, $target];
				}
			);
		$context->expects($this->never())->method('registerService');

		AppHostRegistrar::register(context: $context);

		$this->assertSame(
			[
				[ScheduleManifestLoaderInterface::class, ScheduleManifestLoader::class],
				[OnDiskSchedulesInterface::class, ScheduleManifestLoader::class],
				[ScheduleManifestReaderInterface::class, ScheduleManifestReader::class],
				[RegisterDocumentLoaderInterface::class, RegisterDocumentLoader::class],
				[RegisterDocumentsInterface::class, RegisterDocumentLoader::class],
				[AppContainerFinderInterface::class, AppContainerLocator::class],
				[MappingTwigInstallerInterface::class, MappingTwigInstaller::class],
				[TwigFunctionsInstallerInterface::class, MappingTwigInstaller::class],
			],
			$calls
		);
	}//end testRegisterAliasesEveryContractToItsServiceInOrder()

	/**
	 * OpenRegister's own Marketplace page gets the generic store controller under its conventional name,
	 * since the app ships no StoreController of its own.
	 *
	 * @return void
	 */
	public function testOpenRegisterGetsTheGenericStoreControllerUnderItsOwnName(): void {
		$context = new RecordingRegistrationContext();

		AppHostRegistrar::aliasOwnStoreController(context: $context);

		$this->assertFalse(class_exists('OCA\\OpenRegister\\Controller\\StoreController'));
		$this->assertSame(['OCA\\OpenRegister\\Controller\\StoreController'], array_keys($context->factories));
	}//end testOpenRegisterGetsTheGenericStoreControllerUnderItsOwnName()
}//end class
