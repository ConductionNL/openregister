<?php

/**
 * Direct tests for CalculationRecomputer::changes, which no unit test called by name: whether a temporal sweep
 * would change a stored object's calculated values.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\CalculationPayloadBuilder;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\CalculationRecomputer;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepTarget;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class CalculationRecomputerChangesTest extends TestCase {

	/**
	 * A recomputer whose evaluator answers per expression from $answers (a callable gets the payload).
	 *
	 * @param array<string, mixed>   $stored  The stored object body.
	 * @param array<string, mixed>   $answers Expression => value, callable or Throwable.
	 * @param LoggerInterface|null   $logger  The logger.
	 * @param array<int, string>     $skipped Expressions that use a sequence.
	 *
	 * @return array{0: CalculationRecomputer, 1: ObjectEntity}
	 */
	private function recomputer(array $stored, array $answers, ?LoggerInterface $logger=null, array $skipped=[]): array {
		$object = new ObjectEntity();
		$object->setUuid('u-1');
		$object->setObject($stored);

		$payloads = $this->createMock(CalculationPayloadBuilder::class);
		$payloads->method('build')->willReturn($stored);
		$payloads->method('unresolvedReferencesUsedBy')->willReturnCallback(
			static function (array $payload, mixed $expression): array {
				if ($expression === 'uses-missing-ref') {
					return ['owner'];
				}

				return [];
			}
		);

		$evaluator = $this->createMock(CalculationEvaluatorInterface::class);
		$evaluator->method('expressionUsesSequence')->willReturnCallback(
			static fn (mixed $expression): bool => in_array($expression, $skipped, true)
		);
		$evaluator->method('evaluate')->willReturnCallback(
			static function (array $payload, mixed $expression) use ($answers): mixed {
				$answer = $answers[$expression];
				if ($answer instanceof \Throwable) {
					throw $answer;
				}

				if (is_callable($answer) === true) {
					return $answer($payload);
				}

				return $answer;
			}
		);

		return [new CalculationRecomputer($evaluator, $payloads, ($logger ?? $this->createMock(LoggerInterface::class))), $object];
	}

	/**
	 * @param array<string, array<string, mixed>> $calcs The calculations.
	 *
	 * @return SweepTarget
	 */
	private function target(array $calcs): SweepTarget {
		return new SweepTarget(new Register(), new Schema(), $calcs);
	}

	public function testAnEqualNumberOrDateIsNoChange(): void {
		[$recomputer, $object] = $this->recomputer(
			['total' => 5, 'due' => '2026-12-06T00:00:00+00:00'],
			['sum' => 5.0, 'when' => new DateTimeImmutable('2026-12-06T00:00:00+00:00')]
		);

		$this->assertFalse($recomputer->changes($object, $this->target(['total' => ['expression' => 'sum'], 'due' => ['expression' => 'when']])));
	}

	public function testADifferentValueIsAChange(): void {
		[$recomputer, $object] = $this->recomputer(['total' => 5], ['sum' => 6]);

		$this->assertTrue($recomputer->changes($object, $this->target(['total' => ['expression' => 'sum']])));
	}

	public function testALaterCalculationSeesTheFreshValueOfAnEarlierOne(): void {
		$seen = null;
		[$recomputer, $object] = $this->recomputer(
			['a' => 1, 'b' => 2],
			[
				'a-expr' => 3,
				'b-expr' => static function (array $payload) use (&$seen): mixed {
					$seen = $payload['a'];
					return 2;
				},
			]
		);

		$this->assertTrue($recomputer->changes($object, $this->target(['a' => ['expression' => 'a-expr'], 'b' => ['expression' => 'b-expr']])));
		$this->assertSame(3, $seen);
	}

	public function testAChangeEarlierInTheRunIsNotUndoneByALaterUnchangedOne(): void {
		[$recomputer, $object] = $this->recomputer(['a' => 1, 'b' => 2], ['a-expr' => 9, 'b-expr' => 2]);

		$this->assertTrue($recomputer->changes($object, $this->target(['a' => ['expression' => 'a-expr'], 'b' => ['expression' => 'b-expr']])));
	}

	public function testSequenceAndUnresolvedCalculationsAreSkipped(): void {
		[$recomputer, $object] = $this->recomputer(['n' => 1, 'o' => 'x'], ['next-seq' => 99, 'uses-missing-ref' => 'y'], null, ['next-seq']);

		$this->assertFalse(
			$recomputer->changes($object, $this->target(['n' => ['expression' => 'next-seq'], 'o' => ['expression' => 'uses-missing-ref']]))
		);
	}

	public function testAFailingCalculationIsWarnedAboutAndTheRestStillRuns(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[TemporalCalculationSweep] calculation "broken" failed on u-1: division by zero',
			$this->anything()
		);
		[$recomputer, $object] = $this->recomputer(
			['broken' => 1, 'ok' => 1],
			['bad' => new EvaluationException('division by zero'), 'good' => 2],
			$logger
		);

		$this->assertTrue($recomputer->changes($object, $this->target(['broken' => ['expression' => 'bad'], 'ok' => ['expression' => 'good']])));
	}
}
