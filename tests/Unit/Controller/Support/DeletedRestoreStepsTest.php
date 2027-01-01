<?php

/**
 * DeletedRestoreSteps: restoring a deleted object, its dependants, and the audit rows.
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
 * @spec exclude Unit test of the trash bin restore steps.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DeletedAccess;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedRestoreSteps;
use OCA\OpenRegister\Controller\Support\DeletedStore;
use OCA\OpenRegister\Controller\Support\DeletedStoreMappers;
use OCA\OpenRegister\Controller\Support\DeletedStoreObjects;
use OCA\OpenRegister\Controller\Support\DeletedStoreTrail;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreResult;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreService;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\Deletion\DestroyRightService;
use OCA\OpenRegister\Service\Deletion\DestructionServices;
use OCA\OpenRegister\Service\Deletion\RetentionClockService;
use OCA\OpenRegister\Service\Object\RenderObjectInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Tests for DeletedRestoreSteps.
 */
class DeletedRestoreStepsTest extends TestCase {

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
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The audit events recorded.
	 *
	 * @var ObjectAuditEvent[]
	 */
	private array $events = [];

	/**
	 * Mock the mappers and session; the audit mapper records its events.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects     = $this->createMock(MagicMapperInterface::class);
		$this->audit       = $this->createMock(AuditTrailMapperInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->audit->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event): AuditTrail {
				$this->events[] = $event;
				return new AuditTrail();
			}
		);
	}

	/**
	 * The steps over this cascade restore service and request parameters.
	 *
	 * @param CascadeRestoreService|null $cascade The cascade restore service.
	 * @param array                      $params  The request parameters.
	 *
	 * @return DeletedRestoreSteps
	 */
	private function steps(?CascadeRestoreService $cascade=null, array $params=[]): DeletedRestoreSteps {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => array_key_exists($key, $params) ? $params[$key] : $default
		);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		return new DeletedRestoreSteps(
			services: new DeletedControllerServices(
				store: new DeletedStore(
					mappers: new DeletedStoreMappers(
						objects: new DeletedStoreObjects(
							objectEntityMapper: $this->objects,
							registerMapper: $this->createMock(RegisterMapperInterface::class)
						),
						trail: new DeletedStoreTrail(
							auditTrailMapper: $this->audit
						)
					),
					deletion: new DeletionServiceBundle(
						window: $blank(DeletionWindowService::class),
						destroyRight: $blank(DestroyRightService::class),
						clock: $blank(RetentionClockService::class),
						destruction: $blank(DestructionServices::class),
						cascadeRestore: $cascade
					)
				),
				access: new DeletedAccess(
					authorizer: $this->createMock(DeletedObjectAuthorizerInterface::class),
					renderObject: $this->createMock(RenderObjectInterface::class),
					userSession: $this->userSession
				)
			),
			request: $request
		);
	}

	/**
	 * An object with this uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		return $object;
	}

	/**
	 * Without a cascade service the object alone is restored by uuid.
	 *
	 * @return void
	 */
	public function testWithoutCascadeTheObjectAloneIsRestored(): void {
		$this->objects->expects($this->once())->method('restoreObject')->with('o-1')->willReturn(new ObjectEntity());
		$this->assertNull($this->steps()->runRestore($this->object('o-1')));
	}

	/**
	 * The cascade is on unless the request says false, 0, no or off.
	 *
	 * @return void
	 */
	public function testTheCascadeFlag(): void {
		$seen    = [];
		$cascade = $this->createMock(CascadeRestoreService::class);
		$cascade->method('restore')->willReturnCallback(
			static function (ObjectEntity $root, bool $flag) use (&$seen): CascadeRestoreResult {
				$seen[] = $flag;
				return new CascadeRestoreResult(dependants: [], relinked: 0);
			}
		);
		foreach ([[], ['cascade' => true], ['cascade' => 'yes'], ['cascade' => false], ['cascade' => ' OFF '], ['cascade' => '0'], ['cascade' => 'no'], ['cascade' => 'false']] as $params) {
			$this->steps($cascade, $params)->runRestore($this->object('o-1'));
		}
		$this->assertSame([true, true, true, false, false, false, false, false], $seen);
	}

	/**
	 * A refused cascade answers with the refusal's status, message and details.
	 *
	 * @return void
	 */
	public function testARefusedCascadeIsAnswered(): void {
		$cascade = $this->createMock(CascadeRestoreService::class);
		$cascade->method('restore')->willThrowException(new CascadeRestoreRefusedException('Parent is gone', 409, ['parent' => 'p-1']));
		$response = $this->steps($cascade)->runRestore($this->object('o-1'));
		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'Parent is gone', 'parent' => 'p-1'], $response->getData());
	}

	/**
	 * Counts are the root plus dependants, and the relinked count; none without a result.
	 *
	 * @return void
	 */
	public function testRestoreCounts(): void {
		$steps  = $this->steps();
		$result = new CascadeRestoreResult(dependants: [$this->object('d-1'), $this->object('d-2')], relinked: 3);
		$this->assertSame(['restored' => 3, 'relinked' => 3], $steps->restoreCounts($result));
		$this->assertSame([], $steps->restoreCounts(null));
	}

	/**
	 * A restore is audited with the restoring user and the restore window.
	 *
	 * @return void
	 */
	public function testARestoreIsAuditedWithTheUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice A');
		$this->userSession->method('getUser')->willReturn($user);
		$window = new class {
			/**
			 * @return array
			 */
			public function toArray(): array {
				return ['days' => 30];
			}
		};
		$this->steps()->recordRestore($this->object('o-1'), $window, ['note' => 'x']);
		$this->assertCount(1, $this->events);
		$event = $this->events[0];
		$this->assertSame('object.restored', $event->action);
		$this->assertSame(['alice', 'Alice A'], [$event->options->actor->id, $event->options->actor->name]);
		$this->assertSame('alice', $event->context['restoredBy']);
		$this->assertSame('o-1', $event->context['objectUuid']);
		$this->assertSame(['days' => 30], $event->context['restoredWithin']);
		$this->assertSame('x', $event->context['note']);
		$this->assertNotEmpty($event->context['restoredAt']);
	}

	/**
	 * Without a user the system restores; without a window none is recorded; audit failures are swallowed.
	 *
	 * @return void
	 */
	public function testSystemRestoresAndAuditFailures(): void {
		$this->steps()->recordRestore($this->object('o-1'), null);
		$this->assertSame(['system', 'System'], [$this->events[0]->options->actor->id, $this->events[0]->options->actor->name]);
		$this->assertArrayNotHasKey('restoredWithin', $this->events[0]->context);
		$failing = $this->createMock(AuditTrailMapperInterface::class);
		$failing->method('recordObjectEvent')->willThrowException(new RuntimeException('db'));
		$this->audit = $failing;
		$this->steps()->recordRestore($this->object('o-2'), null);
		$this->assertCount(1, $this->events);
	}

	/**
	 * Every dependant restored with a root is audited as restored with it.
	 *
	 * @return void
	 */
	public function testDependantRestoresAreAudited(): void {
		$steps = $this->steps();
		$steps->recordDependantRestores($this->object('root'), null);
		$this->assertSame([], $this->events);
		$steps->recordDependantRestores(
			$this->object('root'),
			new CascadeRestoreResult(dependants: [$this->object('d-1'), $this->object('d-2')], relinked: 0)
		);
		$this->assertSame(['d-1', 'd-2'], array_map(static fn (ObjectAuditEvent $e): ?string => $e->object->getUuid(), $this->events));
		$this->assertSame(['root', 'root'], array_map(static fn (ObjectAuditEvent $e): string => $e->context['restoredWith'], $this->events));
	}
}
