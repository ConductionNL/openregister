<?php

/**
 * WebhookSignatures — compares a delivery's signature header with the HMAC of its body.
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use SensitiveParameter;

/**
 * HMAC-SHA256 signature checks for the GitHub, Jira and Tempo webhook schemes, in constant time.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
 */
final class WebhookSignatures {
	/**
	 * Whether the delivery's signature matches the HMAC of its body under the secret.
	 *
	 * @param WebhookDelivery $delivery The delivery.
	 * @param string          $secret   The stored secret; never logged or returned.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-system-operation-resolves-an-inject-only-credential-as-its-owner
	 */
	public function matches(WebhookDelivery $delivery, #[SensitiveParameter] string $secret): bool {
		$signed = $this->signedPart(delivery: $delivery);
		$given  = $this->givenSignature(delivery: $delivery, signed: $signed);
		if ($given === '') {
			return false;
		}

		$message = $delivery->payload . (string)($signed['suffix'] ?? '');
		foreach ($this->secretsOf(delivery: $delivery, secret: $secret) as $candidate) {
			if (hash_equals(hash_hmac('sha256', $message, $candidate), $given) === true) {
				return true;
			}
		}

		return false;
	}//end matches()

	/**
	 * Where the scheme carries its signature, and what it signs after the body; null when unusable.
	 *
	 * @param WebhookDelivery $delivery The delivery.
	 *
	 * @return array{header: string, prefix: string, suffix: string}|null
	 */
	private function signedPart(WebhookDelivery $delivery): ?array {
		$signed = match ($delivery->scheme) {
			WebhookDelivery::SCHEME_GITHUB => ['header' => 'x-hub-signature-256', 'prefix' => 'sha256=', 'suffix' => ''],
			WebhookDelivery::SCHEME_JIRA => ['header' => 'x-hub-signature', 'prefix' => 'sha256=', 'suffix' => ''],
			WebhookDelivery::SCHEME_TEMPO => ['header' => 'tempo-signature', 'prefix' => '', 'suffix' => $delivery->header(name: 'tempo-timestamp')],
			default => null,
		};
		if ($delivery->scheme === WebhookDelivery::SCHEME_TEMPO && $signed['suffix'] === '') {
			return null;
		}

		return $signed;
	}//end signedPart()

	/**
	 * The hex signature the delivery claims, without its prefix; empty when missing or malformed.
	 *
	 * @param WebhookDelivery                                            $delivery The delivery.
	 * @param array{header: string, prefix: string, suffix: string}|null $signed   The scheme's signed part.
	 *
	 * @return string
	 */
	private function givenSignature(WebhookDelivery $delivery, ?array $signed): string {
		if ($signed === null) {
			return '';
		}

		$given = strtolower($delivery->header(name: $signed['header']));
		if ($given === '' || str_starts_with($given, $signed['prefix']) === false) {
			return '';
		}

		return substr($given, strlen($signed['prefix']));
	}//end givenSignature()

	/**
	 * The secrets to try: the one stored; the `webhookSecret` member of a JSON document (a GitHub App
	 * connection); or for Tempo every value of a JSON object of shared secrets.
	 *
	 * @param WebhookDelivery $delivery The delivery (its scheme decides).
	 * @param string          $secret   The stored secret.
	 *
	 * @return list<string>
	 */
	private function secretsOf(WebhookDelivery $delivery, #[SensitiveParameter] string $secret): array {
		$document = json_decode($secret, true);
		$decoded  = [$secret];
		if (is_array($document) === true && is_string($document['webhookSecret'] ?? null) === true) {
			$decoded = [$document['webhookSecret']];
		} elseif ($delivery->scheme === WebhookDelivery::SCHEME_TEMPO && is_array($document) === true) {
			$decoded = $document;
		}

		return array_values(array_filter($decoded, static fn (mixed $value): bool => is_string($value) === true && $value !== ''));
	}//end secretsOf()
}//end class
