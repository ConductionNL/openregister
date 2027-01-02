<?php

/**
 * Unit tests for AppPickerRegistrar.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Reference
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Reference;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchResultEntryFormatterInterface;
use OCA\OpenRegister\Reference\AppPickerReferenceProvider;
use OCA\OpenRegister\Reference\AppPickerRegistrar;
use OCA\OpenRegister\Search\AppPickerSearchProvider;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Service\Reference\AppRoute\AppPickerCatalog;
use OCA\OpenRegister\Service\Reference\AppRoute\AppRouteIndexes;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins that each declaring app gets its reference and search provider registered under its own name, and no other app does.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
#[CoversClass(AppPickerRegistrar::class)]
final class AppPickerRegistrarTest extends TestCase {

	/**
	 * The temporary root holding one directory per app.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Write pipelinq (declares an entry) and larpinq (does not).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root = sys_get_temp_dir().'/or-app-picker-reg-'.uniqid();
		$manifests  = [
			'pipelinq' => [
				'deepLinks'  => [['registerSlug' => 'pipelinq', 'schemaSlug' => 'lead', 'urlTemplate' => '/apps/pipelinq/leads/{uuid}']],
				'references' => ['picker' => true],
			],
			'larpinq'  => [
				'deepLinks' => [['registerSlug' => 'larpinq', 'schemaSlug' => 'character', 'urlTemplate' => '/apps/larpinq/characters/{uuid}']],
			],
		];
		foreach ($manifests as $appId => $manifest) {
			mkdir($this->root.'/'.$appId.'/src', 0777, true);
			file_put_contents($this->root.'/'.$appId.'/src/manifest.json', json_encode($manifest));
		}
	}//end setUp()

	/**
	 * Remove the temporary app directories.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach (['pipelinq', 'larpinq'] as $appId) {
			@unlink($this->root.'/'.$appId.'/src/manifest.json');
			@rmdir($this->root.'/'.$appId.'/src');
			@rmdir($this->root.'/'.$appId);
		}

		@rmdir($this->root);
	}//end tearDown()

	/**
	 * The catalog over the two apps and an in-memory cache.
	 *
	 * @param bool                 $broken Whether listing the enabled apps fails.
	 * @param LoggerInterface|null $logger Receives the catalog's warning.
	 *
	 * @return AppPickerCatalog
	 */
	private function catalog(bool $broken=false, ?LoggerInterface $logger=null): AppPickerCatalog {
		$apps = $this->createStub(type: IAppManager::class);
		if ($broken === true) {
			$apps->method('getEnabledApps')->willThrowException(new RuntimeException('no apps'));
		} else {
			$apps->method('getEnabledApps')->willReturn(['larpinq', 'pipelinq']);
		}

		$apps->method('isEnabledForAnyone')->willReturn(true);
		$apps->method('getAppPath')->willReturnCallback(fn (string $app): string => $this->root.'/'.$app);
		$apps->method('getAppVersion')->willReturn('1.0.0');
		$apps->method('getAppInfo')->willReturn(['name' => 'Pipelinq']);
		$apps->method('getAppIcon')->willReturn('/apps/pipelinq/img/app.svg');

		$stored = [];
		$cache  = $this->createStub(type: ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$stored): mixed {
			return ($stored[$key] ?? null);
		});
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$stored): bool {
			$stored[$key] = $value;
			return true;
		});
		$factory = $this->createStub(type: ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$indexes = new AppRouteIndexes(appManager: $apps, cacheFactory: $factory, logger: $this->createStub(type: LoggerInterface::class));
		return new AppPickerCatalog(indexes: $indexes, appManager: $apps, cacheFactory: $factory, logger: $logger);
	}//end catalog()

	/**
	 * A context that records the services and providers registered with it.
	 *
	 * @param array<string, callable> $services  Receives the service factories by name.
	 * @param list<string>            $providers Receives the reference and search provider names, prefixed by kind.
	 *
	 * @return IRegistrationContext
	 */
	private function context(array &$services, array &$providers): IRegistrationContext {
		$context = $this->createStub(type: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(static function (string $name, callable $factory) use (&$services): void {
			$services[$name] = $factory;
		});
		$context->method('registerReferenceProvider')->willReturnCallback(static function (string $name) use (&$providers): void {
			$providers[] = 'reference:'.$name;
		});
		$context->method('registerSearchProvider')->willReturnCallback(static function (string $name) use (&$providers): void {
			$providers[] = 'search:'.$name;
		});

		return $context;
	}//end context()

	/**
	 * Only pipelinq gets a pair, under its own names; larpinq gets none.
	 *
	 * @return void
	 */
	public function testEachDeclaringAppGetsItsOwnPair(): void {
		$services  = [];
		$providers = [];
		(new AppPickerRegistrar(catalog: $this->catalog()))
			->register(context: $this->context(services: $services, providers: $providers));

		$this->assertSame(
			['reference:OCA\\OpenRegister\\Reference\\AppPicker\\pipelinq', 'search:OCA\\OpenRegister\\Search\\AppPicker\\pipelinq'],
			$providers
		);
		$this->assertSame(
			['OCA\\OpenRegister\\Reference\\AppPicker\\pipelinq', 'OCA\\OpenRegister\\Search\\AppPicker\\pipelinq'],
			array_keys($services)
		);
	}//end testEachDeclaringAppGetsItsOwnPair()

	/**
	 * The registered factories build the app's entry and its search provider.
	 *
	 * @return void
	 */
	public function testTheFactoriesBuildTheAppsProviders(): void {
		$services  = [];
		$providers = [];
		(new AppPickerRegistrar(catalog: $this->catalog()))
			->register(context: $this->context(services: $services, providers: $providers));

		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				ObjectsProviderOutput::class => new ObjectsProviderOutput(
					l10n: $this->createStub(type: IL10N::class),
					resultFormatter: $this->createStub(type: SearchResultEntryFormatterInterface::class),
					logger: $this->createStub(type: LoggerInterface::class)
				),
				RegisterSchemaCatalogInterface::class => $this->createStub(type: RegisterSchemaCatalogInterface::class),
			}
		);

		$reference = $services['OCA\\OpenRegister\\Reference\\AppPicker\\pipelinq']($container);
		$search    = $services['OCA\\OpenRegister\\Search\\AppPicker\\pipelinq']($container);

		$this->assertInstanceOf(AppPickerReferenceProvider::class, $reference);
		$this->assertSame('openregister-ref-app-pipelinq', $reference->getId());
		$this->assertInstanceOf(AppPickerSearchProvider::class, $search);
		$this->assertSame('openregister_objects_app_pipelinq', $search->getId());
		$this->assertSame('Pipelinq', $search->getName());
		$this->assertSame($reference->getSupportedSearchProviderIds(), [$search->getId()]);
	}//end testTheFactoriesBuildTheAppsProviders()

	/**
	 * A failure to list the apps registers nothing, logs a warning and does not fail the boot.
	 *
	 * @return void
	 */
	public function testAFailureRegistersNothing(): void {
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$services  = [];
		$providers = [];
		(new AppPickerRegistrar(catalog: $this->catalog(broken: true, logger: $logger)))
			->register(context: $this->context(services: $services, providers: $providers));

		$this->assertSame([], $providers);
		$this->assertSame([], $services);
	}//end testAFailureRegistersNothing()

	/**
	 * Without a container, or one that cannot give the services, there is no registrar, and asking does not throw.
	 *
	 * @return void
	 */
	public function testNoServerNoRegistrar(): void {
		$this->assertNull(AppPickerRegistrar::forContainer(container: null));

		$empty = $this->createStub(type: ContainerInterface::class);
		$empty->method('get')->willThrowException(new RuntimeException('nothing here'));
		$this->assertNull(AppPickerRegistrar::forContainer(container: $empty));
	}//end testNoServerNoRegistrar()

	/**
	 * With a container that has the app manager, cache and logger, there is a registrar.
	 *
	 * @return void
	 */
	public function testAContainerGivesARegistrar(): void {
		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				IAppManager::class => $this->createStub(type: IAppManager::class),
				ICacheFactory::class => $this->createStub(type: ICacheFactory::class),
				LoggerInterface::class => $this->createStub(type: LoggerInterface::class),
			}
		);

		$this->assertInstanceOf(AppPickerRegistrar::class, AppPickerRegistrar::forContainer(container: $container));
	}//end testAContainerGivesARegistrar()
}//end class
