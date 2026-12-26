<?php

/**
 * DeletedRestore: the refusals of a restore, its response, the preview and the bulk restore count.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the trash bin restore pipeline.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\DeletedAccess;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedRestore;
use OCA\OpenRegister\Controller\Support\DeletedRestoreSteps;
use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionRetention;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindow;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\RenderObjectInterface;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for DeletedRestore.
 */
class DeletedRestoreTest extends TestCase {

	/**
	 * The object mapper.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	private MagicMapperInterface&MockObject $objects;

	/**
	 * The audit trail mapper.
	 *
	 * @var AuditTrailMapperInterface&MockObject
	 */
	private AuditTrailMapperInterface&MockObject $audit;

	/**
	 * The deleted-object authorizer.
	 *
	 * @var DeletedObjectAuthorizerInterface&MockObject
	 */
	private DeletedObjectAuthorizerInterface&MockObject $authorizer;

	/**
	 * The recovery window.
	 *
	 * @var DeletionWindowService&MockObject
	 */
	private DeletionWindowService&MockObject $window;

	/**
	 * Mock the mappers, the authorizer and the window; by default the user may restore.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects    = $this->createMock(MagicMapperInterface::class);
		$this->audit      = $this->createMock(AuditTrailMapperInterface::class);
		$this->authorizer = $this->createMock(DeletedObjectAuthorizerInterface::class);
		$this->window     = $this->createMock(DeletionWindowService::class);
		$this->authorizer->method('userMayActOnDeletedObject')->willReturnCallback(
			static fn (ObjectEntity $object, string $action): bool => $object->getUuid() !== 'forbidden' && $action === 'update'
		);
	}

	/**
	 * The restore pipeline over the mocks, without a cascade service.
	 *
	 * @return DeletedRestore
	 */
	private function restore(): DeletedRestore {
		$blank    = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$services = new DeletedControllerServices(
			store: new DeletedStore(
				objectEntityMapper: $this->objects,
				registerMapper: $this->createMock(RegisterMapperInterface::class),
				auditTrailMapper: $this->audit,
				deletion: new DeletionServiceBundle(
					window: $this->window,
					destroyRight: $blank(DestroyRightService::class),
					clock: $blank(RetentionClockService::class),
					destruction: $blank(DestructionServices::class),
					cascadeRestore: null
				)
			),
			access: new DeletedAccess(
				authorizer: $this->authorizer,
				renderObject: $this->createMock(RenderObjectInterface::class),
				userSession: $this->createMock(IUserSession::class)
			)
		);
		return new DeletedRestore(
			services: $services,
			steps: new DeletedRestoreSteps(services: $services, request: $this->createMock(IRequest::class))
		);
	}

	/**
	 * An object with this uuid, soft-deleted unless said otherwise.
	 *
	 * @param string $uuid    The uuid.
	 * @param bool   $deleted Whether it is in the trash.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid, bool $deleted=true): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		if ($deleted === true) {
			$object->setDeleted(['deleted' => '2026-01-01T00:00:00+00:00', 'deletedBy' => 'admin']);
		}
		return $object;
	}

	/**
	 * A live object is refused with 400 and nothing is restored.
	 *
	 * @return void
	 */
	public function testALiveObjectIsNotRestored(): void {
		$this->objects->expects($this->never())->method('restoreObject');
		$response = $this->restore()->restoreFound($this->object('o-1', deleted: false));
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'Object is not deleted'], $response->getData());
	}

	/**
	 * A user without the update right is refused with 403.
	 *
	 * @return void
	 */
	public function testAUserWithoutTheRightIsRefused(): void {
		$this->objects->expects($this->never())->method('restoreObject');
		$response = $this->restore()->restoreFound($this->object('forbidden'));
		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'User does not have permission to restore this object'], $response->getData());
	}

	/**
	 * A restore answers success with the window it was restored within, and records the restore once.
	 *
	 * @return void
	 */
	public function testARestoreAnswersWithItsWindowAndIsRecorded(): void {
		$window = new DeletionWindow(
			destroyableFrom: new DateTimeImmutable('+10 days'),
			daysRemaining: 10,
			retention: new DeletionRetention(days: 30, source: 'default'),
			deletedAt: new DateTimeImmutable('-20 days')
		);
		$this->window->method('windowOf')->willReturn($window);
		$this->objects->expects($this->once())->method('restoreObject')->with('o-1')->willReturn(new ObjectEntity());
		$this->audit->expects($this->once())->method('recordObjectEvent')->willReturn(new AuditTrail());
		$response = $this->restore()->restoreFound($this->object('o-1'));
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['success' => true, 'message' => 'Object restored successfully', 'restoredWithin' => $window->toArray()],
			$response->getData()
		);
	}

	/**
	 * Without a cascade service the preview says the cascade is not known.
	 *
	 * @return void
	 */
	public function testThePreviewWithoutACascadeService(): void {
		$response = $this->restore()->previewFound($this->object('o-1'));
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['root' => 'o-1', 'cascadeKnown' => false], $response->getData());
	}

	/**
	 * The preview applies the same refusals as the restore.
	 *
	 * @return void
	 */
	public function testThePreviewRefusesAsTheRestoreDoes(): void {
		$this->assertSame(400, $this->restore()->previewFound($this->object('o-1', deleted: false))->getStatus());
		$this->assertSame(403, $this->restore()->previewFound($this->object('forbidden'))->getStatus());
	}

	/**
	 * The bulk restore counts the restored objects; a refused or unreadable one is not counted.
	 *
	 * @return void
	 */
	public function testTheBulkRestoreCountsRestoredObjects(): void {
		$this->objects->method('find')->willReturnCallback(
			function (string $identifier, mixed $register, mixed $schema, bool $includeDeleted): ObjectEntity {
				$this->assertTrue($includeDeleted);
				if ($identifier === 'gone') {
					throw new RuntimeException('read failed');
				}
				return $this->object($identifier);
			}
		);
		$this->objects->method('restoreObject')->willReturn(new ObjectEntity());
		$count = $this->restore()->restoreEach([$this->object('o-1'), $this->object('forbidden'), $this->object('gone'), $this->object('o-2')]);
		$this->assertSame(2, $count);
	}
}
