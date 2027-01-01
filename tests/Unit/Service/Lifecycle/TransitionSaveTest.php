<?php

/**
 * Tests for TransitionSave: the transitioned data is saved as the acting user, under the
 * caller's filters or without them as system, inside the write boundary.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use OCA\OpenRegister\Service\Lifecycle\TransitionSave;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSave::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWriteBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionRequest::class)]
final class TransitionSaveTest extends TestCase {
	private function request(bool $asSystem): TransitionRequest {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setRegister('7');
		$object->setSchema('9');

		return new TransitionRequest(object: $object, action: 'close', data: [], asSystem: $asSystem);
	}

	/**
	 * @return array<string, array{bool, bool}>
	 */
	public static function callers(): array {
		return [
			'a user, under the filters' => [false, true],
			'the system, without them'  => [true, false],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('callers')]
	public function testTheDataIsSavedAsTheActingUserForTheObjectsOwnTable(bool $asSystem, bool $filtered): void {
		$user = $this->createMock(type: IUser::class);
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$saved = new ObjectEntity();

		$objects = $this->createMock(type: ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('saveObject')
			->with(
				['status' => 'closed'],
				self::callback(callback: static fn (ObjectSaveOptions $options): bool => $options->uuid === 'u-1'
					&& (string)$options->target->register === '7'
					&& (string)$options->target->schema === '9'
					&& $options->actor->currentUser === $user),
				$filtered,
				$filtered
			)
			->willReturn($saved);

		$save = new TransitionSave(
			writeBoundary: new LifecycleWriteBoundary(actions: new LifecycleActionContext()),
			objectService: $objects,
			userSession: $session
		);

		self::assertSame(expected: $saved, actual: $save->save(request: $this->request(asSystem: $asSystem), objectData: ['status' => 'closed']));
	}
}
