<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Unit tests for SmsRequest.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);


namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\SmsRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * One SMS keeps its source and text and trims its number.
 */
#[CoversClass(SmsRequest::class)]
class SmsRequestTest extends TestCase {

	/**
	 * The number loses its surrounding whitespace; source and text stay as given.
	 *
	 * @return void
	 */
	public function testTheNumberIsTrimmedAndTheRestKept(): void {
		$sms = new SmsRequest(source: 'twilio-sms', phone: ' +31612345678 ', text: ' Calamity ');

		$this->assertSame(expected: 'twilio-sms', actual: $sms->source);
		$this->assertSame(expected: '+31612345678', actual: $sms->phone);
		$this->assertSame(expected: ' Calamity ', actual: $sms->text);
		$this->assertFalse(condition: $sms->isEmpty());
	}//end testTheNumberIsTrimmedAndTheRestKept()

	/**
	 * A blank number or a blank text leaves nothing to send.
	 *
	 * @return void
	 */
	public function testABlankNumberOrTextIsEmpty(): void {
		$this->assertTrue(condition: (new SmsRequest(source: 'twilio-sms', phone: '  ', text: 'Calamity'))->isEmpty());
		$this->assertTrue(condition: (new SmsRequest(source: 'twilio-sms', phone: '+31612345678', text: ' '))->isEmpty());
	}//end testABlankNumberOrTextIsEmpty()
}//end class
