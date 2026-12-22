<?php

/**
 * OpenRegister WebhookTriggerOptions
 *
 * Reads a webhook trigger's object-valued options and its delivery-id rule.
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

		WebhookChallenge::check(challenge: self::objectOf(config: $config, key: self::CHALLENGE));
	}//end check()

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
	 * A trimmed string member, empty when absent or not a string.
	 *
	 * @param array<string, mixed> $values The object.
	 * @param string               $key    The member.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-answers-a-get-challenge-and-reads-its-delivery-id-where-the-caller-puts-it
	 */
	public static function textOf(array $values, string $key): string {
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
