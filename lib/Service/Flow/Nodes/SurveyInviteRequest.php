<?php

/**
 * SurveyInviteRequest
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Survey\SurveyInvitationRequest;
use OCA\OpenRegister\Service\Survey\SurveySubject;

/**
 * The reading side of SurveyInviteNode: its config values rendered against a
 * record, the durations it reads and the invitation request it sends.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
 */
final class SurveyInviteRequest {

	/**
	 * How long an invitation can be answered when the step does not say.
	 */
	public const DEFAULT_EXPIRES_IN = '30 days';

	/**
	 * The invitation request for one item's record, its config values rendered against it.
	 *
	 * @param array<string, mixed> $json The item's record.
	 * @param FlowNodeCall         $call The step config and the run context; the run's owner (`triggeredBy`) mints the link.
	 *
	 * @return SurveyInvitationRequest The request.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	public function forRecord(array $json, FlowNodeCall $call): SurveyInvitationRequest {
		$config = $call->config;
		$value  = fn (string $key): string => $this->rendered(template: ($config[$key] ?? ''), json: $json);
		return new SurveyInvitationRequest(
			subject: new SurveySubject(
				register: $value('register'),
				survey: $value('survey'),
				subjectObject: $this->subjectOf(rendered: $value('subject'), json: $json)
			),
			respondent: $value('respondent'),
			expiresAt: $this->expiresAt(rendered: $value('expiresIn')),
			minter: (string)($call->context['triggeredBy'] ?? '')
		);
	}//end forRecord()

	/**
	 * One config value rendered against a record, trimmed.
	 *
	 * @param mixed                $template The config value, '' when the key is absent.
	 * @param array<string, mixed> $json     The record.
	 *
	 * @return string The value.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	public function rendered(mixed $template, array $json): string {
		return trim((string)FlowValueTemplate::render(value: (string)$template, json: $json));
	}//end rendered()

	/**
	 * The moment a duration after now, or null when it does not read.
	 *
	 * @param string $duration A duration like "3 days"; a bare number is seconds.
	 *
	 * @return DateTime|null The moment.
	 *
	 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-004-an-invitation-is-fired-by-a-rule-with-a-delay-and-a-fatigue-limit
	 */
	public function after(string $duration): ?DateTime {
		$duration = trim($duration);
		if (ctype_digit($duration) === true) {
			return (new DateTime())->setTimestamp(time() + (int)$duration);
		}

		$timestamp = strtotime('+'.ltrim($duration, '+'));
		if ($timestamp === false || $timestamp <= time()) {
			return null;
		}

		return (new DateTime())->setTimestamp($timestamp);
	}//end after()

	/**
	 * The object the survey asks about: the configured one, else the record's own id.
	 *
	 * @param string               $rendered The rendered `subject` config value.
	 * @param array<string, mixed> $json     The item's record.
	 *
	 * @return string The object id, or empty.
	 */
	private function subjectOf(string $rendered, array $json): string {
		if ($rendered !== '') {
			return $rendered;
		}

		return (string)($json['id'] ?? $json['uuid'] ?? ($json['@self']['id'] ?? ''));
	}//end subjectOf()

	/**
	 * When the invitation stops being answerable, as ISO 8601; empty when the duration does not read.
	 *
	 * @param string $rendered The rendered `expiresIn` config value; the default when empty.
	 *
	 * @return string The moment, or empty.
	 */
	private function expiresAt(string $rendered): string {
		if ($rendered === '') {
			$rendered = self::DEFAULT_EXPIRES_IN;
		}

		return ($this->after(duration: $rendered)?->format('c') ?? '');
	}//end expiresAt()
}//end class
