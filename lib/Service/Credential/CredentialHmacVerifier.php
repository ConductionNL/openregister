<?php

/**
 * Checks an inbound HMAC against a credential's secret, through the broker's guards.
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

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerHmacInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacCheck;
use Psr\Log\LoggerInterface;

/**
 * Verifies an inbound HMAC without the secret leaving OpenRegister.
 *
 * Moved out of CredentialBrokerService. The broker still runs Guard 1 (access) and Guard 2
 * (allowed app) with the check's acting user as the identity and any session ignored, and
 * hands the stored secret of an inject-only credential only to the signature match given
 * here; it answers the verdict, never the secret. This class writes the one audit line per
 * check, with the credential, the app, the acting user and the result.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */
class CredentialHmacVerifier implements CredentialBrokerHmacInterface {
	/**
	 * Constructor.
	 *
	 * @param CredentialBrokerService $broker The broker whose guards admit the check and hold the secret.
	 * @param LoggerInterface         $logger The audit log; it never receives the secret.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialBrokerService $broker,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Check an inbound HMAC against the secret held under a credential.
	 *
	 * @param HmacCheck $check The credential, app, acting user and the signature to check.
	 *
	 * @return bool True only when the signature matches; false on a mismatch and on every refusal.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	#[\Override]
	public function verifyHmac(HmacCheck $check): bool {
		$signature = $check->signature;
		$result    = $this->broker->matchInjectOnlySecret(
			credentialId: $check->credentialId,
			appId: $check->appId,
			actingUserId: $check->actingUserId,
			matches: static fn (#[\SensitiveParameter] string $stored): bool => (new HmacSecretMatch())->matches(signature: $signature, stored: $stored)
		);

		$this->logOutcome(check: $check, result: $result);

		return $result === 'valid';
	}//end verifyHmac()

	/**
	 * Log who asked for a verification and how it ended; the signature and the secret are never logged.
	 *
	 * @param HmacCheck $check  The credential, app and acting user of the check.
	 * @param string    $result The broker's answer.
	 *
	 * @return void
	 */
	private function logOutcome(HmacCheck $check, string $result): void {
		$this->logger->info(
			'[CredentialBroker] hmac verification',
			[
				'credential' => $check->credentialId,
				'app'        => $check->appId,
				'actingUser' => $check->actingUserId,
				'result'     => $result,
			]
		);
	}//end logOutcome()
}//end class
