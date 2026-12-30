<?php

/**
 * Unit tests for TaskSubjectTransitionRun.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface;
use OCA\OpenRegister\Service\Task\TaskSubjectTransition;
use OCA\OpenRegister\Service\Task\TaskSubjectTransitionRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * A task's subject transition: run with the task's data, and every engine refusal told apart as denied or refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\Task\TaskSubjectTransitionRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskSubjectTransition::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\CustomValidationException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\HookStoppedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
class TaskSubjectTransitionRunTest extends TestCase {

	private static function target(): TaskSubjectTransition {
		return new TaskSubjectTransition(objectUuid: 'obj-1', action: 'approve');
	}

	/**
	 * Run against an engine that throws, and return what reached the caller.
	 *
	 * @param Throwable $thrown What the engine throws.
	 *
	 * @return Throwable
	 */
	private function caught(Throwable $thrown): Throwable {
		$engine = $this->createMock(TransitionEngineInterface::class);
		$engine->method('transition')->willThrowException($thrown);

		try {
			TaskSubjectTransitionRun::run($engine, self::target(), []);
		} catch (Throwable $caught) {
			return $caught;
		}

		$this->fail('Nothing reached the caller.');
	}

	public function testTheTransitionRunsOnTheSubjectWithTheTasksData(): void {
		$engine = $this->createMock(TransitionEngineInterface::class);
		$engine->expects($this->once())->method('transition')->with('obj-1', 'approve', ['note' => 'ok'])->willReturn(new ObjectEntity());

		TaskSubjectTransitionRun::run($engine, self::target(), ['note' => 'ok']);
	}

	public function testANotAuthorizedTransitionIsAccessDenied(): void {
		$caught = $this->caught(new NotAuthorizedException('not yours'));

		$this->assertInstanceOf(TaskAccessDeniedException::class, $caught);
		$this->assertSame('not yours', $caught->getMessage());
	}

	public function testASubjectHiddenByAuthorizationIsAccessDenied(): void {
		$caught = $this->caught(new LifecycleSubjectNotFoundException('not found', 0, new NotAuthorizedException('hidden')));

		$this->assertInstanceOf(TaskAccessDeniedException::class, $caught);
		$this->assertSame('hidden', $caught->getMessage());
	}

	public function testASubjectThatIsGoneIsARefusedWrite(): void {
		$missing = new LifecycleSubjectNotFoundException('not found');
		$caught  = $this->caught($missing);

		$this->assertInstanceOf(TaskSubjectWriteRefusedException::class, $caught);
		$this->assertSame('not found', $caught->getMessage());
		$this->assertSame($missing, $caught->getPrevious());
	}

	/**
	 * @return array<string, array{Throwable}>
	 */
	public static function refusals(): array {
		return [
			'a hook stopped it'   => [new HookStoppedException('hook said no')],
			'validation failed'   => [new ValidationException('hook said no')],
			'a custom validation' => [new CustomValidationException('hook said no', ['field' => 'required'])],
			'the engine refused'  => [new RuntimeException('hook said no')],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
	public function testAnEngineRefusalIsARefusedWriteKeepingItsCause(Throwable $refusal): void {
		$caught = $this->caught($refusal);

		$this->assertInstanceOf(TaskSubjectWriteRefusedException::class, $caught);
		$this->assertSame('hook said no', $caught->getMessage());
		$this->assertSame($refusal, $caught->getPrevious());
	}

	public function testAnythingElseReachesTheCallerUnchanged(): void {
		$other = new Exception('database down');

		$this->assertSame($other, $this->caught($other));
	}
}//end class
