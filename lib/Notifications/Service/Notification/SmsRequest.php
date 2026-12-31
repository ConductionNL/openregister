<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * One notification SMS to send: the source it goes through, the number and the text.
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

/**
 * The source slug, the recipient's number (trimmed) and the message text of one SMS.
 *
 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
 */
final class SmsRequest {

	/**
	 * The recipient's number, without surrounding whitespace.
	 *
	 * @var string
	 */
	public readonly string $phone;

	/**
	 * Constructor.
	 *
	 * @param string $source The SMS source slug the rule names.
	 * @param string $phone  The recipient's number.
	 * @param string $text   The message text.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $source,
		string $phone,
		public readonly string $text,
	) {
		$this->phone = trim($phone);
	}//end __construct()

	/**
	 * Whether the SMS has no number or no text to send.
	 *
	 * @return bool True when the number or the text is empty.
	 *
	 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
	 */
	public function isEmpty(): bool {
		return $this->phone === '' || trim($this->text) === '';
	}//end isEmpty()
}//end class
