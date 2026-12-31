<?php

/**
 * Unit test for LifecycleActionContext.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
class LifecycleActionContextTest extends TestCase {

	/**
	 * The context under test.
	 *
	 * @var LifecycleActionContext
	 */
	private LifecycleActionContext $context;

	protected function setUp(): void {
		$this->context = new LifecycleActionContext();
	}

	public function testNothingIsDeclaredForAnUnknownObject(): void {
		$this->assertNull(actual: $this->context->declaredFor(uuid: 'a'));
		$this->assertNull(actual: $this->context->systemAppFor(uuid: 'a'));
		$this->assertFalse(condition: $this->context->writesDeclaredState(uuid: 'a'));
	}

	public function testTheInnermostDeclaredActionWinsAndReleaseRestoresTheOuterOne(): void {
		$this->context->declare(uuid: 'a', action: 'close');
		$this->context->declare(uuid: 'a', action: 'reopen');
		$this->context->declare(uuid: 'b', action: 'archive');

		$this->assertSame(expected: 'reopen', actual: $this->context->declaredFor(uuid: 'a'));
		$this->assertSame(expected: 'archive', actual: $this->context->declaredFor(uuid: 'b'));

		$this->context->release(uuid: 'a');
		$this->assertSame(expected: 'close', actual: $this->context->declaredFor(uuid: 'a'));

		$this->context->release(uuid: 'a');
		$this->assertNull(actual: $this->context->declaredFor(uuid: 'a'));
		$this->assertSame(expected: 'archive', actual: $this->context->declaredFor(uuid: 'b'));
	}

	public function testReleasingAnUndeclaredObjectChangesNothing(): void {
		$this->context->declare(uuid: 'b', action: 'archive');

		$this->context->release(uuid: 'a');

		$this->assertNull(actual: $this->context->declaredFor(uuid: 'a'));
		$this->assertSame(expected: 'archive', actual: $this->context->declaredFor(uuid: 'b'));
	}

	public function testTheInnermostSystemAppWinsAndLeavingRestoresTheOuterOne(): void {
		$this->context->enterSystem(uuid: 'a', app: 'procest');
		$this->context->enterSystem(uuid: 'a', app: 'pipelinq');

		$this->assertSame(expected: 'pipelinq', actual: $this->context->systemAppFor(uuid: 'a'));

		$this->context->leaveSystem(uuid: 'a');
		$this->assertSame(expected: 'procest', actual: $this->context->systemAppFor(uuid: 'a'));

		$this->context->leaveSystem(uuid: 'a');
		$this->context->leaveSystem(uuid: 'a');
		$this->assertNull(actual: $this->context->systemAppFor(uuid: 'a'));
	}

	public function testDeclaredStateWritesNestAndEndWithTheOutermostLeave(): void {
		$this->context->enterDeclaredState(uuid: 'a');
		$this->context->enterDeclaredState(uuid: 'a');

		$this->context->leaveDeclaredState(uuid: 'a');
		$this->assertTrue(condition: $this->context->writesDeclaredState(uuid: 'a'));

		$this->context->leaveDeclaredState(uuid: 'a');
		$this->assertFalse(condition: $this->context->writesDeclaredState(uuid: 'a'));

		$this->context->leaveDeclaredState(uuid: 'a');
		$this->assertFalse(condition: $this->context->writesDeclaredState(uuid: 'a'));

		$this->context->enterDeclaredState(uuid: 'a');
		$this->assertTrue(condition: $this->context->writesDeclaredState(uuid: 'a'));
	}

	public function testTheThreeStacksAreIndependent(): void {
		$this->context->declare(uuid: 'a', action: 'close');
		$this->context->enterSystem(uuid: 'a', app: 'procest');

		$this->context->release(uuid: 'a');

		$this->assertSame(expected: 'procest', actual: $this->context->systemAppFor(uuid: 'a'));
		$this->assertFalse(condition: $this->context->writesDeclaredState(uuid: 'a'));
	}
}//end class
