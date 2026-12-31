<?php

/**
 * ServiceRegistrar registers the request-scoped services, the seams and the hand-built object services in a fixed order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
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
		'OCA\OpenRegister\Service\Organisation\OrganisationPlatformServices::$settingsService' => 'No construction cycle today. Left out because, wired, it would write both'
			. ' `defaultOrganisation` and `organisation.default_organisation` and read the nested key;'
			. ' the two keys already diverge (see the comment on the factory).',
		'OCA\OpenRegister\Service\File\FolderManagementHandler::$fileService' => 'Resolved on first use through the container the factory passes:'
			. ' FileService takes this handler, so constructor injection would be a cycle.',
	];

	/**
	 * Optional dependencies a service keeps inside a collaborator, mapped to the property holding it.
	 *
	 * The collaborator is a parameter object, so the assertion descends into it and checks the
	 * dependency there (ManagedFolderPaths::$documentStore).
	 *
	 * @var array<string,string>
	 */
	private const HELD_BY = [
		'OCA\OpenRegister\Service\File\FolderManagementHandler::$documentStore' => 'paths',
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
				'OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface',
				'OCA\OpenRegister\Service\SchemaImport\SchemaImportService',
				'OCA\OpenRegister\Service\OrganisationService',
				'OCA\OpenRegister\Service\Object\CacheHandler',
				'OCA\OpenRegister\Service\ObjectService',
				'OCA\OpenRegister\Service\File\FolderManagementHandler',
				'OCA\OpenRegister\Service\Schema\SchemaDiffService',
				'OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner',
				'OCA\OpenRegister\Service\Schema\SchemaVersioningService',
				'OCA\OpenRegister\Service\Schema\SchemaRevalidationService',
				'OCA\OpenRegister\Service\Schema\SchemaMigrationService',
				'OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchTransport',
				'OCA\OpenRegister\Service\SchemaImport\Fetch\FetchUrlGuard',
				'OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices',
				'OCA\OpenRegister\Service\Object\RenderFileSources',
			],
			$context->services
		);
	}//end testRegistersTheServicesInOrder()

	/**
	 * Every factory builds an instance of the name it is registered under.
	 *
	 * The container hands each factory a test double for every service it asks
	 * for; a final class it cannot double is built from doubles of its own
	 * constructor parameters (ObjectService unpacks its collaborator bundles
	 * in its constructor, so an unconstructed bundle would not do). The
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
					$doubles[$id] = $this->doubleOf(id: $id);
				}

				return $doubles[$id];
			}
		);

		foreach ($context->factories as $name => $factory) {
			$service = $factory($container);
			$this->assertInstanceOf($name, $service, $name);
			$this->assertFactorySuppliedEveryOptionalDependency(service: $service, allowList: self::LEFT_OUT, properties: self::HELD_BY);
		}
	}//end testEveryFactoryBuildsItsService()

	/**
	 * The ObjectService factory leaves the write bundle unbuilt: a read never constructs the save, removal and history handlers.
	 *
	 * @return void
	 */
	public function testTheObjectServiceFactoryDoesNotBuildTheWriteBundle(): void {
		$context = new RecordingRegistrationContext();
		ServiceRegistrar::register(context: $context);

		$requested = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$requested) {
				$requested[] = $id;
				return $this->doubleOf(id: $id);
			}
		);

		$service = $context->factories[\OCA\OpenRegister\Service\ObjectService::class]($container);

		$this->assertInstanceOf(\OCA\OpenRegister\Service\ObjectService::class, $service);
		$this->assertSame(
			[
				'OCA\OpenRegister\Service\Object\Collaborators\ObjectQueryServices',
				'OCA\OpenRegister\Service\Object\Collaborators\ObjectAccessServices',
				'OCA\OpenRegister\Service\Object\Collaborators\ObjectPlatformServices',
			],
			$requested
		);
	}//end testTheObjectServiceFactoryDoesNotBuildTheWriteBundle()

	/**
	 * A double for a service id: a mock, or for a final class an instance built from doubles of its constructor parameters.
	 *
	 * @param string $id The class or interface name.
	 *
	 * @return object
	 */
	private function doubleOf(string $id): object {
		$class = new ReflectionClass(objectOrClass: $id);
		if ($class->isFinal() === false) {
			return $this->createMock($id);
		}

		$constructor = $class->getConstructor();
		if ($constructor === null) {
			return $class->newInstance();
		}

		$arguments = [];
		foreach ($constructor->getParameters() as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof \ReflectionNamedType && $type->isBuiltin() === false) {
				$arguments[] = $this->doubleOf(id: $type->getName());
				continue;
			}

			$default = null;
			if ($parameter->isDefaultValueAvailable() === true) {
				$default = $parameter->getDefaultValue();
			}

			$arguments[] = $default;
		}

		return $class->newInstanceArgs(args: $arguments);
	}//end doubleOf()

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
