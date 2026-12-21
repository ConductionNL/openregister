<?php

/**
 * HmacSignature — one claimed HMAC over a message, checked against a stored secret in constant time.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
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

namespace OCA\OpenRegister\Service\Credential;

use SensitiveParameter;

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
	 * @param string $algorithm      One of {@see ALGORITHMS}.
	 * @param string $encoding       One of {@see ENCODINGS}.
	 * @param string $message        The exact bytes that were signed.
	 * @param string $given          The signature the caller claims, encoded, without any prefix.
	 * @param string $secretSelector How the key is picked out of the stored secret.
	 */
	public function __construct(
		public readonly string $algorithm,
		public readonly string $encoding,
		public readonly string $message,
		public readonly string $given,
		public readonly string $secretSelector = self::SELECT_PLAIN,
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

	/**
	 * Whether the claimed signature is the HMAC of the message under a key the selector picks.
	 *
	 * @param string $stored The stored secret; never logged or returned.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	public function matches(#[SensitiveParameter] string $stored): bool {
		$given = $this->decodedGiven();
		if ($given === null || in_array($this->algorithm, self::ALGORITHMS, true) === false) {
			return false;
		}

		$matched = false;
		foreach ($this->keysOf(stored: $stored) as $key) {
			$matched = hash_equals(hash_hmac($this->algorithm, $this->message, $key, true), $given) || $matched;
		}

		return $matched;
	}//end matches()

	/**
	 * The claimed signature as raw bytes, or null when it is empty or not validly encoded.
	 *
	 * @return string|null
	 */
	private function decodedGiven(): ?string {
		$given = trim($this->given);
		if ($given === '') {
			return null;
		}

		$decoded = match ($this->encoding) {
			'hex' => self::fromHex(value: $given),
			'base64' => base64_decode($given, true),
			default => false,
		};
		if ($decoded === false || $decoded === '') {
			return null;
		}

		return $decoded;
	}//end decodedGiven()

	/**
	 * Hex to bytes, false when the value is not hex.
	 *
	 * @param string $value The hex value, either case.
	 *
	 * @return string|false
	 */
	private static function fromHex(string $value): string|false {
		if (strlen($value) % 2 !== 0 || ctype_xdigit($value) === false) {
			return false;
		}

		return hex2bin($value);
	}//end fromHex()

	/**
	 * The keys the selector picks out of the stored secret; empty when it picks none.
	 *
	 * @param string $stored The stored secret.
	 *
	 * @return list<string>
	 */
	private function keysOf(#[SensitiveParameter] string $stored): array {
		if ($this->secretSelector === self::SELECT_PLAIN) {
			return array_values(array_filter([$stored], static fn (string $key): bool => $key !== ''));
		}

		$document = json_decode($stored, true);
		if (is_array($document) === false) {
			return [];
		}

		$candidates = [];
		if ($this->secretSelector === self::SELECT_ANY_JSON_VALUE) {
			$candidates = array_values($document);
		} elseif (self::isKnownSelector(selector: $this->secretSelector) === true) {
			$candidates = [($document[trim(substr($this->secretSelector, strlen(self::SELECT_JSON_MEMBER)))] ?? null)];
		}

		return array_values(array_filter($candidates, static fn (mixed $key): bool => is_string($key) === true && $key !== ''));
	}//end keysOf()
}//end class
