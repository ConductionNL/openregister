<?php

/**
 * ShareLinkService edge tests: the share manager unreachable, no object
 * folder, the MAX_NODES cap on listing and lookup, and an audit entry that
 * fails after the share change already happened.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuard;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\ShareDraft;
use OCA\OpenRegister\Service\ShareLinkService;
use OCP\Files\FileInfo;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge tests for ShareLinkService.
 *
 * @covers \OCA\OpenRegister\Service\ShareLinkService
 * @uses   \OCA\OpenRegister\Service\Sharing\ObjectShareLookup
 * @uses   \OCA\OpenRegister\Service\ShareDraft
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\Object\PermissionAsk
 * @uses   \OCA\OpenRegister\Service\Object\PermissionCheckOptions
 * @uses   \OCA\OpenRegister\Service\ShareRequest
 */
class ShareLinkServiceEdgeTest extends TestCase {

	private function node(int $id, string $type = FileInfo::TYPE_FILE): Node {
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn($id);
		$node->method('getName')->willReturn('f' . $id . '.txt');
		$node->method('getType')->willReturn($type);
		$node->method('getMimetype')->willReturn('text/plain');
		$node->method('getSize')->willReturn(1);
		return $node;
	}//end node()

	/**
	 * @param list<Node> $children The folder's children.
	 */
	private function folder(array $children): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn($children);
		return $folder;
	}//end folder()

	/**
	 * @return list<Node> Count nodes, ids 1..count.
	 */
	private function nodes(int $count): array {
		$nodes = [];
		for ($i = 1; $i <= $count; $i++) {
			$nodes[] = $this->node($i);
		}

		return $nodes;
	}//end nodes()

	/**
	 * @param array<string, object> $services Service id to instance.
	 */
	private function container(array $services): ContainerInterface {
		$guard = $this->createMock(FileRestrictionGuard::class);
		$guard->method('readableNodes')->willReturnCallback(static fn (array $nodes): array => array_values($nodes));
		$services += [FileReadRestrictionInterface::class => $guard];
		return new class($services) implements ContainerInterface {
			public function __construct(private array $services) {
			}

			public function get(string $id): object {
				if (isset($this->services[$id]) === true) {
					return $this->services[$id];
				}

				throw new class extends RuntimeException implements NotFoundExceptionInterface {
				};
			}

			public function has(string $id): bool {
				return isset($this->services[$id]);
			}
		};
	}//end container()

	private function session(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * The services of an object whose folder is the given one and whose update right is granted.
	 *
	 * @return array<string, object>
	 */
	private function managed(?Folder $folder, GrantChangeAuditor $auditor): array {
		$account = $this->createMock(IUser::class);
		$account->method('getUID')->willReturn('openregister');
		$files = new class($folder, $account) {
			public function __construct(private ?Folder $folder, private IUser $account) {
			}

			public function getObjectFolder(mixed $objectEntityOrId): ?Folder {
				return $this->folder;
			}

			public function getUser(): IUser {
				return $this->account;
			}
		};
		$entity = new ObjectEntity();
		$entity->setUuid('uuid-1');
		$entity->setSchema('3');
		$mapper = new class($entity) {
			public function __construct(private ObjectEntity $entity) {
			}

			public function find(string $uuid): ObjectEntity {
				return $this->entity;
			}
		};
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturn(new Schema());
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturn(true);

		return [
			'OCA\\OpenRegister\\Service\\FileService' => $files,
			FileAccountInterface::class => $files,
			'OCA\\OpenRegister\\Db\\MagicMapper' => $mapper,
			'OCA\\OpenRegister\\Db\\SchemaMapper' => $schemas,
			'OCA\\OpenRegister\\Service\\Object\\PermissionHandlerInterface' => $permissions,
			'OCA\\OpenRegister\\Service\\Rbac\\GrantChangeAuditor' => $auditor,
			'OCP\\IUserSession' => $this->session('alice'),
		];
	}//end managed()

	public function testUnreachableShareManagerIs503(): void {
		$service = new ShareLinkService($this->createMock(LoggerInterface::class), $this->container([]));

		$this->expectException(\Exception::class);
		$this->expectExceptionCode(503);
		$this->expectExceptionMessage('NC share manager is unreachable');
		$service->getLinkedShares('uuid-1');
	}//end testUnreachableShareManagerIs503()

	public function testNoObjectFolderHasNoShareableFiles(): void {
		$services = $this->managed(null, $this->createMock(GrantChangeAuditor::class));
		$service = new ShareLinkService($this->createMock(LoggerInterface::class), $this->container($services));

		$this->assertSame([], $service->getShareableFiles('uuid-1'));
	}//end testNoObjectFolderHasNoShareableFiles()

	public function testShareableFilesStopAtTheNodeCap(): void {
		$services = $this->managed($this->folder($this->nodes(52)), $this->createMock(GrantChangeAuditor::class));
		$service = new ShareLinkService($this->createMock(LoggerInterface::class), $this->container($services));

		$files = $service->getShareableFiles('uuid-1');
		$this->assertCount(50, $files);
		$this->assertSame(50, end($files)['fileId']);
	}//end testShareableFilesStopAtTheNodeCap()

	public function testAShareBeyondTheNodeCapIsNotInTheFolder(): void {
		$nodes = $this->nodes(51);
		$share = $this->createMock(IShare::class);
		$share->method('getNode')->willReturn($nodes[50]);
		$share->method('getSharedBy')->willReturn('alice');
		$manager = $this->createMock(IManager::class);
		$manager->method('getShareById')->willReturn($share);
		$manager->expects($this->never())->method('deleteShare');
		$services = ['OCP\\Share\\IManager' => $manager] + $this->managed($this->folder($nodes), $this->createMock(GrantChangeAuditor::class));
		$service = new ShareLinkService($this->createMock(LoggerInterface::class), $this->container($services));

		$this->expectExceptionCode(404);
		$service->revokeShare('uuid-1', 's1');
	}//end testAShareBeyondTheNodeCapIsNotInTheFolder()

	public function testAFailedGrantAuditIsLoggedAndTheShareStands(): void {
		$newShare = $this->createMock(IShare::class);
		$newShare->method('getId')->willReturn('s9');
		$manager = $this->createMock(IManager::class);
		$manager->method('newShare')->willReturn($newShare);
		$manager->expects($this->once())->method('createShare')->willReturn($newShare);
		$auditor = $this->createMock(GrantChangeAuditor::class);
		$auditor->expects($this->once())->method('recordGrant')->willThrowException(new RuntimeException('audit down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'ShareLinkService: a share change was not audited: audit down',
			['app' => 'openregister']
		);
		$services = ['OCP\\Share\\IManager' => $manager] + $this->managed($this->folder([$this->node(10)]), $auditor);
		$service = new ShareLinkService($logger, $this->container($services));

		$service->createShare('uuid-1', (new ShareDraft(10, IShare::TYPE_USER))->withRecipient('bob', 1));
	}//end testAFailedGrantAuditIsLoggedAndTheShareStands()

	public function testAFailedRevokeAuditIsLoggedAndTheShareIsGone(): void {
		$node = $this->node(10);
		$share = $this->createMock(IShare::class);
		$share->method('getNode')->willReturn($node);
		$share->method('getSharedBy')->willReturn('alice');
		$share->method('getShareType')->willReturn(IShare::TYPE_USER);
		$share->method('getSharedWith')->willReturn('bob');
		$share->method('getPermissions')->willReturn(1);
		$manager = $this->createMock(IManager::class);
		$manager->method('getShareById')->willReturn($share);
		$manager->expects($this->once())->method('deleteShare')->with($share);
		$auditor = $this->createMock(GrantChangeAuditor::class);
		$auditor->expects($this->once())->method('recordRevoke')->willThrowException(new RuntimeException('audit down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'ShareLinkService: a share change was not audited: audit down',
			['app' => 'openregister']
		);
		$services = ['OCP\\Share\\IManager' => $manager] + $this->managed($this->folder([$node]), $auditor);
		$service = new ShareLinkService($logger, $this->container($services));

		$service->revokeShare('uuid-1', 's1');
	}//end testAFailedRevokeAuditIsLoggedAndTheShareIsGone()
}//end class
