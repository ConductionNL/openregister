<?php

/**
 * TaskFormObjectSave: the subject is saved with the accepted values merged in, and a refusal says why.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Task\TaskFormObjectSave;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-completion-payload-is-validated-by-the-lifecycle-input-allowlist-and-by-nothing-else
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskFormObjectSave::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class TaskFormObjectSaveTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private IUserSession&MockObject $userSession;

	protected function setUp(): void {
		$this->objects     = $this->createMock(ObjectOperationsInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
	}

	private function subject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('uuid-1');
		$object->setRegister('5');
		$object->setSchema('6');
		$object->setObject(['title' => 'Old', 'keep' => 1]);
		return $object;
	}

	private function save(): TaskFormObjectSave {
		return new TaskFormObjectSave($this->objects, $this->userSession);
	}

	public function testAcceptedValuesAreMergedOverTheSubjectAndSavedAsTheCaller(): void {
		$user = $this->createMock(IUser::class);
		$this->userSession->method('getUser')->willReturn($user);
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $merged): bool => $merged === ['id' => 'uuid-1', 'title' => 'New', 'keep' => 1, 'extra' => true]),
			$this->callback(
				function (ObjectSaveOptions $options) use ($user): bool {
					return $options->uuid === 'uuid-1' && $options->actor->currentUser === $user;
				}
			)
		);

		$this->save()->writeMerged($this->subject(), ['title' => 'New', 'extra' => true]);
	}

	public function testAnAuthorizationRefusalBecomesAnAccessDenial(): void {
		$this->objects->method('saveObject')->willThrowException(new NotAuthorizedException('no write'));

		$this->expectException(TaskAccessDeniedException::class);
		$this->expectExceptionMessage('no write');

		$this->save()->writeMerged($this->subject(), []);
	}

	public static function refusals(): array {
		return [
			'hook stopped'      => [new HookStoppedException('stopped')],
			'schema validation' => [new ValidationException('title too long')],
			'custom validation' => [new CustomValidationException('rule broken', [])],
		];
	}

	#[DataProvider('refusals')]
	public function testASchemaOrHookRefusalKeepsItsReasonAndItsCause(\Throwable $cause): void {
		$this->objects->method('saveObject')->willThrowException($cause);

		try {
			$this->save()->writeMerged($this->subject(), []);
			$this->fail('The refusal should be translated.');
		} catch (TaskSubjectWriteRefusedException $refused) {
			$this->assertSame($cause->getMessage(), $refused->getMessage());
			$this->assertSame($cause, $refused->getPrevious());
		}
	}
}
