<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Unit tests for SmsMessage.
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

use OCA\OpenRegister\Notifications\Service\Notification\SmsMessage;
use OCA\OpenRegister\Notifications\Service\Notification\SmsRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The SMS request is built from the source configuration, a number and a text.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\SmsMessage::class)]
#[UsesClass(SmsRequest::class)]
final class SmsMessageTest extends TestCase {

	private const CONFIG = [SmsMessage::PATH_KEY => '/send', SmsMessage::SENDER_KEY => 'Gemeente'];

	/**
	 * Each source gets its own body, sent to the configured path.
	 *
	 * @return void
	 */
	public function testEachSourceGetsItsOwnBody(): void {
		$cm = (new SmsMessage())->build(sms: new SmsRequest(source: 'cmcom-sms', phone: ' +31612345678 ', text: 'Calamity'), configuration: self::CONFIG);
		$this->assertNotNull($cm);
		$this->assertSame('/send', $cm->path);
		$this->assertSame(
			['messages' => ['msg' => [['from' => 'Gemeente', 'to' => [['number' => '+31612345678']], 'body' => ['type' => 'auto', 'content' => 'Calamity']]]]],
			$cm->body
		);

		$bird = (new SmsMessage())->build(sms: new SmsRequest(source: 'messagebird-sms', phone: '+31612345678', text: 'Calamity'), configuration: self::CONFIG);
		$this->assertSame(['originator' => 'Gemeente', 'recipients' => ['+31612345678'], 'body' => 'Calamity'], $bird?->body);

		$twilio = (new SmsMessage())->build(sms: new SmsRequest(source: 'twilio-sms', phone: '+31612345678', text: 'Calamity'), configuration: self::CONFIG);
		$this->assertSame(['From' => 'Gemeente', 'To' => '+31612345678', 'Body' => 'Calamity'], $twilio?->body);
		$this->assertSame([], $twilio?->headers);
	}//end testEachSourceGetsItsOwnBody()

	/**
	 * An empty number or text gives no message, so the caller skips it.
	 *
	 * @return void
	 */
	public function testAnEmptyNumberOrTextGivesNoMessage(): void {
		$this->assertNull((new SmsMessage())->build(sms: new SmsRequest(source: 'cmcom-sms', phone: '  ', text: 'Calamity'), configuration: self::CONFIG));
		$this->assertNull((new SmsMessage())->build(sms: new SmsRequest(source: 'cmcom-sms', phone: '+31612345678', text: ' '), configuration: self::CONFIG));
	}//end testAnEmptyNumberOrTextGivesNoMessage()

	/**
	 * A source configuration without a path or a sender gives no message.
	 *
	 * @return void
	 */
	public function testAnIncompleteSourceConfigurationGivesNoMessage(): void {
		$this->assertNull((new SmsMessage())->build(sms: new SmsRequest(source: 'twilio-sms', phone: '+31612345678', text: 'x'), configuration: [SmsMessage::SENDER_KEY => 'Gemeente']));
		$this->assertNull((new SmsMessage())->build(sms: new SmsRequest(source: 'twilio-sms', phone: '+31612345678', text: 'x'), configuration: [SmsMessage::PATH_KEY => '/send', SmsMessage::SENDER_KEY => '']));
		$this->assertNull((new SmsMessage())->build(sms: new SmsRequest(source: 'twilio-sms', phone: '+31612345678', text: 'x'), configuration: [SmsMessage::PATH_KEY => ['/send'], SmsMessage::SENDER_KEY => 'Gemeente']));
	}//end testAnIncompleteSourceConfigurationGivesNoMessage()

	/**
	 * A source that is not an SMS source gives no message.
	 *
	 * @return void
	 */
	public function testANonSmsSourceGivesNoMessage(): void {
		$this->assertNull((new SmsMessage())->build(sms: new SmsRequest(source: 'smtp-mail', phone: '+31612345678', text: 'x'), configuration: self::CONFIG));
		$this->assertSame(['cmcom-sms', 'messagebird-sms', 'twilio-sms'], SmsMessage::SOURCES);
	}//end testANonSmsSourceGivesNoMessage()
}//end class
