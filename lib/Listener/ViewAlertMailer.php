<?php

/**
 * The email channel of a view alert, sent in each recipient's own language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Mails every recipient of a crossed view alert, for {@see ViewAlertCrossedListener}.
 * A mail that was not dispatched is logged and the others are still sent.
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
 */
final class ViewAlertMailer {

	/**
	 * Constructor.
	 *
	 * @param ViewAlertMail   $mail   The email channel and the recipient's language.
	 * @param LoggerInterface $logger Logs a mail that was not sent.
	 */
	public function __construct(
		private readonly ViewAlertMail $mail,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mail the crossing to each recipient, in their own language.
	 *
	 * @param ViewAlertDeliveryRun $run The delivery: recipients and the view, count and threshold.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-view-alert-fires-once-per-crossing-and-re-arms
	 */
	public function mailAll(ViewAlertDeliveryRun $run): void {
		$parameters = $run->parameters;
		foreach ($run->uids as $uid) {
			$l = $this->mail->l10nFactory->get('openregister', $this->mail->l10nFactory->getUserLanguage($this->mail->userManager->get($uid)));
			$subject = $l->t('%1$s is at %2$s', [$parameters['view'], $parameters['count']]);
			$outcome = $this->mail->email->send(uid: $uid, subject: $subject, body: self::mailBody(l: $l, parameters: $parameters));
			if ($outcome !== MessageChannelsInterface::OUTCOME_DISPATCHED) {
				$this->logger->warning(
					'[ViewAlertCrossedListener] View {view} alert email to {uid} was not sent: {outcome}',
					['view' => $parameters['viewId'], 'uid' => $uid, 'outcome' => $outcome]
				);
			}
		}
	}//end mailAll()

	/**
	 * The mail body: the count against the threshold, above or below as the alert reads.
	 *
	 * @param IL10N                $l          The recipient's translations.
	 * @param array<string, mixed> $parameters The view, count, operator and threshold.
	 *
	 * @return string The body.
	 */
	private static function mailBody(IL10N $l, array $parameters): string {
		$values = [$parameters['view'], $parameters['count'], $parameters['threshold']];
		if ($parameters['operator'] === ViewAlertsInterface::GTE) {
			return $l->t('The view %1$s counts %2$s, at or above its threshold of %3$s.', $values);
		}

		return $l->t('The view %1$s counts %2$s, at or below its threshold of %3$s.', $values);
	}//end mailBody()
}//end class
