<?php

/**
 * Unit tests for LifecycleTimerOutcome.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Timer;

use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Flow\Timer\LifecycleTimerOutcome;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An expired lifecycle timer moves its object through the system path.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/flow-business-timers/spec.md#requirement-a-deadline-declares-its-legal-effect-and-only-a-legal-one-enforces
 */
class LifecycleTimerOutcomeTest extends TestCase {

	/** @var TransitionEngine&MockObject */
	private TransitionEngine $engine;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private LifecycleTimerOutcome $outcome;

	protected function setUp(): void {
		parent::setUp();
		$this->engine = $this->createMock(originalClassName: TransitionEngine::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(TransitionEngine::class)->willReturn($this->engine);
		$this->outcome = new LifecycleTimerOutcome(container: $container, logger: $this->logger);
	}//end setUp()

	private function timer(string $subjectType, ?string $onExpiry): FlowTimer {
		$timer = new FlowTimer();
		$timer->setUuid('timer-1');
		$timer->setSubjectType($subjectType);
		$timer->setSubjectUuid('round-1');
		$timer->setPurpose(FlowTimer::PURPOSE_EXPIRY);
		$timer->setOnExpiry($onExpiry);
		$timer->setMetadata(['lifecycleTransition' => 'close-booking']);

		return $timer;
	}//end timer()

	public function testAnExpiredTimerRunsItsTransitionOnTheSystemPath(): void {
		$this->engine->expects(self::once())
			->method('transitionAsSystem')
			->with('round-1', 'close-booking', LifecycleTimerOutcome::APP)
			->willReturn(new ObjectEntity());

		$timer = $this->timer(subjectType: 'object', onExpiry: 'transition:close-booking');

		self::assertTrue(condition: $this->outcome->appliesTo($timer));
		self::assertTrue(condition: $this->outcome->apply($timer));
	}//end testAnExpiredTimerRunsItsTransitionOnTheSystemPath()

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function notApplicable(): array {
		return [
			'task subject' => ['task', 'transition:close-booking'],
			'skip outcome' => ['object', 'skip'],
			'no outcome' => ['object', null],
			'empty transition name' => ['object', 'transition:  '],
		];
	}//end notApplicable()

	#[DataProvider('notApplicable')]
	public function testOtherTimersAreLeftToTheTaskOutcomes(string $subjectType, ?string $onExpiry): void {
		$this->engine->expects(self::never())->method('transitionAsSystem');

		$timer = $this->timer(subjectType: $subjectType, onExpiry: $onExpiry);

		self::assertFalse(condition: $this->outcome->appliesTo($timer));
		self::assertFalse(condition: $this->outcome->apply($timer));
	}//end testOtherTimersAreLeftToTheTaskOutcomes()

	/**
	 * A transition outcome on a timer the reconciler did not arm never runs on the system path.
	 */
	public function testATimerNotArmedForThatTransitionIsLeftAlone(): void {
		$this->engine->expects(self::never())->method('transitionAsSystem');

		$foreign = $this->timer(subjectType: 'object', onExpiry: 'transition:close-booking');
		$foreign->setMetadata(null);
		$other = $this->timer(subjectType: 'object', onExpiry: 'transition:approve');

		foreach ([$foreign, $other] as $timer) {
			self::assertFalse(condition: $this->outcome->appliesTo($timer));
			self::assertFalse(condition: $this->outcome->apply($timer));
		}
	}//end testATimerNotArmedForThatTransitionIsLeftAlone()

	/**
	 * An object that left the source state (or a guard that refuses) stays where it is.
	 */
	public function testARefusedTransitionLeavesTheObjectAndIsLogged(): void {
		$this->engine->method('transitionAsSystem')
			->willThrowException(new RuntimeException("Transition 'close-booking' is not available from 'booking-closed'."));
		$this->logger->expects(self::once())
			->method('warning')
			->with(
				self::stringContains(string: 'did not move object'),
				self::callback(callback: static fn (array $context): bool => $context['action'] === 'close-booking'
					&& str_contains($context['reason'], 'not available'))
			);

		self::assertFalse(condition: $this->outcome->apply($this->timer(subjectType: 'object', onExpiry: 'transition:close-booking')));
	}//end testARefusedTransitionLeavesTheObjectAndIsLogged()
}//end class
