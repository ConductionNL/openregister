<?php

/**
 * HmacSecretMatch — checks a claimed HMAC against a stored secret in constant time.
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

use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;
use SensitiveParameter;

/**
 * Whether a claimed signature is the HMAC of its message under a key the selector picks out
 * of the stored secret. Only the credential broker holds the stored secret, so the check
 * lives beside it, not in the contract other areas build the signature with.
 *
 * Every candidate key is compared, so the time taken does not show which key matched.
 * An empty or badly encoded signature, an unknown algorithm or a selector that picks no
 * key matches nothing.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */
final class HmacSecretMatch {

	/**
	 * Whether the claimed signature is the HMAC of the message under a key the selector picks.
	 *
	 * @param HmacSignature $signature The scheme, signed message and claimed signature.
	 * @param string        $stored    The stored secret; never logged or returned.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	public function matches(HmacSignature $signature, #[SensitiveParameter] string $stored): bool {
		$given = $this->decodedGiven(signature: $signature);
		$algorithm = $signature->scheme->algorithm;
		if ($given === null || in_array($algorithm, HmacSignature::ALGORITHMS, true) === false) {
			return false;
		}

		$matched = false;
		foreach ($this->keysOf(selector: $signature->scheme->secretSelector, stored: $stored) as $key) {
			$matched = hash_equals(hash_hmac($algorithm, $signature->message, $key, true), $given) || $matched;
		}

		return $matched;
	}//end matches()

	/**
	 * The claimed signature as raw bytes, or null when it is empty or not validly encoded.
	 *
	 * @param HmacSignature $signature The signature whose claimed value is decoded.
	 *
	 * @return string|null
	 */
	private function decodedGiven(HmacSignature $signature): ?string {
		$given = trim($signature->given);
		if ($given === '') {
			return null;
		}

		$decoded = match ($signature->scheme->encoding) {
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
	 * @param string $selector The secret selector of the signature's scheme.
	 * @param string $stored   The stored secret.
	 *
	 * @return list<string>
	 */
	private function keysOf(string $selector, #[SensitiveParameter] string $stored): array {
		if ($selector === HmacSignature::SELECT_PLAIN) {
			return array_values(array_filter([$stored], static fn (string $key): bool => $key !== ''));
		}

		$document = json_decode($stored, true);
		if (is_array($document) === false) {
			return [];
		}

		$candidates = [];
		if ($selector === HmacSignature::SELECT_ANY_JSON_VALUE) {
			$candidates = array_values($document);
		} elseif (HmacSignature::isKnownSelector(selector: $selector) === true) {
			$candidates = [($document[trim(substr($selector, strlen(HmacSignature::SELECT_JSON_MEMBER)))] ?? null)];
		}

		return array_values(array_filter($candidates, static fn (mixed $key): bool => is_string($key) === true && $key !== ''));
	}//end keysOf()
}//end class
