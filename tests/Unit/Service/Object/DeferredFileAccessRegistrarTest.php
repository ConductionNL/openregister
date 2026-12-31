<?php

/**
 * Unit tests for DeferredFileAccessRegistrar, the wiring of FileService's two holders.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\FileNodeLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices;
use OCA\OpenRegister\Service\Object\DeferredFileAccess;
use OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar;
use OCA\OpenRegister\Service\Object\RenderFileSources;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistryInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\Files\File;
use OCP\SystemTag\ISystemTagManager;
use OCP\SystemTag\ISystemTagObjectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Both holders are registered, built from the container, and leave FileService unresolved until used.
 */
#[UsesClass(\OCA\OpenRegister\Service\Object\DeferredFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderFileSources::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar::class)]
final class DeferredFileAccessRegistrarTest extends TestCase {

	/**
	 * The services the container holds, by id.
	 *
	 * @var array<string, object>
	 */
	private array $services = [];

	/**
	 * The ids the container was asked for, in order.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * Fill the container with mocks of every service the registrar reads.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->services = [
			CacheHandlerInterface::class         => $this->createMock(type: CacheHandlerInterface::class),
			ObjectSourceRegistryInterface::class => $this->createMock(type: ObjectSourceRegistryInterface::class),
			ObjectFileRecordsInterface::class    => $this->createMock(type: ObjectFileRecordsInterface::class),
			ISystemTagManager::class             => $this->createMock(type: ISystemTagManager::class),
			ISystemTagObjectMapper::class        => $this->createMock(type: ISystemTagObjectMapper::class),
			ObjectFolderAccessInterface::class   => $this->createMock(type: ObjectFolderAccessInterface::class),
			FileNodeLookupInterface::class       => $this->createMock(type: FileNodeLookupInterface::class),
		];
		$this->asked    = [];
	}

	/**
	 * Register binds both holders to factories that build them from the container.
	 *
	 * @return void
	 */
	public function testRegisterBindsBothHolders(): void {
		$factories = [];
		$context   = $this->createMock(type: IRegistrationContext::class);
		$context->expects($this->exactly(count: 2))
			->method(constraint: 'registerService')
			->willReturnCallback(
				callback: static function (string $name, callable $factory) use (&$factories): void {
					$factories[$name] = $factory;
				}
			);

		DeferredFileAccessRegistrar::register(context: $context);

		$this->assertSame(expected: [ObjectStorageServices::class, RenderFileSources::class], actual: array_keys($factories));
		$this->assertInstanceOf(expected: ObjectStorageServices::class, actual: $factories[ObjectStorageServices::class]($this->container()));
		$this->assertInstanceOf(expected: RenderFileSources::class, actual: $factories[RenderFileSources::class]($this->container()));
	}

	/**
	 * The storage bundle takes the container's services and a deferred folder access.
	 *
	 * @return void
	 */
	public function testStorageDefersFolderAccess(): void {
		$storage = DeferredFileAccessRegistrar::storage(container: $this->container());

		$this->assertInstanceOf(expected: DeferredFileAccess::class, actual: $storage->fileService);
		$this->assertSame(expected: $this->services[CacheHandlerInterface::class], actual: $storage->cacheHandler);
		$this->assertSame(expected: $this->services[ObjectSourceRegistryInterface::class], actual: $storage->objectSourceRegistry);
		$this->assertNotContains(needle: ObjectFolderAccessInterface::class, haystack: $this->asked);
	}

	/**
	 * The render file sources take the container's services and a deferred file lookup.
	 *
	 * @return void
	 */
	public function testRenderFilesDefersFileLookup(): void {
		$sources = DeferredFileAccessRegistrar::renderFiles(container: $this->container());

		$this->assertInstanceOf(expected: DeferredFileAccess::class, actual: $sources->fileService);
		$this->assertSame(expected: $this->services[ObjectFileRecordsInterface::class], actual: $sources->fileMapper);
		$this->assertSame(expected: $this->services[ISystemTagManager::class], actual: $sources->systemTagManager);
		$this->assertSame(expected: $this->services[ISystemTagObjectMapper::class], actual: $sources->systemTagMapper);
		$this->assertNotContains(needle: FileNodeLookupInterface::class, haystack: $this->asked);
	}

	/**
	 * The deferred file lookup resolves the container's lookup on first use and answers through it.
	 *
	 * @return void
	 */
	public function testRenderFilesLookupResolvesOnFirstUse(): void {
		$file = $this->createMock(type: File::class);
		$this->services[FileNodeLookupInterface::class]->expects($this->once())
			->method(constraint: 'getFileById')
			->with(42)
			->willReturn(value: $file);

		$sources = DeferredFileAccessRegistrar::renderFiles(container: $this->container());

		$this->assertSame(expected: $file, actual: $sources->fileService->getFileById(fileId: 42));
		$this->assertContains(needle: FileNodeLookupInterface::class, haystack: $this->asked);
	}

	/**
	 * A container over the service map that records every id asked for.
	 *
	 * @return ContainerInterface
	 */
	private function container(): ContainerInterface {
		$test = $this;

		return new class($test) implements ContainerInterface {
			/**
			 * Keep the test whose services and log are used.
			 *
			 * @param DeferredFileAccessRegistrarTest $test The test.
			 */
			public function __construct(private readonly DeferredFileAccessRegistrarTest $test) {
			}

			/**
			 * The service for an id, recorded in the test's log.
			 *
			 * @param string $id The id.
			 *
			 * @return mixed
			 */
			public function get(string $id): mixed {
				return $this->test->resolve(id: $id);
			}

			/**
			 * Whether the map holds an id.
			 *
			 * @param string $id The id.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return $this->test->holds(id: $id);
			}
		};
	}

	/**
	 * Resolve an id from the map and record the request.
	 *
	 * @param string $id The id.
	 *
	 * @return object
	 */
	public function resolve(string $id): object {
		$this->asked[] = $id;

		return $this->services[$id];
	}

	/**
	 * Whether the map holds an id.
	 *
	 * @param string $id The id.
	 *
	 * @return bool
	 */
	public function holds(string $id): bool {
		return isset($this->services[$id]);
	}
}
