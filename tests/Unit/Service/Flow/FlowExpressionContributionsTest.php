<?php

/**
 * Contributed JSONLogic operators: registered by event, refused when they would shadow one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowExpression;
use OCA\OpenRegister\Service\Flow\FlowExpressionContributions;
use OCA\OpenRegister\Service\Flow\FlowExpressionDataOptions;
use OCA\OpenRegister\Service\Flow\FlowExpressionOperators;
use OCA\OpenRegister\Service\Flow\RegisterFlowExpressionOperatorsEvent;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */
final class FlowExpressionContributionsTest extends TestCase {

	/**
	 * A dispatcher whose one listener contributes the given operators.
	 *
	 * @param array<string, callable> $operators
	 */
	private function dispatcher(array $operators): IEventDispatcher {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(static function (object $event) use ($operators): void {
			if ($event instanceof RegisterFlowExpressionOperatorsEvent) {
				foreach ($operators as $name => $operation) {
					$event->registerOperator($name, $operation);
				}
			}
		});

		return $events;
	}

	public function testAContributedOperatorWorksInAnExpression(): void {
		$contributions = new FlowExpressionContributions(
			$this->dispatcher(['wp1bTwice' => static fn ($a) => ((int)$a * 2)]),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(['wp1bTwice'], $contributions->register(builtIn: array_keys(FlowExpressionOperators::all())));

		$expression = new FlowExpression();
		$document   = $expression->documentFor(item: ['json' => ['n' => 21]], options: new FlowExpressionDataOptions());
		$this->assertSame(42, $expression->evaluate(['wp1bTwice' => [['var' => 'json.n']]], $document));
	}

	public function testANameThatWouldShadowAnOperatorIsRefusedAndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(3))->method('warning');
		$contributions = new FlowExpressionContributions(
			$this->dispatcher([
				'==' => static fn () => true,
				'upper' => static fn () => 'shadowed',
				'1bad' => static fn () => null,
				'inList' => static fn ($a, $b) => in_array($a, (array)$b, true),
			]),
			$logger
		);

		$this->assertSame(['inList'], array_keys($contributions->accepted(builtIn: array_keys(FlowExpressionOperators::all()))));
	}

	public function testTheFirstRegistrationOfANameWins(): void {
		$event = new RegisterFlowExpressionOperatorsEvent();
		$event->registerOperator('dup', static fn () => 'first');
		$event->registerOperator('dup', static fn () => 'second');

		$this->assertSame('first', ($event->getOperators()['dup'])());
	}

	public function testAFailingListenerLeavesTheBuiltInsAlone(): void {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willThrowException(new RuntimeException('listener broke'));

		$this->assertSame([], (new FlowExpressionContributions($events, $this->createMock(LoggerInterface::class)))->register(builtIn: []));
	}
}
