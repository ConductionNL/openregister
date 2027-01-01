<?php

/**
 * Tests for LifecycleEdgeVerdicts: inputs and options a guard answers in a shape the list cannot publish.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardInterface;
use OCA\OpenRegister\Lifecycle\LifecycleInputsInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeQuestion;
use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeVerdicts;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Malformed answered inputs are dropped, malformed options skipped.
 */
#[CoversClass(LifecycleEdgeVerdicts::class)]
#[UsesClass(GuardResult::class)]
#[UsesClass(LifecycleEdgeQuestion::class)]
class LifecycleEdgeVerdictsTailTest extends TestCase {

	/**
	 * An answered input that is not an object is not offered; an option that is not an object is skipped.
	 *
	 * @return void
	 */
	public function testMalformedInputsAndOptionsAreLeftOut(): void {
		$guard = $this->createMockForIntersectionOfInterfaces([LifecycleGuardInterface::class, LifecycleInputsInterface::class]);
		$guard->method('check')->willReturn(GuardResult::allow());
		$guard->method('inputsFor')->willReturn(
			[
				'not an input',
				['field' => 'resultType', 'options' => ['loose', ['value' => 'r1', 'label' => 'Granted']]],
			]
		);
		$registry = $this->createMock(LifecycleGuardRegistryInterface::class);
		$registry->method('resolve')->willReturn($guard);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$marked = (new LifecycleEdgeVerdicts(guards: $registry, logger: $logger))->mark(
			available: [['action' => 'close', 'to' => 'b', 'requires' => 'App\\Guard']],
			question: (new LifecycleEdgeQuestion(object: [], userId: 'jan'))->withDeclared(declared: ['close' => ['resultType']])
		);

		self::assertSame(
			[['field' => 'resultType', 'required' => false, 'options' => [['value' => 'r1', 'label' => 'Granted']]]],
			$marked[0]['inputs']
		);
	}//end testMalformedInputsAndOptionsAreLeftOut()
}//end class
