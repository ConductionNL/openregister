<?php

/**
 * OpenRegister trust configuration change
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Settings\SettingsAuditTrail;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What a trust-configuration update changes, its record in the log and on the audit trail,
 * and whether a key it trusts is a publisher key.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class TrustConfigChange {
	/**
	 * The app name a trust-configuration change carries on the audit trail.
	 */
	private const AUDIT_APP = 'openregister.federated-config';

	/**
	 * Build the recorder.
	 *
	 * @param SettingsAuditTrail|null $auditTrail Puts a trust-configuration change on the audit trail, when wired.
	 * @param LoggerInterface         $logger     The log a change and a failed audit go to.
	 */
	public function __construct(
		private readonly ?SettingsAuditTrail $auditTrail,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Put a trust-configuration change in the log and on the audit trail.
	 *
	 * Trusted keys, the source allowlist and the unverified-bundle allowance
	 * decide whose bundles this instance installs, so who changed them, from
	 * what to what, has to be on record. The values are public keys, sources,
	 * group ids and a flag; no secret is stored here.
	 *
	 * @param array<string, string> $before The trust configuration before the write.
	 * @param array<string, string> $after  The trust configuration after it.
	 * @param string                $actor  Who changed it, for the log line.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function record(array $before, array $after, string $actor): void {
		$changes = $this->changes(before: $before, after: $after);
		if ($changes === []) {
			return;
		}

		$this->logger->info(
			'[FederatedConfig] Trust configuration changed',
			['actor' => $actor, 'changes' => $changes]
		);
		$this->audit(before: $before, after: $after);
	}//end record()

	/**
	 * Whether a value is a publisher key BundleSigner can verify with: base64 of an Ed25519 public key.
	 *
	 * A value that is not one can never match a bundle's key, yet a non-empty trusted-keys list
	 * switches signature enforcement on, so a typo would refuse every bundle; and a comma would
	 * store it as two keys. Neither is a trust decision anyone made, so it is refused up front.
	 *
	 * @param string $key The trimmed `trustKey` the caller sent.
	 *
	 * @return boolean Whether it is a base64 Ed25519 public key.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function isPublisherKey(string $key): bool {
		$raw = base64_decode($key, true);
		return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && base64_encode($raw) === $key;
	}//end isPublisherKey()

	/**
	 * The fields whose value differs between two trust configurations, with both values.
	 *
	 * @param array<string, string> $before The trust configuration before the write.
	 * @param array<string, string> $after  The trust configuration after it.
	 *
	 * @return array<string, array{old: string|null, new: string|null}>
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function changes(array $before, array $after): array {
		$changes = [];
		foreach (array_keys($before + $after) as $field) {
			$old = ($before[$field] ?? null);
			$new = ($after[$field] ?? null);
			if ($old !== $new) {
				$changes[$field] = ['old' => $old, 'new' => $new];
			}
		}

		return $changes;
	}//end changes()

	/**
	 * Put a trust change on the audit trail. The value is stored by now: a missing
	 * audit row is logged, never turned into a reported failure of a change that happened.
	 *
	 * @param array<string, string> $before The trust configuration before the write.
	 * @param array<string, string> $after  The trust configuration after it.
	 *
	 * @return void
	 */
	private function audit(array $before, array $after): void {
		try {
			$this->auditTrail?->auditor->recordUpdate(app: self::AUDIT_APP, before: $before, after: $after);
		} catch (Throwable $e) {
			$this->logger->error('[FederatedConfig] Could not record a trust change on the audit trail: ' . $e->getMessage());
		}
	}//end audit()
}//end class
