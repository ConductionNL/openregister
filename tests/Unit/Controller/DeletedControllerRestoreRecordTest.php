<?php

/**
 * DeletedController's restore record: the actor it is written under and the context it carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\DeletedController;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Service\Deletion\DeletedObjectAuthorizer;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindowInterface;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Tests\Unit\Controller\Support\DeletedControllerFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\DeletedController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DeletedStore::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEventOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class DeletedControllerRestoreRecordTest extends TestCase {

	/**
	 * Every audit event the controller recorded.
	 *
	 * @var list<ObjectAuditEvent>
	 */
	private array $recorded = [];

	private function controller(?IUser $user): DeletedController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event): AuditTrail {
				$this->recorded[] = $event;

				return new AuditTrail();
			}
		);

		return DeletedControllerFactory::create(
			$this->createMock(IRequest::class),
			$this->createMock(MagicMapper::class),
			$this->createMock(RegisterMapper::class),
			$session,
			$audit,
			$this->createMock(DeletionServiceBundle::class),
			$this->createMock(DeletedObjectAuthorizer::class),
			$this->createMock(RenderObject::class),
		);
	}//end controller()

	private function recordRestore(DeletedController $controller, mixed $window, array $extra=[]): ObjectAuditEvent {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$steps = (new \ReflectionMethod(DeletedController::class, 'restoreSteps'))->invoke($controller);
		$steps->recordRestore(object: $object, window: $window, extra: $extra);
		$this->assertCount(1, $this->recorded);

		return $this->recorded[0];
	}//end recordRestore()

	public function testWithoutAUserTheRestoreIsRecordedUnderTheSystem(): void {
		$event = $this->recordRestore($this->controller(null), null, ['cascade' => ['restored' => 2]]);

		$this->assertSame('object.restored', $event->action);
		$this->assertSame('system', $event->options->actor->id);
		$this->assertSame('System', $event->options->actor->name);
		$this->assertSame('system', $event->context['restoredBy']);
		$this->assertSame('obj-1', $event->context['objectUuid']);
		$this->assertArrayHasKey('restoredAt', $event->context);
		$this->assertArrayNotHasKey('restoredWithin', $event->context);
		$this->assertSame(['restored' => 2], $event->context['cascade']);
	}//end testWithoutAUserTheRestoreIsRecordedUnderTheSystem()

	public function testASignedInUserAndTheWindowAreRecorded(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('getDisplayName')->willReturn('Alice A');
		$window = $this->createMock(DeletionWindowInterface::class);
		$window->method('toArray')->willReturn(['days' => 30]);

		$event = $this->recordRestore($this->controller($user), $window, ['restoredBy' => 'ignored']);

		$this->assertSame('alice', $event->options->actor->id);
		$this->assertSame('Alice A', $event->options->actor->name);
		$this->assertSame('alice', $event->context['restoredBy']);
		$this->assertSame(['days' => 30], $event->context['restoredWithin']);
		$this->assertSame(['restoredBy', 'restoredAt', 'objectUuid', 'restoredWithin'], array_keys($event->context));
	}//end testASignedInUserAndTheWindowAreRecorded()
}//end class
