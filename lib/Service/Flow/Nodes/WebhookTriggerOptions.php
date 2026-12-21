<?php

/**
 * OpenRegister WebhookTriggerOptions
 *
 * Reads a webhook trigger's object-valued options: the delivery-id rule and the GET challenge.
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
 * Static readers over a webhook trigger's config, shared by the node's validation and the controller.
 *
 * - `deliveryId`: `{"header": "X-Request-Id"}` or `{"bodyPath": "event.id"}`; absent reads the
 *   `X-Delivery-Id` header.
 * - `challenge`: `{"queryParam": "challenge", "pattern": "[A-Za-z0-9]{1,64}"}`; a GET carrying that
 *   query parameter, whole-matching the pattern, is answered with the value as plain text.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
 */
final class WebhookTriggerOptions {

	/**
	 * The config key of the delivery-id rule.
	 */
	public const DELIVERY_ID = 'deliveryId';

	/**
	 * The config key of the GET challenge.
	 */
	public const CHALLENGE = 'challenge';

	/**
	 * The header read for the delivery id when the trigger declares no rule.
	 */
	public const DEFAULT_DELIVERY_HEADER = 'X-Delivery-Id';

	/**
	 * The pattern a challenge value must match when the trigger declares none.
	 */
	public const DEFAULT_CHALLENGE_PATTERN = '[A-Za-z0-9._~-]{1,256}';

	/**
	 * The longest challenge value ever echoed.
	 */
	public const MAX_CHALLENGE = 512;

	/**
	 * An object-valued option: an array, or a JSON object written in the form; null when absent.
	 *
	 * @param array<string, mixed> $config The node's config.
	 * @param string               $key    The option.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws InvalidArgumentException When the option is present but not an object.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
	 */
	public static function objectOf(array $config, string $key): ?array {
		$value = self::decoded(value: ($config[$key] ?? null));
		if ($value === null) {
			return null;
		}

		if (is_array($value) === false || ($value !== [] && array_is_list($value) === true)) {
			throw new InvalidArgumentException(sprintf('The webhook trigger\'s "%s" must be a JSON object.', $key));
		}

		return $value;
	}//end objectOf()

	/**
	 * An option as given, a JSON string decoded; null when absent or blank, false when the JSON is malformed.
	 *
	 * @param mixed $value The option.
	 *
	 * @return mixed
	 */
	private static function decoded(mixed $value): mixed {
		if (is_string($value) === false) {
			return $value;
		}

		if (trim($value) === '') {
			return null;
		}

		return (json_decode($value, true) ?? false);
	}//end decoded()

	/**
	 * Refuse a delivery-id rule or challenge that could never work.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When either is malformed.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
	 */
	public static function check(array $config): void {
		$rule = self::objectOf(config: $config, key: self::DELIVERY_ID);
		if ($rule !== null && (self::textOf(values: $rule, key: 'header') === '') === (self::textOf(values: $rule, key: 'bodyPath') === '')) {
			throw new InvalidArgumentException('The webhook trigger\'s "deliveryId" names exactly one of "header" or "bodyPath".');
		}

		self::checkChallenge(challenge: self::objectOf(config: $config, key: self::CHALLENGE));
	}//end check()

	/**
	 * Refuse a challenge without a query parameter or with a pattern that does not compile.
	 *
	 * @param array<string, mixed>|null $challenge The challenge option, null when absent.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is malformed.
	 */
	private static function checkChallenge(?array $challenge): void {
		if ($challenge !== null && self::textOf(values: $challenge, key: 'queryParam') === '') {
			throw new InvalidArgumentException('The webhook trigger\'s "challenge" must name its "queryParam".');
		}

		if ($challenge !== null && self::wholeMatch(pattern: self::patternOf(challenge: $challenge), value: '') === false) {
			throw new InvalidArgumentException('The webhook trigger\'s "challenge.pattern" is not a valid regular expression.');
		}
	}//end checkChallenge()

	/**
	 * The delivery id of a call: from the declared header or body path, else from `X-Delivery-Id`.
	 *
	 * @param array<string, mixed>                                $config The node's config.
	 * @param array{headers: array<string, string>, body: mixed} $call   The request headers (names lower-cased) and parsed body.
	 *
	 * @return string The id, empty when the call carries none.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
	 */
	public static function deliveryIdOf(array $config, array $call): string {
		$rule = (self::objectOf(config: $config, key: self::DELIVERY_ID) ?? []);
		$path = self::textOf(values: $rule, key: 'bodyPath');
		if ($path !== '') {
			return self::scalarAt(body: $call['body'], path: $path);
		}

		$header = self::textOf(values: $rule, key: 'header');
		if ($header === '') {
			$header = self::DEFAULT_DELIVERY_HEADER;
		}

		return trim((string)($call['headers'][strtolower($header)] ?? ''));
	}//end deliveryIdOf()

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
	public static function challengeAnswer(array $config, array $query): ?string {
		$challenge = self::objectOf(config: $config, key: self::CHALLENGE);
		if ($challenge === null) {
			return null;
		}

		$value = self::queryValue(challenge: $challenge, query: $query);
		if ($value === null || self::wholeMatch(pattern: self::patternOf(challenge: $challenge), value: $value) !== 1) {
			return null;
		}

		return $value;
	}//end challengeAnswer()

	/**
	 * The challenge's query parameter: a non-empty string of at most MAX_CHALLENGE bytes, else null.
	 *
	 * @param array<string, mixed> $challenge The challenge option.
	 * @param array<string, mixed> $query     The call's query parameters.
	 *
	 * @return string|null
	 */
	private static function queryValue(array $challenge, array $query): ?string {
		$value = ($query[self::textOf(values: $challenge, key: 'queryParam')] ?? null);
		if (is_string($value) === false || $value === '' || strlen($value) > self::MAX_CHALLENGE) {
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
		$pattern = self::textOf(values: $challenge, key: 'pattern');
		if ($pattern === '') {
			return self::DEFAULT_CHALLENGE_PATTERN;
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

	/**
	 * A trimmed string member, empty when absent or not a string.
	 *
	 * @param array<string, mixed> $values The object.
	 * @param string               $key    The member.
	 *
	 * @return string
	 */
	private static function textOf(array $values, string $key): string {
		$value = ($values[$key] ?? null);
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end textOf()

	/**
	 * The scalar at a dot path in the body, as text; empty when absent or not scalar.
	 *
	 * @param mixed  $body The parsed body.
	 * @param string $path The dot path.
	 *
	 * @return string
	 */
	private static function scalarAt(mixed $body, string $path): string {
		$value = $body;
		foreach (explode('.', $path) as $segment) {
			if (is_array($value) === false || array_key_exists($segment, $value) === false) {
				return '';
			}

			$value = $value[$segment];
		}

		return self::idText(value: $value);
	}//end scalarAt()

	/**
	 * A string or number as trimmed text; empty for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function idText(mixed $value): string {
		if (is_string($value) === false && is_int($value) === false && is_float($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end idText()
}//end class
