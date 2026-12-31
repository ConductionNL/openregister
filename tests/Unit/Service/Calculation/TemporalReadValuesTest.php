<?php

/**
 * OpenRegister TemporalReadValuesTest
 *
 * Unit coverage for the read-time values of temporal calculations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\FilterPlaceholdersInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\TemporalReadValues;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class TemporalReadValuesTest extends TestCase {

	private TemporalReadValues $values;

	protected function setUp(): void {
		parent::setUp();
		$placeholders = $this->createMock(FilterPlaceholdersInterface::class);
		$placeholders->method('resolve')->willReturnArgument(0);
		$evaluator = new CalculationEvaluator($placeholders);
		$this->values = new TemporalReadValues(evaluator: $evaluator, logger: $this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * A countdown, a flag reading it, a tier reading a reference and a plain title.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function declared(): array {
		return [
			'daysRemaining' => ['materialise' => true, 'expression' => ['diffDays' => [['prop' => 'dueAt'], ['now' => []]]]],
			'isOverdue' => ['materialise' => true, 'expression' => ['lt' => [['prop' => 'daysRemaining'], 0]]],
			'escalationTier' => ['materialise' => true, 'expression' => ['if' => [['gt' => [['prop' => 'daysRemaining'], ['prop' => '@ref.pack.days']]], 'on-track', 'reminder']]],
			'title' => ['expression' => ['concat' => [['prop' => 'subject'], '!']]],
		];
	}//end declared()

	/**
	 * A stored countdown and the flag that reads it are replaced by today's values.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function testAnUntouchedObjectShowsTodaysCountdown(): void {
		$payload = [
			'dueAt' => (new DateTimeImmutable('-3 days'))->format('Y-m-d'),
			'daysRemaining' => 30,
			'isOverdue' => false,
			'escalationTier' => 'reminder',
			'subject' => 'x',
			'title' => 'stored',
		];

		$values = $this->values->currentValues(declared: $this->declared(), payload: $payload);

		self::assertSame(['daysRemaining', 'isOverdue'], array_keys($values));
		self::assertLessThan(0, $values['daysRemaining']);
		self::assertTrue($values['isOverdue']);
	}//end testAnUntouchedObjectShowsTodaysCountdown()

	/**
	 * A value the caller did not select is not added, yet what reads it still sees today's value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function testAFieldSelectionIsRespected(): void {
		$payload = ['dueAt' => (new DateTimeImmutable('+10 days'))->format('Y-m-d'), 'isOverdue' => true];

		$values = $this->values->currentValues(declared: $this->declared(), payload: $payload);

		self::assertSame(['isOverdue' => false], $values);
	}//end testAFieldSelectionIsRespected()

	/**
	 * A schema without temporal calculations gets nothing back.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function testNoTemporalCalculationsNoValues(): void {
		$values = $this->values->currentValues(declared: ['title' => $this->declared()['title']], payload: ['subject' => 'x', 'title' => 'x!']);

		self::assertSame([], $values);
	}//end testNoTemporalCalculationsNoValues()
}//end class
