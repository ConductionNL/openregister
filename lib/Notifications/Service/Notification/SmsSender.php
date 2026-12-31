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
	 * The log line for an SMS the source configuration cannot carry.
	 *
	 * @var string
	 */
	private const INCOMPLETE = 'SmsSender skipped a notification SMS: the source is not an SMS source, '
		.'or has no smsPath or smsSender, or the text is empty.';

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
	 * @param SmsRequest $sms The source the rule names, the number read from the object's phone field, and the text.
	 *
	 * @return string One of the OUTCOME_* constants.
	 *
	 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
	 */
	public function send(SmsRequest $sms): string {
		if ($sms->phone === '') {
			$this->logger->info('SmsSender skipped a notification SMS: the object holds no phone number.', ['source' => $sms->source]);
			return self::OUTCOME_SKIPPED;
		}

		$message = $this->builder->build(sms: $sms, configuration: $this->dispatcher->configurationOf(source: $sms->source));
		if ($message === null) {
			$this->logger->warning(self::INCOMPLETE, ['source' => $sms->source]);
			return self::OUTCOME_SKIPPED;
		}

		return $this->dispatch(source: $sms->source, message: $message);
	}//end send()

	/**
	 * Hand the built request to the source and read its outcome.
	 *
	 * @param string          $source  The SMS source slug.
	 * @param OutboundMessage $message The request the source expects.
	 *
	 * @return string OUTCOME_DISPATCHED, or OUTCOME_FAILED when the source refused or could not be reached.
	 */
	private function dispatch(string $source, OutboundMessage $message): string {
		$result = $this->dispatcher->dispatch(source: $source, message: $message);
		if (($result['status'] ?? null) !== 'sent') {
			$this->logger->warning('SmsSender could not send a notification SMS.', ['source' => $source, 'cause' => ($result['cause'] ?? null)]);
			return self::OUTCOME_FAILED;
		}

		return self::OUTCOME_DISPATCHED;
	}//end dispatch()
}//end class
