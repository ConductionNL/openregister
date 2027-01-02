<?php

/**
 * A remote grant's token opens its object, and every refusal is the same null.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTime;
use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AccessLinkReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Rbac\RemoteGrantObjectReader;
use OCA\OpenRegister\Service\Rbac\StoredFolderShares;
use OCP\Files\Folder;
use OCP\Share\Exceptions\ShareNotFound;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Rbac\RemoteGrantObjectReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ShareGrantAttributes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredFolderShares::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RemoteGrantObjectReaderTest extends TestCase {

	private const UUID = '0b6f6f4e-6d1a-4c55-9f43-2f3a1c9b7e10';

	private const FOLDER = 4711;

	/** @var IManager&MockObject */
	private IManager $shares;

	/** @var ObjectOperationsInterface&MockObject */
	private ObjectOperationsInterface $objects;

	/** @var AccessLinkReaderInterface&MockObject */
	private AccessLinkReaderInterface $projection;

	protected function setUp(): void {
		$this->shares     = $this->createMock(IManager::class);
		$this->objects    = $this->createMock(ObjectOperationsInterface::class);
		$this->projection = $this->createMock(AccessLinkReaderInterface::class);
	}

	private function reader(): RemoteGrantObjectReader {
		$folders = $this->createMock(MagicCrossTableReaderInterface::class);
		$folders->method('findFolderIdsByUuids')->willReturn([self::UUID => self::FOLDER]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($folders);

		$logger = $this->createMock(LoggerInterface::class);

		return new RemoteGrantObjectReader(
			$this->shares,
			new StoredFolderShares($logger, $container),
			$this->objects,
			$this->projection
		);
	}

	private function share(int $type = IShare::TYPE_REMOTE, int $permissions = 1, int $nodeId = self::FOLDER, ?DateTime $expires = null, string $name = self::UUID): IShare {
		$node = $this->createMock(Folder::class);
		$node->method('getName')->willReturn($name);

		$share = $this->createMock(IShare::class);
		$share->method('getShareType')->willReturn($type);
		$share->method('getPermissions')->willReturn($permissions);
		$share->method('getExpirationDate')->willReturn($expires);
		$share->method('getNodeType')->willReturn('folder');
		$share->method('getNode')->willReturn($node);
		$share->method('getNodeId')->willReturn($nodeId);
		$share->method('getNodeCacheEntry')->willReturn(null);
		$share->method('getAttributes')->willReturn(null);
		$share->method('getSharedWith')->willReturn('bob@nc-b.example');
		$share->method('getId')->willReturn('ocFederatedSharing:5');

		return $share;
	}

	private function liveObject(): ObjectEntity {
		$object = $this->createMock(ObjectEntity::class);
		$object->method('isSoftDeleted')->willReturn(false);

		return $object;
	}

	public function testTheGrantedObjectIsServedWithTheAccountlessProjection(): void {
		$this->shares->method('getShareByToken')->with('tok')->willReturn($this->share(permissions: 17));
		$object = $this->liveObject();
		$this->objects->expects($this->once())->method('find')
			->with(self::UUID, $this->anything(), true, true, \OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess::Unscoped)
			->willReturn($object);
		$this->projection->expects($this->once())->method('publish')->with($object)
			->willReturn(['id' => self::UUID, 'title' => 'Nota']);

		$this->assertSame(
			['object' => ['id' => self::UUID, 'title' => 'Nota'], 'permissions' => 17, 'grantee' => 'bob@nc-b.example'],
			$this->reader()->read('tok')
		);
	}

	public function testARemoteGroupGrantOpensItToo(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share(type: IShare::TYPE_REMOTE_GROUP));
		$this->objects->method('find')->willReturn($this->liveObject());
		$this->projection->method('publish')->willReturn(['id' => self::UUID]);

		$this->assertNotNull($this->reader()->read('tok'));
	}

	public function testAnUnknownTokenIsRefused(): void {
		$this->shares->method('getShareByToken')->willThrowException(new ShareNotFound());
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->reader()->read('nope'));
	}

	public function testAnEmptyTokenIsNotLookedUp(): void {
		$this->shares->expects($this->never())->method('getShareByToken');

		$this->assertNull($this->reader()->read('  '));
	}

	public function testALinkShareTokenNeverOpensAnObjectHere(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share(type: IShare::TYPE_LINK));
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->reader()->read('tok'));
	}

	public function testAGrantWithoutReadIsRefused(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share(permissions: 0));
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->reader()->read('tok'));
	}

	public function testAnExpiredGrantIsRefused(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share(expires: new DateTime('-1 day')));
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->reader()->read('tok'));
	}

	public function testAShareOfAnotherFolderWithTheObjectsNameIsRefused(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share(nodeId: 99));
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->reader()->read('tok'));
	}

	public function testAShareOfAnOrdinaryFolderIsRefused(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share(name: 'Projects'));
		$this->objects->expects($this->never())->method('find');

		$this->assertNull($this->reader()->read('tok'));
	}

	public function testADeletedObjectIsRefused(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share());
		$object = $this->createMock(ObjectEntity::class);
		$object->method('isSoftDeleted')->willReturn(true);
		$this->objects->method('find')->willReturn($object);
		$this->projection->expects($this->never())->method('publish');

		$this->assertNull($this->reader()->read('tok'));
	}

	public function testAnObjectThatNoLongerResolvesIsRefused(): void {
		$this->shares->method('getShareByToken')->willReturn($this->share());
		$this->objects->method('find')->willThrowException(new \RuntimeException('gone'));

		$this->assertNull($this->reader()->read('tok'));
	}
}
