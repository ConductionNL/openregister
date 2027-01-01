<?php

/**
 * SubjectTextMatch — whether a text value holds a data subject.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Subject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Subject;

/**
 * The lower-cased subject and whether it must stand as a whole word.
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-data-subject-request-also-finds-the-subject-in-drafts
 */
final class SubjectTextMatch {

	/**
	 * Constructor.
	 *
	 * @param string $subject   The lower-cased subject.
	 * @param bool   $wholeWord Whether the subject must stand as a whole word.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The match mode, carried as a value.
	 */
	public function __construct(
		public readonly string $subject,
		public readonly bool $wholeWord,
	) {
	}//end __construct()

	/**
	 * Whether a text value holds the subject.
	 *
	 * A whole word is the subject with no letter or digit right before or after
	 * it, so `jan` does not match `Janssen` but `jan@example.nl` matches the
	 * address in `Bel jan@example.nl terug`.
	 *
	 * @param string $value The text value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#requirement-a-data-subject-request-also-finds-the-subject-in-drafts
	 */
	public function holds(string $value): bool {
		$lower = mb_strtolower($value);
		if (str_contains($lower, $this->subject) === false) {
			return false;
		}

		if ($this->wholeWord === false) {
			return true;
		}

		return preg_match('/(?<![\p{L}\p{N}])' . preg_quote($this->subject, '/') . '(?![\p{L}\p{N}])/u', $lower) === 1;
	}//end holds()
}//end class
