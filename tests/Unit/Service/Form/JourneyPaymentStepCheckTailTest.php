<?php

/**
 * JourneyPaymentStepCheckTailTest: a payment step whose subject is not text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JourneyPaymentStepCheck;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * JourneyPaymentStepCheck::findings() for a subject that is not a string.
 */
#[CoversClass(JourneyPaymentStepCheck::class)]
class JourneyPaymentStepCheckTailTest extends TestCase {

	/**
	 * A subject that is not text is named as an empty subject, with the writes before the step listed.
	 *
	 * @return void
	 */
	public function testASubjectThatIsNotTextIsNamedEmpty(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => vsprintf(str_replace(['%1$s', '%2$s', '%3$s'], '%s', $text), $parameters)
		);

		$messages = array_column(
			(new JourneyPaymentStepCheck(l10n: $l10n))->findings(
				step: ['id' => 'leges', 'type' => 'payment', 'provider' => 'shillinq', 'subject' => ['aanvraag'], 'amount' => 25, 'gate' => 'submit'],
				index: 2,
				written: ['aanvraag']
			),
			'message'
		);

		$this->assertContains('Payment step leges names in subject an object a step before it writes;  is not one (written before it: aanvraag).', $messages);
	}//end testASubjectThatIsNotTextIsNamedEmpty()
}//end class
