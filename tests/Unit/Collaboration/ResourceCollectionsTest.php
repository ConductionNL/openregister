<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Collaboration;

use OCA\OpenRegister\Collaboration\ObjectResourceProvider;
use OCA\OpenRegister\Collaboration\ResourceCollections;
use OCP\Collaboration\Resources\CollectionException;
use OCP\Collaboration\Resources\ICollection;
use OCP\Collaboration\Resources\IManager;
use OCP\Collaboration\Resources\IResource;
use OCP\Collaboration\Resources\ResourceException;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
 */
class ResourceCollectionsTest extends TestCase {

	public function testACollectionCoreRefusesIsNull(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('getCollectionForUser')->willThrowException(new CollectionException('no'));

		$this->assertNull((new ResourceCollections(manager: $manager))->collectionFor(collectionId: 3, actor: $this->createMock(IUser::class)));
	}

	public function testAddAndRemoveCallTheCollection(): void {
		$resource = $this->createMock(IResource::class);
		$manager = $this->createMock(IManager::class);
		$manager->method('createResource')->with(ObjectResourceProvider::TYPE, 'u1')->willReturn($resource);
		$collection = $this->createMock(ICollection::class);
		$collection->expects($this->once())->method('addResource')->with($resource);
		$collection->expects($this->once())->method('removeResource')->with($resource);

		$collections = new ResourceCollections(manager: $manager);
		$this->assertTrue($collections->change(collection: $collection, resourceId: 'u1', adding: true));
		$this->assertTrue($collections->change(collection: $collection, resourceId: 'u1', adding: false));
	}

	public function testARefusedChangeReportsFalse(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('createResource')->willReturn($this->createMock(IResource::class));
		$collection = $this->createMock(ICollection::class);
		$collection->method('addResource')->willThrowException(new ResourceException('dup'));

		$this->assertFalse((new ResourceCollections(manager: $manager))->change(collection: $collection, resourceId: 'u1', adding: true));
	}
}
