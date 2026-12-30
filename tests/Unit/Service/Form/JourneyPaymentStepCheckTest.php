<?php

/**
 * A payment step is judged at save: a provider, a subject written before it, no amount, a known gate.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JourneyPaymentStepCheck;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The four rules of ADR-085 Decision 8, one step at a time.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\JourneyPaymentStepCheck::class)]
class JourneyPaymentStepCheckTest extends TestCase {

	/**
	 * The check, with findings rendered as plain text.
	 *
	 * @return JourneyPaymentStepCheck The check.
	 */
	private function check(): JourneyPaymentStepCheck {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s', '%3$s'], '%s', $text), $parameters)
		);

		return new JourneyPaymentStepCheck(l10n: $l10n);
	}//end check()

	/**
	 * The messages of a step's findings.
	 *
	 * @param array<string, mixed> $step    The step.
	 * @param list<string>         $written The write names before it.
	 *
	 * @return list<string> The messages.
	 */
	private function messages(array $step, array $written=['aanvraag']): array {
		return array_column($this->check()->findings(step: $step, index: 2, written: $written), 'message');
	}//end messages()

	/**
	 * A well-formed step has no findings.
	 *
	 * @return void
	 */
	public function testAWellFormedStepHasNoFindings(): void {
		$step = ['id' => 'leges', 'type' => 'payment', 'provider' => 'shillinq', 'subject' => 'aanvraag'];

		$this->assertSame([], $this->check()->findings(step: $step, index: 0, written: ['aanvraag']));
		$this->assertSame([], $this->check()->findings(step: $step + ['gate' => 'optional'], index: 0, written: ['aanvraag']));
	}//end testAWellFormedStepHasNoFindings()

	/**
	 * Every fault is reported, each under the step's id, with code payment-step.
	 *
	 * @return void
	 */
	public function testEveryFaultIsReportedUnderTheStep(): void {
		$findings = $this->check()->findings(
			step: ['id' => 'leges', 'type' => 'payment', 'subject' => 'zaak', 'amount' => 12, 'gate' => 'always'],
			index: 2,
			written: ['aanvraag', 'write0']
		);

		$this->assertCount(4, $findings);
		$this->assertSame(['leges'], array_values(array_unique(array_column($findings, 'step'))));
		$this->assertSame([JourneyPaymentStepCheck::PAYMENT_STEP], array_values(array_unique(array_column($findings, 'code'))));
		$this->assertStringContainsString('provider', $findings[0]['message']);
		$this->assertStringContainsString('zaak is not one (written before it: aanvraag, write0)', $findings[1]['message']);
		$this->assertStringContainsString('fee schedule', $findings[2]['message']);
		$this->assertStringContainsString('always; the accepted gates are required, optional', $findings[3]['message']);
	}//end testEveryFaultIsReportedUnderTheStep()

	/**
	 * A step without an id is named by its position; a gate that is not text is named by its type.
	 *
	 * @return void
	 */
	public function testAStepWithoutAnIdIsNamedByPosition(): void {
		$messages = $this->messages(step: ['type' => 'payment', 'provider' => 'shillinq', 'subject' => 'aanvraag', 'gate' => ['required']]);

		$this->assertCount(1, $messages);
		$this->assertStringContainsString('Payment step #3 has gate array', $messages[0]);
	}//end testAStepWithoutAnIdIsNamedByPosition()

	/**
	 * Nothing written before the step leaves no subject to name.
	 *
	 * @return void
	 */
	public function testNoEarlierWriteLeavesNoSubject(): void {
		$messages = $this->messages(step: ['id' => 'leges', 'provider' => 'shillinq', 'subject' => 'aanvraag'], written: []);

		$this->assertCount(1, $messages);
		$this->assertStringContainsString('aanvraag is not one', $messages[0]);
	}//end testNoEarlierWriteLeavesNoSubject()
}//end class
