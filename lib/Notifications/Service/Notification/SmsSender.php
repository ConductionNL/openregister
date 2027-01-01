<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * Sends one notification SMS through a configured SMS source.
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

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageDispatcherInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;
use Psr\Log\LoggerInterface;

/**
 * Sends one SMS through the same dispatch path as `POST /api/integrations/sms/send`.
 *
 * Never throws: the outcome says what happened, as with the other channel senders.
 * An empty number or text, or a source without a send path or sender id, is a skip,
 * logged without the number or the text (both may be personal data).
 *
 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
 */
class SmsSender {

	/**
	 * The SMS left through the source.
	 *
	 * @var string
	 */
	public const OUTCOME_DISPATCHED = NcNotificationSender::OUTCOME_DISPATCHED;

	/**
	 * Nothing was sent: no number, no text, or an incomplete source configuration.
	 *
	 * @var string
	 */
	public const OUTCOME_SKIPPED = 'skipped';

	/**
	 * The source refused the SMS or could not be reached.
	 *
	 * @var string
	 */
	public const OUTCOME_FAILED = NcNotificationSender::OUTCOME_FAILED;

	/**
	 * Builds the request each SMS source expects.
	 *
	 * @var SmsMessage
	 */
	private readonly SmsMessage $builder;

	/**
	 * Constructor.
	 *
	 * @param MessageDispatcherInterface $dispatcher The messaging dispatch leaf.
	 * @param LoggerInterface            $logger     Logger for skips and failures.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MessageDispatcherInterface $dispatcher,
		private readonly LoggerInterface $logger,
	) {
		$this->builder = new SmsMessage();
	}//end __construct()

	/**
	 * Send one SMS.
	 *
	 * @param string $source The SMS source slug the rule names.
	 * @param string $phone  The recipient's number, read from the object's phone field.
	 * @param string $text   The message text.
	 *
	 * @return string One of the OUTCOME_* constants.
	 *
	 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
	 */
	public function send(string $source, string $phone, string $text): string {
		if (trim($phone) === '') {
			$this->logger->info('SmsSender skipped a notification SMS: the object holds no phone number.', ['source' => $source]);
			return self::OUTCOME_SKIPPED;
		}

		$message = $this->builder->build(source: $source, configuration: $this->dispatcher->configurationOf(source: $source), phone: $phone, text: $text);
		if ($message === null) {
			$this->logger->warning(
				'SmsSender skipped a notification SMS: the source is not an SMS source, or has no smsPath or smsSender, or the text is empty.',
				['source' => $source]
			);
			return self::OUTCOME_SKIPPED;
		}

		return $this->dispatched(source: $source, message: $message);
	}//end send()

	/**
	 * Hand a built SMS to the source's dispatcher and say how it went.
	 *
	 * @param string          $source  The SMS source slug.
	 * @param OutboundMessage $message The built message.
	 *
	 * @return string OUTCOME_DISPATCHED when the source sent it, else OUTCOME_FAILED (logged).
	 */
	private function dispatched(string $source, OutboundMessage $message): string {
		$result = $this->dispatcher->dispatch(source: $source, message: $message);
		if (($result['status'] ?? null) !== 'sent') {
			$this->logger->warning('SmsSender could not send a notification SMS.', ['source' => $source, 'cause' => ($result['cause'] ?? null)]);
			return self::OUTCOME_FAILED;
		}

		return self::OUTCOME_DISPATCHED;
	}//end dispatched()
}//end class
