<?php

/**
 * Tests for the anonymisation target that clears the state-history projection.
 *
 * Pins that preparing only counts the changed properties' intervals (a read, so
 * an unreachable projection stops the act while the record is whole), that
 * applying deletes exactly those intervals for the plan's record, and that a
 * failing read surfaces from prepare without anything being deleted.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\ObjectPropertyHistoryInterface;
use OCA\OpenRegister\Service\Archival\AnonymisationPlan;
use OCA\OpenRegister\Service\Archival\AnonymisedPayload;
use OCA\OpenRegister\Service\Archival\StateHistoryAnonymisationTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for StateHistoryAnonymisationTarget.
 */
class StateHistoryAnonymisationTargetTest extends TestCase {

	private ObjectPropertyHistoryInterface&MockObject $history;

	private StateHistoryAnonymisationTarget $target;

	private AnonymisationPlan $plan;

	protected function setUp(): void {
		parent::setUp();
		$this->history = $this->createMock(ObjectPropertyHistoryInterface::class);
		$this->target  = new StateHistoryAnonymisationTarget($this->history);
		$this->plan    = new AnonymisationPlan(
			'uuid-1',
			'standard',
			new AnonymisedPayload(['name' => 'Alice', 'city' => 'Utrecht'], ['name' => 'p', 'city' => 'Utrecht'], ['name'], ['city']),
			'salt'
		);
	}

	public function testItNamesItselfForTheRefusalAndTheReport(): void {
		$this->assertSame('the state-history projection', $this->target->name());
	}

	public function testPrepareOnlyCountsTheChangedPropertiesIntervals(): void {
		$this->history->expects($this->once())->method('countForObjectProperties')
			->with('uuid-1', ['name'])->willReturn(4);
		$this->history->expects($this->never())->method('deleteForObjectProperties');

		$this->target->prepare($this->plan);
	}

	public function testApplyDeletesTheChangedPropertiesIntervalsOfThePlansRecord(): void {
		$this->history->expects($this->once())->method('deleteForObjectProperties')
			->with('uuid-1', ['name']);
		$this->history->expects($this->never())->method('countForObjectProperties');

		$this->target->apply($this->plan);
	}

	public function testAnUnreadableProjectionStopsPrepareBeforeAnythingIsDeleted(): void {
		$this->history->method('countForObjectProperties')->willThrowException(new \RuntimeException('projection down'));
		$this->history->expects($this->never())->method('deleteForObjectProperties');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('projection down');

		$this->target->prepare($this->plan);
	}
}
