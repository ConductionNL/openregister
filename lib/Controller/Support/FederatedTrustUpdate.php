<?php

/**
 * One change to the federation trust configuration, as an administrator's request asks for it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * Writes a trusted publisher key or one trust field, then logs and audits what changed.
 *
 * The administrator check stays with the controller: this class is only reached
 * after it passed.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedTrustUpdate {

	/**
	 * The app name a trust-configuration change carries on the audit trail.
	 */
	private const AUDIT_APP = 'openregister.federated-config';

	/**
	 * Constructor.
	 *
	 * @param FederatedConfigControllerServices $services The controller's collaborators.
	 * @param IRequest                          $request  The trust update request.
	 */
	public function __construct(
		private readonly FederatedConfigControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Write the requested trust change: a publisher key when `trustKey` is set, else one field.
	 *
	 * @return JSONResponse|null The 400 when the request names nothing or the value is refused, else null.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function apply(): ?JSONResponse {
		$trustKey = trim((string)$this->request->getParam('trustKey', ''));
		if ($trustKey !== '') {
			if (self::isPublisherKey(key: $trustKey) === false) {
				return new JSONResponse(['error' => 'Invalid key'], Http::STATUS_BAD_REQUEST);
			}

			$this->services->service->trustPublisherKey(publicKey: $trustKey);
			return null;
		}

		return $this->applyTrustField();
	}//end apply()

	/**
	 * Write the one trust field the request names.
	 *
	 * @return JSONResponse|null The 400 when no field is named or the value is refused, else null.
	 */
	private function applyTrustField(): ?JSONResponse {
		$field = trim((string)$this->request->getParam('field', ''));
		if ($field === '') {
			return new JSONResponse(['error' => 'A trust update needs a field or a trustKey.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$this->services->service->setTrustValue(field: $field, value: (string)$this->request->getParam('value', ''));
		} catch (Throwable $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end applyTrustField()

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
	 */
	private static function isPublisherKey(string $key): bool {
		$raw = base64_decode($key, true);
		return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && base64_encode($raw) === $key;
	}//end isPublisherKey()

	/**
	 * Put a trust-configuration change in the log and on the audit trail.
	 *
	 * Trusted keys, the source allowlist and the unverified-bundle allowance
	 * decide whose bundles this instance installs, so who changed them, from
	 * what to what, has to be on record. The values are public keys, sources,
	 * group ids and a flag; no secret is stored here.
	 *
	 * @param array<string, string> $before The trust configuration before the write.
	 * @param string                $actor  The uid of the administrator who made it, for the log.
	 *
	 * @return array<string, string> The trust configuration after it.
	 *
	 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
	 */
	public function record(array $before, string $actor): array {
		$after   = $this->services->service->getTrustConfig();
		$changes = self::trustChanges(before: $before, after: $after);
		if ($changes === []) {
			return $after;
		}

		$this->services->session->logger->info(
			'[FederatedConfig] Trust configuration changed',
			['actor' => $actor, 'changes' => $changes]
		);
		$this->auditTrustChange(before: $before, after: $after);

		return $after;
	}//end record()

	/**
	 * The fields whose value differs between two trust configurations, with both values.
	 *
	 * @param array<string, string> $before The trust configuration before the write.
	 * @param array<string, string> $after  The trust configuration after it.
	 *
	 * @return array<string, array{old: string|null, new: string|null}>
	 */
	private static function trustChanges(array $before, array $after): array {
		$changes = [];
		foreach (array_keys($before + $after) as $field) {
			$old = ($before[$field] ?? null);
			$new = ($after[$field] ?? null);
			if ($old !== $new) {
				$changes[$field] = ['old' => $old, 'new' => $new];
			}
		}

		return $changes;
	}//end trustChanges()

	/**
	 * Put a trust change on the audit trail. The value is stored by now: a missing
	 * audit row is logged, never turned into a reported failure of a change that happened.
	 *
	 * @param array<string, string> $before The trust configuration before the write.
	 * @param array<string, string> $after  The trust configuration after it.
	 *
	 * @return void
	 */
	private function auditTrustChange(array $before, array $after): void {
		try {
			$this->services->auditTrail?->auditor->recordUpdate(app: self::AUDIT_APP, before: $before, after: $after);
		} catch (Throwable $e) {
			$this->services->session->logger->error('[FederatedConfig] Could not record a trust change on the audit trail: ' . $e->getMessage());
		}
	}//end auditTrustChange()
}//end class
