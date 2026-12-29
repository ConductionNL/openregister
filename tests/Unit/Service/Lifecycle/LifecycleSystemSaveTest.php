<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\LifecycleSystemSave;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * A lifecycle move saves the object in its own register and schema as the system, with the signed-in user as actor.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleSystemSaveTest extends TestCase {
	public function testTheObjectIsSavedInPlaceAsTheSystemWithTheSignedInUser(): void {
		$object = new ObjectEntity();
		$object->setUuid('obj-1');
		$object->setRegister('7');
		$object->setSchema('9');
		$saved = new ObjectEntity();
		$alice = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($alice);

		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			['status' => 'closed'],
			$this->callback(static fn (ObjectSaveOptions $options): bool => $options->uuid === 'obj-1'
				&& $options->target->register === '7'
				&& $options->target->schema === '9'
				&& $options->actor->currentUser === $alice),
			false,
			false
		)->willReturn($saved);

		$result = (new LifecycleSystemSave(objects: $objects, userSession: $session))->save(object: $object, data: ['status' => 'closed']);

		$this->assertSame($saved, $result);
	}
}
