<?php

/**
 * MatchedErrorTemplate — an error message template and the values read from a message built from it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware;

/**
 * A template with its `%s` values, as {@see ErrorMessageTranslationMiddleware}
 * matched them, and whether each value sits between quotes in the template
 * (a quoted value is a name, kept as it is; an unquoted one may be a location).
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */
final class MatchedErrorTemplate {

	/**
	 * Build a match.
	 *
	 * @param string       $template The template the values were taken from.
	 * @param list<string> $values   The values, in order of their `%s`.
	 */
	public function __construct(
		public readonly string $template,
		public readonly array $values,
	) {
	}//end __construct()

	/**
	 * Whether the value at an index stands right after a quote in the template.
	 *
	 * @param int $index The value's index.
	 *
	 * @return bool True when the `%s` at that index follows `'` or `"`.
	 *
	 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
	 */
	public function isQuoted(int $index): bool {
		$before = substr(explode('%s', $this->template)[$index], -1);

		return $before === "'" || $before === '"';
	}//end isQuoted()
}//end class
