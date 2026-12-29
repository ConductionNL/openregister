<?php

/**
 * Renders the request alert notifications of the observability thresholds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notification;

use OCP\IL10N;
use OCP\Notification\INotification;

/**
 * Tells an administrator that the error rate or the p95 response time crossed its threshold.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
 */
class ObservabilitySubjectRenderer extends SubjectRenderer {

	/**
	 * The error-rate alert subject; equal to RequestAlertEvaluator::SUBJECT_ERROR_RATE (pinned by a test).
	 *
	 * @var string
	 */
	public const SUBJECT_ERROR_RATE = 'observability_error_rate';

	/**
	 * The response-time alert subject; equal to RequestAlertEvaluator::SUBJECT_RESPONSE_TIME (pinned by a test).
	 *
	 * @var string
	 */
	public const SUBJECT_RESPONSE_TIME = 'observability_response_time';

	/**
	 * Render a request alert notification.
	 *
	 * @param INotification $notification The notification to prepare
	 * @param IL10N         $l            The localization instance
	 *
	 * @return INotification|null The prepared notification, or null for another subject
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	#[\Override]
	public function render(INotification $notification, IL10N $l): ?INotification {
		if ($notification->getSubject() === self::SUBJECT_ERROR_RATE) {
			$this->withErrorRateTexts(notification: $notification, l: $l);
			return $this->withAppIcon(notification: $notification);
		}

		if ($notification->getSubject() === self::SUBJECT_RESPONSE_TIME) {
			$this->withResponseTimeTexts(notification: $notification, l: $l);
			return $this->withAppIcon(notification: $notification);
		}

		return null;
	}//end render()

	/**
	 * Set the parsed subject and message of an error-rate alert.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l            The translator for the reader's language.
	 *
	 * @return void
	 */
	private function withErrorRateTexts(INotification $notification, IL10N $l): void {
		$parameters = $notification->getSubjectParameters();
		$notification->setParsedSubject($l->t('OpenRegister error rate is over its alert threshold'));
		$notification->setParsedMessage(
			$l->t(
				'%1$s%% of the requests in the last %2$s minutes failed with a server error; the threshold is %3$s%%.',
				[(string) ($parameters['ratePercent'] ?? '?'), (string) ($parameters['windowMinutes'] ?? 5), (string) ($parameters['thresholdPercent'] ?? '?')]
			)
		);
	}//end withErrorRateTexts()

	/**
	 * Set the parsed subject and message of a response-time alert.
	 *
	 * @param INotification $notification The notification.
	 * @param IL10N         $l            The translator for the reader's language.
	 *
	 * @return void
	 */
	private function withResponseTimeTexts(INotification $notification, IL10N $l): void {
		$parameters = $notification->getSubjectParameters();
		$notification->setParsedSubject($l->t('OpenRegister response time is over its alert threshold'));
		$notification->setParsedMessage(
			$l->t(
				'The 95th percentile response time in the last %1$s minutes was %2$s ms; the threshold is %3$s ms.',
				[(string) ($parameters['windowMinutes'] ?? 5), (string) ($parameters['p95Ms'] ?? '?'), (string) ($parameters['thresholdMs'] ?? '?')]
			)
		);
	}//end withResponseTimeTexts()
}//end class
