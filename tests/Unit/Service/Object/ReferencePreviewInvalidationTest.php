<?php

/**
 * ReferencePreviewInvalidation: clearing the reference previews of a saved object.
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\DeepLinkRegistryService;
use OCA\OpenRegister\Service\Object\ReferencePreviewInvalidation;
use OCA\OpenRegister\Service\Object\SavedObjectScope;
use OCA\OpenRegister\Service\Reference\ObjectPreviewFormatter;
use OCA\OpenRegister\Service\Reference\ObjectPreviewSources;
use OCP\Collaboration\Reference\IReferenceManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every canonical URL collapses to one cache prefix that is cleared once; the deep link is cleared when there is one.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ReferencePreviewInvalidation::class)]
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
final class ReferencePreviewInvalidationTest extends TestCase {

	private const UUID = '0b7c2f1e-4d3a-4b5c-9e8f-1a2b3c4d5e6f';

	/**
	 * The cache prefixes that were invalidated, in order.
	 *
	 * @var list<string>
	 */
	private array $cleared = [];

	/**
	 * The arguments the deep link registry was asked to resolve.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $resolved = [];

	/**
	 * An invalidation whose deep link registry answers that URL.
	 *
	 * @param string|null $deepLink The deep link, or null when none is registered.
	 *
	 * @return ReferencePreviewInvalidation
	 */
	private function invalidation(?string $deepLink): ReferencePreviewInvalidation {
		$references = $this->createMock(IReferenceManager::class);
		$references->method('invalidateCache')->willReturnCallback(
			function (string $cachePrefix): void {
				$this->cleared[] = $cachePrefix;
			}
		);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturn('https://cloud.example/');

		$deepLinks = $this->createMock(DeepLinkRegistryService::class);
		$deepLinks->method('resolveUrl')->willReturnCallback(
			function (int $registerId, int $schemaId, array $objectData) use ($deepLink): ?string {
				$this->resolved[] = ['registerId' => $registerId, 'schemaId' => $schemaId, 'objectData' => $objectData];
				return $deepLink;
			}
		);

		$formatter = new ObjectPreviewFormatter(
			urlGenerator: $urls,
			l10n: $this->createMock(IL10N::class),
			sources: new ObjectPreviewSources(
				container: new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectOperationsInterface::class)),
				deepLinkRegistry: $deepLinks,
				schemaMapper: $this->createMock(SchemaMapperInterface::class),
				registerMapper: $this->createMock(RegisterMapperInterface::class)
			),
			logger: $this->createMock(LoggerInterface::class)
		);

		return new ReferencePreviewInvalidation(references: $references, formatter: $formatter, deepLinks: $deepLinks);
	}//end invalidation()

	/**
	 * A saved object in register 3, schema 5.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return SavedObjectScope
	 */
	private static function saved(array $data): SavedObjectScope {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setObject($data);

		return new SavedObjectScope(object: $object, registerId: 3, schemaId: 5);
	}//end saved()

	/**
	 * The three canonical URL shapes share one prefix, cleared once, then the deep link is cleared.
	 *
	 * @return void
	 */
	public function testThePrefixIsClearedOnceAndTheDeepLinkAfterIt(): void {
		$this->invalidation(deepLink: 'https://cloud.example/apps/zaken/#/case/1')->invalidate(saved: self::saved(data: ['title' => 'Case']));

		$this->assertSame(['3/5/'.self::UUID, 'https://cloud.example/apps/zaken/#/case/1'], $this->cleared);
	}//end testThePrefixIsClearedOnceAndTheDeepLinkAfterIt()

	/**
	 * The deep link is resolved from the object's fields with the identity triple laid over them.
	 *
	 * @return void
	 */
	public function testTheDeepLinkIsResolvedWithTheIdentityTriple(): void {
		$this->invalidation(deepLink: null)->invalidate(saved: self::saved(data: ['title' => 'Case', 'uuid' => 'stale', 'register' => 99]));

		$this->assertSame(
			[
				[
					'registerId' => 3,
					'schemaId'   => 5,
					'objectData' => ['id' => self::UUID, 'title' => 'Case', 'uuid' => self::UUID, 'register' => 3, 'schema' => 5],
				],
			],
			$this->resolved
		);
	}//end testTheDeepLinkIsResolvedWithTheIdentityTriple()

	/**
	 * Without a registered deep link only the canonical prefix is cleared.
	 *
	 * @return void
	 */
	public function testNoDeepLinkClearsOnlyThePrefix(): void {
		$this->invalidation(deepLink: null)->invalidate(saved: self::saved(data: []));

		$this->assertSame(['3/5/'.self::UUID], $this->cleared);
	}//end testNoDeepLinkClearsOnlyThePrefix()
}//end class
