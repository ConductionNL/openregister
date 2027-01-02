<?php

/**
 * Unit test for TaskFormTransitions: how the engine's refusals become the
 * task exceptions, and which kind an allowlist refusal carries.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers take positional args by convention.

use OCA\OpenRegister\Exception\InvalidTransitionInputException;
use OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\TaskAccessDeniedException;
use OCA\OpenRegister\Exception\TaskFormRefusedException;
use OCA\OpenRegister\Exception\TaskSubjectWriteRefusedException;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface;
use OCA\OpenRegister\Service\Task\TaskFormTransitions;
use OCA\OpenRegister\Service\Task\TaskSubjectTransition;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * Pins the refusal mapping of TaskFormTransitions.
 */
class TaskFormTransitionsTest extends TestCase {

	/**
	 * Transitions over an engine whose transition() throws, or does not.
	 *
	 * @param Throwable|null $throws What transition() throws.
	 *
	 * @return TaskFormTransitions
	 */
	private function transitionsThrowing(?Throwable $throws): TaskFormTransitions {
		$engine = $this->createMock(TransitionEngineInterface::class);
		if ($throws !== null) {
			$engine->method('transition')->willThrowException($throws);
		}

		return new TaskFormTransitions($engine);
	}

	/**
	 * Run transition() and return what it threw.
	 *
	 * @param Throwable|null $throws What the engine throws.
	 *
	 * @return Throwable|null
	 */
	private function caught(?Throwable $throws): ?Throwable {
		try {
			$this->transitionsThrowing($throws)->transition(new TaskSubjectTransition('uuid', 'approve'), ['a' => 1]);
		} catch (Throwable $e) {
			return $e;
		}

		return null;
	}

	public function testAllowlistReturnsTheAcceptedValues(): void {
		$engine = $this->createMock(TransitionEngineInterface::class);
		$engine->method('resolveTransitionInputs')->willReturn(['reason' => 'ok']);

		$accepted = (new TaskFormTransitions($engine))->allowlist([['field' => 'reason', 'required' => true]], ['reason' => 'ok', 'x' => 1]);

		$this->assertSame(['reason' => 'ok'], $accepted);
	}

	public function testAllowlistRefusalOnDeclaredFieldsIsMissing(): void {
		$engine = $this->createMock(TransitionEngineInterface::class);
		$engine->method('resolveTransitionInputs')->willThrowException(new InvalidTransitionInputException('nope', ['reason']));

		try {
			(new TaskFormTransitions($engine))->allowlist([['field' => 'reason', 'required' => true]], []);
			$this->fail('expected a refusal');
		} catch (TaskFormRefusedException $e) {
			$this->assertSame(TaskFormRefusedException::KIND_MISSING, $e->getKind());
			$this->assertSame(['reason'], $e->getFields());
			$this->assertSame('nope', $e->getMessage());
		}
	}

	public function testAllowlistRefusalOnAnUndeclaredFieldIsUndeclared(): void {
		$engine = $this->createMock(TransitionEngineInterface::class);
		$engine->method('resolveTransitionInputs')->willThrowException(new InvalidTransitionInputException('nope', ['reason', 'extra']));

		try {
			(new TaskFormTransitions($engine))->allowlist([['field' => 'reason', 'required' => true]], ['extra' => 1]);
			$this->fail('expected a refusal');
		} catch (TaskFormRefusedException $e) {
			$this->assertSame(TaskFormRefusedException::KIND_UNDECLARED, $e->getKind());
			$this->assertSame(['reason', 'extra'], $e->getFields());
		}
	}

	public function testAllowlistRefusalWithNoFieldsIsUndeclared(): void {
		$engine = $this->createMock(TransitionEngineInterface::class);
		$engine->method('resolveTransitionInputs')->willThrowException(new InvalidTransitionInputException('nope', []));

		try {
			(new TaskFormTransitions($engine))->allowlist([['field' => 'reason', 'required' => true]], []);
			$this->fail('expected a refusal');
		} catch (TaskFormRefusedException $e) {
			$this->assertSame(TaskFormRefusedException::KIND_UNDECLARED, $e->getKind());
		}
	}

	public function testATransitionThatSucceedsThrowsNothing(): void {
		$this->assertNull($this->caught(null));
	}

	public function testNotAuthorizedBecomesAccessDenied(): void {
		$e = $this->caught(new NotAuthorizedException('not yours'));

		$this->assertInstanceOf(TaskAccessDeniedException::class, $e);
		$this->assertSame('not yours', $e->getMessage());
	}

	public function testASubjectNotFoundCausedByADenialBecomesAccessDenied(): void {
		$e = $this->caught(new LifecycleSubjectNotFoundException('not found', 0, new NotAuthorizedException('read denied')));

		$this->assertInstanceOf(TaskAccessDeniedException::class, $e);
		$this->assertSame('read denied', $e->getMessage());
	}

	public function testASubjectNotFoundWithoutADenialIsAWriteRefusal(): void {
		$missing = new LifecycleSubjectNotFoundException('not found');
		$e = $this->caught($missing);

		$this->assertInstanceOf(TaskSubjectWriteRefusedException::class, $e);
		$this->assertSame('not found', $e->getMessage());
		$this->assertSame($missing, $e->getPrevious());
	}

	public function testARuntimeExceptionBecomesAWriteRefusalWithTheOriginalAsPrevious(): void {
		$original = new RuntimeException('hook said no');
		$e = $this->caught($original);

		$this->assertInstanceOf(TaskSubjectWriteRefusedException::class, $e);
		$this->assertSame('hook said no', $e->getMessage());
		$this->assertSame($original, $e->getPrevious());
	}

	public function testAMissingRequiredMessageWithoutADeclarationIsKindMissing(): void {
		$e = $this->caught(new InvalidTransitionInputException('missing required inputs: reason', ['reason']));

		$this->assertInstanceOf(TaskFormRefusedException::class, $e);
		$this->assertSame(TaskFormRefusedException::KIND_MISSING, $e->getKind());
		$this->assertSame(['reason'], $e->getFields());
	}

	public function testAnotherMessageWithoutADeclarationIsKindUndeclared(): void {
		$e = $this->caught(new InvalidTransitionInputException('unknown inputs: extra', ['extra']));

		$this->assertInstanceOf(TaskFormRefusedException::class, $e);
		$this->assertSame(TaskFormRefusedException::KIND_UNDECLARED, $e->getKind());
	}
}//end class
