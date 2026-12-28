<?php

/**
 * Unit tests for LifecycleOffEdgeSave.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeSave;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeSave
 */
final class LifecycleOffEdgeSaveTest extends TestCase {

	/**
	 * The data is saved to the object's own register, schema and uuid, as the signed-in user,
	 * with RBAC and multitenancy off.
	 *
	 * @return void
	 */
	public function testSavesToTheObjectsOwnTargetAsTheSystem(): void {
		$object = new ObjectEntity();
		$object->setRegister('7');
		$object->setSchema('12');
		$object->setUuid('a1b2c3');

		$user    = $this->createMock(originalClassName: IUser::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$saved   = new ObjectEntity();
		$seen    = [];
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$seen, $saved): ObjectEntity {
				$seen = ['data' => $object, 'options' => $options, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];

				return $saved;
			}
		);

		$result = (new LifecycleOffEdgeSave(objectService: $objects, userSession: $session))->save(object: $object, data: ['status' => 'closed']);

		$this->assertSame(expected: $saved, actual: $result);
		$this->assertSame(expected: ['status' => 'closed'], actual: $seen['data']);
		$this->assertSame(expected: '7', actual: (string)$seen['options']->target->register);
		$this->assertSame(expected: '12', actual: (string)$seen['options']->target->schema);
		$this->assertSame(expected: 'a1b2c3', actual: $seen['options']->uuid);
		$this->assertSame(expected: $user, actual: $seen['options']->actor->currentUser);
		$this->assertFalse(condition: $seen['rbac']);
		$this->assertFalse(condition: $seen['multitenancy']);
	}
}
