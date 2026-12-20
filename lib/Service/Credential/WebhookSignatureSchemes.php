<?php

/**
 * WebhookSignatureSchemes — constant-time HMAC checks of inbound webhook deliveries.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use SensitiveParameter;

/**
 * The signature schemes {@see SystemOperationCredentials::verifyWebhookSignature()} checks:
 *
 *   - `github`: `X-Hub-Signature-256: sha256=<hex>`, HMAC-SHA256 of the raw body.
 *   - `jira`:   `X-Hub-Signature: sha256=<hex>`, HMAC-SHA256 of the raw body (Jira Cloud admin webhooks).
 *   - `tempo`:  `Tempo-Signature: <hex>`, HMAC-SHA256 of the raw body followed by the `Tempo-Timestamp` header.
 *
 * The stored secret is either the key itself or a JSON object. In a JSON object the
 * `webhookSecret` member is the key (a GitHub App connection document); for `tempo`,
 * which keeps one secret per subscription, every string member is a candidate key.
 *
 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-webhook-signature-is-verified-inside-openregister
 */
final class WebhookSignatureSchemes {
	/**
	 * GitHub's scheme.
	 *
	 * @var string
	 */
	public const GITHUB = 'github';

	/**
	 * Jira Cloud's scheme.
	 *
	 * @var string
	 */
	public const JIRA = 'jira';

	/**
	 * Tempo Cloud's scheme.
	 *
	 * @var string
	 */
	public const TEMPO = 'tempo';

	/**
	 * The member of a JSON secret document that holds the webhook key.
	 *
	 * @var string
	 */
	private const WEBHOOK_MEMBER = 'webhookSecret';

	/**
	 * Whether a scheme is one this class checks.
	 *
	 * @param string $scheme The scheme name.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-webhook-signature-is-verified-inside-openregister
	 */
	public function supports(string $scheme): bool {
		return in_array($scheme, [self::GITHUB, self::JIRA, self::TEMPO], true);
	}//end supports()

	/**
	 * Whether a delivery carries a valid signature under the stored secret.
	 *
	 * @param string                $scheme  One of the scheme constants.
	 * @param string                $secret  The stored secret: the key, or a JSON document holding it.
	 * @param string                $payload The raw request body.
	 * @param array<string, mixed>  $headers The request headers, by name in any case.
	 *
	 * @return bool True when one candidate key reproduces the signature.
	 *
	 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-webhook-signature-is-verified-inside-openregister
	 */
	public function verify(string $scheme, #[SensitiveParameter] string $secret, string $payload, array $headers): bool {
		[$signed, $signature] = self::signedAndSignature(scheme: $scheme, payload: $payload, headers: self::lowerCased(headers: $headers));
		if ($signature === '') {
			return false;
		}

		foreach ($this->keys(scheme: $scheme, secret: $secret) as $key) {
			if (hash_equals(hash_hmac('sha256', $signed, $key), $signature) === true) {
				return true;
			}
		}

		return false;
	}//end verify()

	/**
	 * The bytes a scheme signs and the signature the delivery carries; an empty signature refuses.
	 *
	 * @param string                $scheme  The scheme.
	 * @param string                $payload The raw request body.
	 * @param array<string, string> $headers The headers, by lower-cased name.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function signedAndSignature(string $scheme, string $payload, array $headers): array {
		if ($scheme === self::TEMPO) {
			$timestamp = ($headers['tempo-timestamp'] ?? '');
			if ($timestamp === '') {
				return ['', ''];
			}

			return [$payload . $timestamp, strtolower($headers['tempo-signature'] ?? '')];
		}

		$name = 'x-hub-signature';
		if ($scheme === self::GITHUB) {
			$name = 'x-hub-signature-256';
		}

		return [$payload, self::sha256Digest(header: ($headers[$name] ?? ''))];
	}//end signedAndSignature()

	/**
	 * The candidate keys in a stored secret, empty ones left out.
	 *
	 * @param string $scheme The scheme.
	 * @param string $secret The stored secret.
	 *
	 * @return list<string>
	 */
	private function keys(string $scheme, #[SensitiveParameter] string $secret): array {
		$decoded = json_decode($secret, true);
		if (is_array($decoded) === false) {
			return array_values(array_filter([$secret], static fn (string $key): bool => $key !== ''));
		}

		if (is_string($decoded[self::WEBHOOK_MEMBER] ?? null) === true) {
			$decoded = [$decoded[self::WEBHOOK_MEMBER]];
		} elseif ($scheme !== self::TEMPO) {
			return [];
		}

		return array_values(array_filter($decoded, static fn (mixed $key): bool => is_string($key) === true && $key !== ''));
	}//end keys()

	/**
	 * The hex digest of a `sha256=<hex>` header, lower-cased; empty for any other shape.
	 *
	 * @param string $header The header value.
	 *
	 * @return string
	 */
	private static function sha256Digest(string $header): string {
		$parts = explode('=', $header, 2);
		if (count($parts) !== 2 || strtolower($parts[0]) !== 'sha256') {
			return '';
		}

		return strtolower($parts[1]);
	}//end sha256Digest()

	/**
	 * The headers keyed by lower-cased name, each as one trimmed string.
	 *
	 * @param array<string, mixed> $headers The request headers.
	 *
	 * @return array<string, string>
	 */
	private static function lowerCased(array $headers): array {
		$lowered = [];
		foreach ($headers as $name => $value) {
			if (is_array($value) === true) {
				$value = reset($value);
			}

			if (is_scalar($value) === true) {
				$lowered[strtolower((string)$name)] = trim((string)$value);
			}
		}

		return $lowered;
	}//end lowerCased()
}//end class
