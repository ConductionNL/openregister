<?php

/**
 * HmacSignature — one claimed HMAC over a message, as the broker's HMAC check receives it.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The algorithm, encoding, signed message and claimed signature of one HMAC check, and
 * how the key is picked out of the stored secret.
 *
 * Secret selectors:
 * - `plain`: the stored secret is the key;
 * - `jsonMember:<name>`: the stored secret is a JSON object and its string member `<name>` is the key;
 * - `anyJsonValue`: the stored secret is a JSON object of keys, and any one of its string values may match.
 *
 * Anything unknown or malformed matches nothing.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */
final class HmacSignature {

	/**
	 * The hash algorithms a check may name.
	 */
	public const ALGORITHMS = ['sha1', 'sha256', 'sha384', 'sha512'];

	/**
	 * The encodings a claimed signature may come in.
	 */
	public const ENCODINGS = ['hex', 'base64'];

	/**
	 * The selector that uses the stored secret as is.
	 */
	public const SELECT_PLAIN = 'plain';

	/**
	 * The selector prefix that picks one member of a stored JSON object.
	 */
	public const SELECT_JSON_MEMBER = 'jsonMember:';

	/**
	 * The selector that tries every string value of a stored JSON object.
	 */
	public const SELECT_ANY_JSON_VALUE = 'anyJsonValue';

	/**
	 * Constructor.
	 *
	 * @param HmacScheme $scheme  The algorithm, encoding and secret selector.
	 * @param string     $message The exact bytes that were signed.
	 * @param string     $given   The signature the caller claims, encoded, without any prefix.
	 */
	public function __construct(
		public readonly HmacScheme $scheme,
		public readonly string $message,
		public readonly string $given,
	) {
	}//end __construct()

	/**
	 * Whether a selector is one this class knows.
	 *
	 * @param string $selector The selector.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	public static function isKnownSelector(string $selector): bool {
		if ($selector === self::SELECT_PLAIN || $selector === self::SELECT_ANY_JSON_VALUE) {
			return true;
		}

		return str_starts_with($selector, self::SELECT_JSON_MEMBER) === true
			&& trim(substr($selector, strlen(self::SELECT_JSON_MEMBER))) !== '';
	}//end isKnownSelector()
}//end class
