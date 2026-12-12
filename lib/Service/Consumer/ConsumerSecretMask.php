<?php

/**
 * Masks a consumer's secrets in what the API returns, and keeps them on save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Consumer;

use OCA\OpenRegister\Db\Consumer;
use OCA\OpenRegister\Db\Support\SecretAtRest;

/**
 * A consumer's secret is shown once, on create; every other response carries the mask.
 *
 * A save that sends the mask back means "unchanged": the stored secret is kept.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class ConsumerSecretMask {
	/**
	 * What a stored secret reads as in a response.
	 *
	 * @var string
	 */
	public const MASK = '********';

	/**
	 * Algorithm prefixes whose `publicKey` is a public key, not a shared secret.
	 *
	 * @var array<int, string>
	 */
	private const ASYMMETRIC_PREFIXES = ['RS', 'PS', 'ES'];

	/**
	 * The consumer as the API returns it, with its secret values masked.
	 *
	 * @param Consumer $consumer The consumer.
	 *
	 * @return array<string, mixed> The serialized consumer.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public static function masked(Consumer $consumer): array {
		$serialized = $consumer->jsonSerialize();
		$configuration = ($serialized['authorizationConfiguration'] ?? null);
		if (is_array($configuration) === false) {
			return $serialized;
		}

		foreach (self::secretKeys(configuration: $configuration) as $key) {
			if (is_string($configuration[$key] ?? null) === true && $configuration[$key] !== '') {
				$configuration[$key] = self::MASK;
			}
		}

		$serialized['authorizationConfiguration'] = $configuration;
		return $serialized;
	}//end masked()

	/**
	 * Whether a submitted configuration carries the mask for any secret value.
	 *
	 * @param array<string, mixed> $configuration The submitted configuration.
	 *
	 * @return bool True when a stored secret must be put back before saving.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public static function carriesMask(array $configuration): bool {
		foreach (SecretAtRest::CONSUMER_SECRET_KEYS as $key) {
			if (($configuration[$key] ?? null) === self::MASK) {
				return true;
			}
		}

		return false;
	}//end carriesMask()

	/**
	 * The submitted configuration with every masked secret replaced by the stored one.
	 *
	 * A masked key the stored configuration does not hold is dropped, so the
	 * mask itself is never saved as a secret.
	 *
	 * @param array<string, mixed> $submitted The submitted configuration.
	 * @param array<string, mixed> $stored    The stored configuration.
	 *
	 * @return array<string, mixed> The configuration to save.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public static function restored(array $submitted, array $stored): array {
		foreach (SecretAtRest::CONSUMER_SECRET_KEYS as $key) {
			if (($submitted[$key] ?? null) !== self::MASK) {
				continue;
			}

			if (array_key_exists($key, $stored) === true) {
				$submitted[$key] = $stored[$key];
				continue;
			}

			unset($submitted[$key]);
		}

		return $submitted;
	}//end restored()

	/**
	 * The configuration keys that hold a secret for this configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return array<int, string> The keys.
	 */
	private static function secretKeys(array $configuration): array {
		$algorithm = strtoupper((string)($configuration['algorithm'] ?? ''));
		if (in_array(substr($algorithm, 0, 2), self::ASYMMETRIC_PREFIXES, true) === false) {
			return SecretAtRest::CONSUMER_SECRET_KEYS;
		}

		return array_values(array_diff(SecretAtRest::CONSUMER_SECRET_KEYS, ['publicKey']));
	}//end secretKeys()
}//end class
