<?php

/**
 * OpenRegister TemporalCalculationClassifierTest
 *
 * Unit coverage for sorting declared calculations into stamps, temporal and plain ones.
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

use OCA\OpenRegister\Kernel\Contracts\Core\FilterPlaceholdersInterface;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\ClockReading;
use OCA\OpenRegister\Service\Calculation\TemporalCalculationClassifier;
use PHPUnit\Framework\TestCase;

class TemporalCalculationClassifierTest extends TestCase {

	private TemporalCalculationClassifier $classifier;

	protected function setUp(): void {
		parent::setUp();
		$this->classifier = new TemporalCalculationClassifier(
			evaluator: new CalculationEvaluator($this->createMock(FilterPlaceholdersInterface::class))
		);
	}//end setUp()

	/**
	 * The calculations of the DSAR register, trimmed to what classification reads.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function dsar(): array {
		return [
			'closedAt' => ['materialise' => true, 'expression' => ['if' => [['eq' => [['prop' => 'status'], 'closed']], ['coalesce' => [['prop' => 'closedAt'], ['formatDate' => [['now' => []], 'c']]]], ['prop' => 'closedAt']]]],
			'retainUntil' => ['materialise' => true, 'expression' => ['dateAdd' => ['date' => ['prop' => 'closedAt'], 'amount' => ['prop' => '@ref.pack.months'], 'unit' => 'months']]],
			'daysRemaining' => ['materialise' => true, 'expression' => ['diffDays' => [['coalesce' => [['prop' => 'extendedUntil'], ['prop' => 'dueAt']]], ['now' => []]]]],
			'isOverdue' => ['materialise' => true, 'expression' => ['lt' => [['prop' => 'daysRemaining'], 0]]],
			'escalationTier' => ['materialise' => true, 'expression' => ['if' => [['gt' => [['-' => [['prop' => 'daysRemaining']]], ['prop' => '@ref.pack.escalationTiers.2.offsetDays']]], 'breached', 'on-track']]],
			'breachedAt' => ['materialise' => true, 'expression' => ['if' => [['eq' => [['prop' => 'escalationTier'], 'breached']], ['coalesce' => [['prop' => 'breachedAt'], ['now' => []]]], ['prop' => 'breachedAt']]]],
			'title' => ['expression' => ['concat' => [['prop' => 'subject'], ' request']]],
		];
	}//end dsar()

	/**
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
	 */
	public function testACountdownAndWhatReadsItAreTemporal(): void {
		$names = $this->classifier->temporalNames(calculations: $this->dsar());

		sort($names);
		$this->assertSame(['daysRemaining', 'escalationTier', 'isOverdue'], $names);
	}//end testACountdownAndWhatReadsItAreTemporal()

	/**
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
	 */
	public function testAStampIsNotTemporalAndWhatReadsItIsPlain(): void {
		$calculations = $this->dsar();

		$this->assertTrue($this->classifier->isStamp(name: 'closedAt', spec: $calculations['closedAt']));
		$this->assertTrue($this->classifier->isStamp(name: 'breachedAt', spec: $calculations['breachedAt']));
		$this->assertFalse($this->classifier->isStamp(name: 'daysRemaining', spec: $calculations['daysRemaining']));
		$this->assertNotContains('retainUntil', $this->classifier->temporalNames(calculations: $calculations));
	}//end testAStampIsNotTemporalAndWhatReadsItIsPlain()

	/**
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function testReadTimeLeavesOutWhatReadsAReference(): void {
		$picked = $this->classifier->readTimeCalculations(calculations: $this->dsar());

		$this->assertSame(['daysRemaining', 'isOverdue'], array_keys($picked));
	}//end testReadTimeLeavesOutWhatReadsAReference()

	/**
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
	 */
	public function testEveryFormOfTheClockIsRead(): void {
		$clock = new ClockReading();

		$this->assertTrue($clock->readsClock(expression: ['dateDiff' => ['from' => 'now', 'to' => ['prop' => 'dueDate'], 'unit' => 'days']]));
		$this->assertTrue($clock->readsClock(expression: ['lt' => [['prop' => 'dueAt'], ['now' => true]]]));
		$this->assertFalse($clock->readsClock(expression: null));
	}//end testEveryFormOfTheClockIsRead()

	/**
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-calculation-that-reads-the-clock-is-temporal-a-stamp-is-not
	 */
	public function testAMalformedDeclarationIsPlain(): void {
		$names = $this->classifier->temporalNames(calculations: ['broken' => 'now', 'empty' => []]);

		$this->assertSame([], $names);
	}//end testAMalformedDeclarationIsPlain()
}//end class
