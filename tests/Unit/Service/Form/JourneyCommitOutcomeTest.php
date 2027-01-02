<?php

/**
 * JourneyCommitOutcome: the outcome arrays of a journey step's commit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Service\Form\JourneyCommitOutcome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The outcomes a repeating journey commit reports (REQ-FJR-010).
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyCommitOutcome::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FormSubmitRefusedException::class)]
final class JourneyCommitOutcomeTest extends TestCase {

	private JourneyCommitOutcome $outcomes;

	protected function setUp(): void {
		$this->outcomes = new JourneyCommitOutcome();
	}//end setUp()

	public function testTheOnceOutcomeReadsReferenceIdAndObjectsFromTheAnswer(): void {
		$outcome = $this->outcomes->once(answer: ['reference' => 'r-1', 'id' => 'i-1', 'objects' => ['a' => ['as' => 'order']]]);

		self::assertSame(expected: 'r-1', actual: $outcome['reference']);
		self::assertSame(expected: 'i-1', actual: $outcome['id']);
		self::assertSame(expected: [['as' => 'order']], actual: $outcome['objects']);
	}//end testTheOnceOutcomeReadsReferenceIdAndObjectsFromTheAnswer()

	public function testTheOnceOutcomeOfAnEmptyAnswerHasNothing(): void {
		self::assertSame(expected: ['reference' => null, 'id' => null, 'objects' => []], actual: $this->outcomes->once(answer: []));
	}//end testTheOnceOutcomeOfAnEmptyAnswerHasNothing()

	public function testTheKeptOutcomeListsEveryWriteAndLeadsWithTheFirst(): void {
		$outcome = $this->outcomes->kept(uuids: ['order' => 'u-1', 'note' => 'u-2']);

		self::assertSame(expected: 'u-1', actual: $outcome['id']);
		self::assertSame(expected: 'u-1', actual: $outcome['reference']);
		self::assertSame(expected: [
				['as' => 'order', 'id' => 'u-1', 'reference' => 'u-1', 'status' => JourneyCommitOutcome::KEPT],
				['as' => 'note', 'id' => 'u-2', 'reference' => 'u-2', 'status' => 'kept'],
			], actual: $outcome['objects']);
	}//end testTheKeptOutcomeListsEveryWriteAndLeadsWithTheFirst()

	public function testARefusedOutcomeCarriesTheStatusMessageAndFindings(): void {
		$findings = [['field' => 'qty', 'code' => 'required', 'message' => 'Needed']];
		$outcome  = $this->outcomes->refused(refused: new FormSubmitRefusedException(message: 'No', status: 409, findings: $findings));

		self::assertSame(expected: ['status' => JourneyCommitOutcome::REFUSED, 'code' => 409, 'message' => 'No', 'findings' => $findings], actual: $outcome);
	}//end testARefusedOutcomeCarriesTheStatusMessageAndFindings()
}//end class
