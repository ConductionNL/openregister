<?php

/**
 * ServiceRegistrar registers the request-scoped services, the seams and the hand-built object services in a fixed order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ObjectFilesInterface;
use OCA\OpenRegister\Service\ServiceRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\FactoryWiringAssertions;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\IAppContainer;
use OCP\ICacheFactory;
use OCP\IMemcache;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

class ServiceRegistrarTest extends TestCase {
	use FactoryWiringAssertions;

	/**
	 * Optional dependencies these factories leave out on purpose.
	 *
	 * @var array<string,string>
	 */
	private const LEFT_OUT = [
		'OCA\OpenRegister\Service\OrganisationService::$settingsService'      => 'No construction cycle today. Left out because, wired, it would write both'
			. ' `defaultOrganisation` and `organisation.default_organisation` and read the nested key;'
			. ' the two keys already diverge (see the comment on the factory).',
		'OCA\OpenRegister\Service\File\FolderManagementHandler::$fileService' => 'Resolved on first use through the container the factory passes:'
			. ' FileService takes this handler, so constructor injection would be a cycle.',
	];

	/**
	 * register() registers the request-scoped services, the seams and the hand-built object services, in this order.
	 *
	 * @return void
	 */
	public function testRegistersTheServicesInOrder(): void {
		$context = new RecordingRegistrationContext();
		ServiceRegistrar::register(context: $context);

		$this->assertSame(
			[
				'OCA\OpenRegister\Service\LanguageService',
				'OCA\OpenRegister\Service\RegisterSlugResolver',
				'OCA\OpenRegister\Contract\RegisterSlugResolverInterface',
				'OCA\OpenRegister\Contract\ObjectFileReaderInterface',
				'OCA\OpenRegister\Service\ObjectFilesInterface',
				'OCA\OpenRegister\Service\SchemaImport\SchemaImportService',
				'OCA\OpenRegister\Service\OrganisationService',
				'OCA\OpenRegister\Service\Object\CacheHandler',
				'OCA\OpenRegister\Service\File\FolderManagementHandler',
			],
			$context->services
		);
	}//end testRegistersTheServicesInOrder()

	/**
	 * Every factory builds an instance of the name it is registered under.
	 *
	 * The container hands each factory a test double for every service it asks
	 * for; a final class it cannot double is handed over unconstructed. The
	 * cache handler stores what the cache factory builds as a memcache. Each
	 * built service, and each parameter object it holds, must also hold every
	 * nullable object dependency its constructor declares, except those on
	 * LEFT_OUT.
	 *
	 * @return void
	 */
	public function testEveryFactoryBuildsItsService(): void {
		$context = new RecordingRegistrationContext();
		ServiceRegistrar::register(context: $context);

		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(IMemcache::class));

		// The stored-file port resolves to the file service, which also offers Core's object-files role.
		$doubles = [
			'OCP\ICacheFactory' => $cacheFactory,
			'OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface' => $this->createMock(ObjectFilesInterface::class),
		];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$doubles) {
				if (isset($doubles[$id]) === false) {
					$class = new ReflectionClass(objectOrClass: $id);
					$doubles[$id] = $class->isFinal() === true ? $class->newInstanceWithoutConstructor() : $this->createMock($id);
				}

				return $doubles[$id];
			}
		);

		foreach ($context->factories as $name => $factory) {
			$service = $factory($container);
			$this->assertInstanceOf($name, $service, $name);
			$this->assertFactorySuppliedEveryOptionalDependency(service: $service, allowList: self::LEFT_OUT);
		}
	}//end testEveryFactoryBuildsItsService()

	/**
	 * The office converter seam points at the converter that uses Nextcloud's conversion API.
	 *
	 * @return void
	 */
	public function testAStoredFilePortWithoutTheObjectFilesRoleIsRefused(): void {
		$context = new RecordingRegistrationContext();
		ServiceRegistrar::register(context: $context);

		// A port bound to a writer that does not also offer Core's object-files role.
		$writer    = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface::class);
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnMap([['OCA\OpenRegister\Kernel\Contracts\Core\StoredFileWriterInterface', $writer]]);

		$this->expectException(\LogicException::class);
		$this->expectExceptionMessage('The stored-file port must resolve to a service that implements ObjectFilesInterface.');
		$context->factories[ObjectFilesInterface::class]($container);
	}//end testAStoredFilePortWithoutTheObjectFilesRoleIsRefused()

	public function testTheOfficeConverterIsTheConversionManagerConverter(): void {
		$context = new RecordingRegistrationContext();
		\OCA\OpenRegister\Files\FilesRegistrar::register(context: $context);

		$this->assertContains(
			[
				'alias'  => 'OCA\OpenRegister\Files\Service\File\Pdf\Fallback\NcOfficeConverterInterface',
				'target' => 'OCA\OpenRegister\Files\Service\File\Office\ConversionManagerConverter',
			],
			$context->aliases
		);
	}//end testTheOfficeConverterIsTheConversionManagerConverter()
}//end class
