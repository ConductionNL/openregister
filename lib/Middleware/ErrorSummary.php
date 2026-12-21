<?php

/**
 * Error summary
 *
 * Rebuilds the summary sentence of a 4xx body after its findings were translated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

/**
 * A body whose message repeats its findings as "property: message." sentences
 * gets that summary rebuilt from the translated findings. Holds no state; split
 * from ErrorMessageTranslationMiddleware, which builds it.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 */
final class ErrorSummary {
	/**
	 * The response members that carry a sentence for the caller.
	 *
	 * @var list<string>
	 */
	public const MESSAGE_MEMBERS = ['message', 'error', 'detail'];

	/**
	 * The body with a guard's joined summary rebuilt from its translated findings,
	 * wherever the original body carried that exact summary.
	 *
	 * @param array<mixed> $data     The translated body.
	 * @param array<mixed> $original The body as the controller returned it.
	 *
	 * @return array<mixed>
	 */
	public function rebuilt(array $data, array $original): array {
		$summary = $this->summaryOf(errors: ($original['errors'] ?? null));
		if ($summary === null) {
			return $data;
		}

		$rebuilt = $this->summaryOf(errors: ($data['errors'] ?? null));
		foreach (self::MESSAGE_MEMBERS as $member) {
			if (($original[$member] ?? null) === $summary) {
				$data[$member] = $rebuilt;
			}

			if (($original['errors'][$member] ?? null) === $summary) {
				$data['errors'][$member] = $rebuilt;
			}
		}

		return $data;
	}//end rebuilt()

	/**
	 * The summary a guard joins from its findings ("property: message." each, space-separated), or null.
	 *
	 * The findings are the errors member itself when it is a list, else its own
	 * `errors` list (a hook refusal). Null when there are none or one lacks a
	 * string property or message, so no other sentence is ever rebuilt.
	 *
	 * @param mixed $errors The errors member.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-finding-inside-errors-answers-in-the-callers-language-too-req-i18n-be-003
	 */
	private function summaryOf(mixed $errors): ?string {
		$findings = $this->findingsOf(errors: $errors);
		if ($findings === null) {
			return null;
		}

		return $this->joinedSentences(findings: $findings);
	}//end summaryOf()

	/**
	 * The findings list of an errors member: the member itself when it is a
	 * list, else its own `errors` list; null when there is no non-empty list.
	 *
	 * @param mixed $errors The errors member.
	 *
	 * @return list<mixed>|null
	 */
	private function findingsOf(mixed $errors): ?array {
		if (is_array($errors) === false) {
			return null;
		}

		$findings = $errors;
		if (array_is_list($errors) === false) {
			$findings = ($errors['errors'] ?? null);
		}

		if ($this->isFindingList(findings: $findings) === false) {
			return null;
		}

		return $findings;
	}//end findingsOf()

	/**
	 * Whether a value is a non-empty list.
	 *
	 * @param mixed $findings The value.
	 *
	 * @return bool
	 */
	private function isFindingList(mixed $findings): bool {
		return is_array($findings) === true && $findings !== [] && array_is_list($findings) === true;
	}//end isFindingList()

	/**
	 * The findings joined as "property: message." each, space-separated; null
	 * when one lacks a string property or message.
	 *
	 * @param list<mixed> $findings The findings.
	 *
	 * @return string|null
	 */
	private function joinedSentences(array $findings): ?string {
		$sentences = [];
		foreach ($findings as $finding) {
			if (is_string($finding['property'] ?? null) === false || is_string($finding['message'] ?? null) === false) {
				return null;
			}

			$sentences[] = $finding['property'] . ': ' . $finding['message'] . '.';
		}

		return implode(' ', $sentences);
	}//end joinedSentences()
}//end class
