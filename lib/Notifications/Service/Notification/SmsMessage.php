<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The vendor-shaped request for one notification SMS.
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

use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;

/**
 * Builds the request one SMS source expects from a number and a text.
 *
 * The send path and the sender id are not declared on the rule: they live on
 * the admin-owned source configuration (`smsPath`, `smsSender`), so a schema
 * author needs no vendor knowledge (Ruben, 28 Dec 2026, on openregister#17330).
 * Each supported source gets its own body shape; the gateway credential stays
 * on the source and never enters the body.
 *
 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
 */
final class SmsMessage {

	/**
	 * The source configuration key holding the send path.
	 *
	 * @var string
	 */
	public const PATH_KEY = 'smsPath';

	/**
	 * The source configuration key holding the sender id or number.
	 *
	 * @var string
	 */
	public const SENDER_KEY = 'smsSender';

	/**
	 * The SMS sources a notification can send through.
	 *
	 * @var array<int,string>
	 */
	public const SOURCES = ['cmcom-sms', 'messagebird-sms', 'twilio-sms'];

	/**
	 * Build the request for one SMS, or null when it cannot be sent.
	 *
	 * @param string               $source        The SMS source slug (one of SOURCES).
	 * @param array<string, mixed> $configuration The source's configuration.
	 * @param string               $phone         The recipient's number.
	 * @param string               $text          The message text.
	 *
	 * @return OutboundMessage|null The request, or null for an unknown source, an empty number or text,
	 *                              or a source configuration without a send path or a sender.
	 *
	 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
	 */
	public function build(string $source, array $configuration, string $phone, string $text): ?OutboundMessage {
		$phone  = trim($phone);
		$path   = self::configured(configuration: $configuration, key: self::PATH_KEY);
		$sender = self::configured(configuration: $configuration, key: self::SENDER_KEY);
		if (self::anyMissing(values: [$phone, trim($text), $path, $sender]) === true) {
			return null;
		}

		$body = self::body(source: $source, sender: $sender, phone: $phone, text: $text);
		if ($body === null) {
			return null;
		}

		return new OutboundMessage(path: $path, body: $body);
	}//end build()

	/**
	 * Whether any value is absent (null) or an empty string.
	 *
	 * @param array<int, string|null> $values The values to check.
	 *
	 * @return bool True when at least one value is null or empty.
	 */
	private static function anyMissing(array $values): bool {
		return in_array('', $values, true) === true || in_array(null, $values, true) === true;
	}//end anyMissing()

	/**
	 * The body shape of one source.
	 *
	 * @param string $source The SMS source slug.
	 * @param string $sender The sender id or number.
	 * @param string $phone  The recipient's number.
	 * @param string $text   The message text.
	 *
	 * @return array<string, mixed>|null The body, or null for a source that is not an SMS source.
	 */
	private static function body(string $source, string $sender, string $phone, string $text): ?array {
		return match ($source) {
			'cmcom-sms' => [
				'messages' => [
					'msg' => [
						['from' => $sender, 'to' => [['number' => $phone]], 'body' => ['type' => 'auto', 'content' => $text]],
					],
				],
			],
			'messagebird-sms' => ['originator' => $sender, 'recipients' => [$phone], 'body' => $text],
			'twilio-sms' => ['From' => $sender, 'To' => $phone, 'Body' => $text],
			default => null,
		};
	}//end body()

	/**
	 * A non-empty string value of the source configuration.
	 *
	 * @param array<string, mixed> $configuration The source's configuration.
	 * @param string               $key           The key to read.
	 *
	 * @return string|null The trimmed value, or null when absent, empty or not a string.
	 */
	private static function configured(array $configuration, string $key): ?string {
		$value = $configuration[$key] ?? null;
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end configured()
}//end class
