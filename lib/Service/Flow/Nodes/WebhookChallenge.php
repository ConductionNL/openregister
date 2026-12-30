<?php

/**
 * OpenRegister WebhookChallenge
 *
 * The GET challenge a webhook trigger may declare.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use InvalidArgumentException;

/**
 * `challenge: {"queryParam": "challenge", "pattern": "[A-Za-z0-9]{1,64}"}`: a GET carrying that query
 * parameter, whole-matching the pattern, is answered with the value as plain text.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
 */
final class WebhookChallenge {

	/**
	 * The pattern a challenge value must match when the trigger declares none.
	 */
	public const DEFAULT_PATTERN = '[A-Za-z0-9._~-]{1,256}';

	/**
	 * The longest challenge value ever echoed.
	 */
	public const MAX_LENGTH = 512;

	/**
	 * Refuse a challenge without a query parameter or with a pattern that does not compile.
	 *
	 * @param array<string, mixed>|null $challenge The challenge option, null when absent.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is malformed.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
	 */
	public static function check(array|null $challenge): void {
		if ($challenge !== null && WebhookTriggerOptions::textOf(values: $challenge, key: 'queryParam') === '') {
			throw new InvalidArgumentException('The webhook trigger\'s "challenge" must name its "queryParam".');
		}

		if ($challenge !== null && self::wholeMatch(pattern: self::patternOf(challenge: $challenge), value: '') === false) {
			throw new InvalidArgumentException('The webhook trigger\'s "challenge.pattern" is not a valid regular expression.');
		}
	}//end check()

	/**
	 * The answer to a GET challenge, or null when the trigger declares none or the value does not match.
	 *
	 * @param array<string, mixed> $config The node's config.
	 * @param array<string, mixed> $query  The call's query parameters.
	 *
	 * @return string|null The value to echo.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
	 */
	public static function answer(array $config, array $query): ?string {
		$challenge = WebhookTriggerOptions::objectOf(config: $config, key: WebhookTriggerOptions::CHALLENGE);
		if ($challenge === null) {
			return null;
		}

		$value = self::queryValue(challenge: $challenge, query: $query);
		if ($value === null || self::wholeMatch(pattern: self::patternOf(challenge: $challenge), value: $value) !== 1) {
			return null;
		}

		return $value;
	}//end answer()

	/**
	 * The challenge's query parameter: a non-empty string of at most MAX_LENGTH bytes, else null.
	 *
	 * @param array<string, mixed> $challenge The challenge option.
	 * @param array<string, mixed> $query     The call's query parameters.
	 *
	 * @return string|null
	 */
	private static function queryValue(array $challenge, array $query): ?string {
		$value = ($query[WebhookTriggerOptions::textOf(values: $challenge, key: 'queryParam')] ?? null);
		if (is_string($value) === false || $value === '' || strlen($value) > self::MAX_LENGTH) {
			return null;
		}

		return $value;
	}//end queryValue()

	/**
	 * The challenge's pattern, the default when it declares none.
	 *
	 * @param array<string, mixed> $challenge The challenge option.
	 *
	 * @return string
	 */
	private static function patternOf(array $challenge): string {
		$pattern = WebhookTriggerOptions::textOf(values: $challenge, key: 'pattern');
		if ($pattern === '') {
			return self::DEFAULT_PATTERN;
		}

		return $pattern;
	}//end patternOf()

	/**
	 * Whether a pattern matches the whole value: 1, 0, or false for a pattern that does not compile.
	 *
	 * @param string $pattern The pattern, without delimiters or anchors.
	 * @param string $value   The value.
	 *
	 * @return int|false
	 */
	private static function wholeMatch(string $pattern, string $value): int|false {
		set_error_handler(static fn (): bool => true);
		try {
			return preg_match('#^(?:' . str_replace('#', '\\#', $pattern) . ')$#D', $value);
		} finally {
			restore_error_handler();
		}
	}//end wholeMatch()
}//end class
