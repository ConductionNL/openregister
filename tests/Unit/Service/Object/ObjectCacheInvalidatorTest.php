<?php

/**
 * ObjectCacheInvalidator: the caches cleared after a save.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ContactMatchCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectPreviewCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ContactMatchingService;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Kernel\Contracts\Core\DeepLinkResolverInterface;
use OCA\OpenRegister\Service\Object\ObjectCacheInvalidator;
use OCA\OpenRegister\Service\Object\SavedObjectScope;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewSources;
use OCP\AppFramework\IAppContainer;
use OCP\Collaboration\Reference\IReferenceManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Both caches are cleared after a save, and a failing one is logged without stopping the other.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectCacheInvalidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReferencePreviewInvalidation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SavedObjectScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ObjectPreviewSources::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ObjectCacheInvalidatorTest extends TestCase {

	private const UUID = '0b7c2f1e-4d3a-4b5c-9e8f-1a2b3c4d5e6f';

	/**
	 * The reference cache prefixes that were invalidated.
	 *
	 * @var list<string>
	 */
	private array $cleared = [];

	/**
	 * The object bodies dropped from the contact-match cache.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $contactDrops = [];

	/**
	 * The warnings logged, as message and context.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * An invalidator whose container answers the services, or throws for the failing ones.
	 *
	 * @param list<class-string> $failing The services the container cannot resolve.
	 *
	 * @return ObjectCacheInvalidator
	 */
	private function invalidator(array $failing = []): ObjectCacheInvalidator {
		$contacts = $this->createMock(ContactMatchCacheInterface::class);
		$contacts->method('invalidateCacheForObject')->willReturnCallback(
			function (array $object): void {
				$this->contactDrops[] = $object;
			}
		);

		$references = $this->createMock(IReferenceManager::class);
		$references->method('invalidateCache')->willReturnCallback(
			function (string $cachePrefix): void {
				$this->cleared[] = $cachePrefix;
			}
		);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example/');
		$registry = $this->createMock(DeepLinkRegistryService::class);
		$deepLinks = $this->createMock(DeepLinkResolverInterface::class);
		$deepLinks->method('resolveUrl')->willReturn(null);
		$formatter = new ObjectPreviewFormatter(
			urlGenerator: $urls,
			l10n: $this->createMock(IL10N::class),
			sources: new ObjectPreviewSources(
				container: new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectOperationsInterface::class)),
				deepLinkRegistry: $registry,
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				registerMapper: $this->createMock(RegisterMapperInterface::class)
			),
			logger: $this->createMock(LoggerInterface::class)
		);

		$services = [
			ContactMatchCacheInterface::class  => $contacts,
			IReferenceManager::class           => $references,
			ObjectPreviewCacheInterface::class => $formatter,
			DeepLinkResolverInterface::class   => $deepLinks,
		];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services, $failing): mixed {
				if (in_array(needle: $id, haystack: $failing, strict: true) === true) {
					throw new RuntimeException('cannot resolve '.$id);
				}

				return $services[$id];
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->warnings[] = [$message, $context];
			}
		);

		return new ObjectCacheInvalidator(container: $container, logger: $logger);
	}//end invalidator()

	/**
	 * A saved object in register 3, schema 5.
	 *
	 * @return SavedObjectScope
	 */
	private static function saved(): SavedObjectScope {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setObject(['title' => 'Case']);

		return new SavedObjectScope(object: $object, registerId: 3, schemaId: 5);
	}//end saved()

	/**
	 * A save drops the object from the contact-match cache and clears its reference preview.
	 *
	 * @return void
	 */
	public function testBothCachesAreCleared(): void {
		$this->invalidator()->afterSave(saved: self::saved());

		$this->assertSame([['id' => self::UUID, 'title' => 'Case']], $this->contactDrops);
		$this->assertSame(['3/5/'.self::UUID], $this->cleared);
		$this->assertSame([], $this->warnings);
	}//end testBothCachesAreCleared()

	/**
	 * A failing contact-match cache is logged with the object's identity and the previews are still cleared.
	 *
	 * @return void
	 */
	public function testAFailingContactCacheIsLoggedAndThePreviewsStillCleared(): void {
		$this->invalidator(failing: [ContactMatchCacheInterface::class])->afterSave(saved: self::saved());

		$this->assertSame(['3/5/'.self::UUID], $this->cleared);
		$this->assertCount(1, $this->warnings);
		[$message, $context] = $this->warnings[0];
		$this->assertSame('[ObjectService] Skipped contact-match cache invalidation: invalidation failed', $message);
		$this->assertSame(
			['exception' => 'cannot resolve '.ContactMatchCacheInterface::class, 'uuid' => self::UUID, 'register' => 3, 'schema' => 5],
			array_diff_key($context, ['file' => true, 'line' => true])
		);
	}//end testAFailingContactCacheIsLoggedAndThePreviewsStillCleared()

	/**
	 * A failing reference cache is logged and does not undo the contact-match drop.
	 *
	 * @return void
	 */
	public function testAFailingReferenceCacheIsLogged(): void {
		$this->invalidator(failing: [IReferenceManager::class])->afterSave(saved: self::saved());

		$this->assertSame([['id' => self::UUID, 'title' => 'Case']], $this->contactDrops);
		$this->assertSame([], $this->cleared);
		$this->assertCount(1, $this->warnings);
		$this->assertSame('[ObjectService] Skipped Smart Picker cache invalidation: invalidation failed', $this->warnings[0][0]);
		$this->assertSame(self::UUID, $this->warnings[0][1]['uuid']);
	}//end testAFailingReferenceCacheIsLogged()

	/**
	 * Each cache is answered by the area that keeps it, through the contract the save path asks for.
	 *
	 * @return void
	 */
	public function testTheCachesAreTheirAreasImplementationsOfTheCoreContracts(): void {
		$this->assertTrue(is_a(ContactMatchingService::class, ContactMatchCacheInterface::class, true));
		$this->assertTrue(is_a(ObjectPreviewFormatter::class, ObjectPreviewCacheInterface::class, true));
		$this->assertTrue(is_a(DeepLinkRegistryService::class, DeepLinkResolverInterface::class, true));
	}//end testTheCachesAreTheirAreasImplementationsOfTheCoreContracts()
}//end class
