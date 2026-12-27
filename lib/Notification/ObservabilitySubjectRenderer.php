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
	 * @param IL10N $l The localization instance
	 *
	 * @return INotification|null The prepared notification, or null for another subject
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-alerting-threshold-configuration
	 */
	#[\Override]
	public function render(INotification $notification, IL10N $l): ?INotification {
		$parameters = $notification->getSubjectParameters();
		if ($notification->getSubject() === self::SUBJECT_ERROR_RATE) {
			return $this->renderErrorRate(notification: $notification, l: $l, parameters: $parameters);
		}

		if ($notification->getSubject() === self::SUBJECT_RESPONSE_TIME) {
			return $this->renderResponseTime(notification: $notification, l: $l, parameters: $parameters);
		}

		return null;
	}//end render()

	/**
	 * Render the alert that the error rate is over its threshold.
	 *
	 * @param INotification $notification The notification being rendered.
	 * @param IL10N $l The language of the recipient.
	 * @param array<array-key, mixed> $parameters The subject parameters.
	 *
	 * @return INotification The rendered notification.
	 */
	private function renderErrorRate(INotification $notification, IL10N $l, array $parameters): INotification {
		$notification->setParsedSubject($l->t('OpenRegister error rate is over its alert threshold'));
		$notification->setParsedMessage(
			$l->t(
				'%1$s%% of the requests in the last %2$s minutes failed with a server error; the threshold is %3$s%%.',
				[(string)($parameters['ratePercent'] ?? '?'), self::windowMinutes(parameters: $parameters), (string)($parameters['thresholdPercent'] ?? '?')]
			)
		);
		return $this->withAppIcon(notification: $notification);
	}//end renderErrorRate()

	/**
	 * Render the alert that the response time is over its threshold.
	 *
	 * @param INotification $notification The notification being rendered.
	 * @param IL10N $l The language of the recipient.
	 * @param array<array-key, mixed> $parameters The subject parameters.
	 *
	 * @return INotification The rendered notification.
	 */
	private function renderResponseTime(INotification $notification, IL10N $l, array $parameters): INotification {
		$notification->setParsedSubject($l->t('OpenRegister response time is over its alert threshold'));
		$notification->setParsedMessage(
			$l->t(
				'The 95th percentile response time in the last %1$s minutes was %2$s ms; the threshold is %3$s ms.',
				[self::windowMinutes(parameters: $parameters), (string)($parameters['p95Ms'] ?? '?'), (string)($parameters['thresholdMs'] ?? '?')]
			)
		);
		return $this->withAppIcon(notification: $notification);
	}//end renderResponseTime()

	/**
	 * The alert window in minutes, 5 when the notification does not say.
	 *
	 * @param array<array-key, mixed> $parameters The subject parameters.
	 *
	 * @return string The minutes.
	 */
	private static function windowMinutes(array $parameters): string {
		return (string)($parameters['windowMinutes'] ?? 5);
	}//end windowMinutes()
}//end class
