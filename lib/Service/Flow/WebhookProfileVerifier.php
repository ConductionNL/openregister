<?php

/**
 * OpenRegister WebhookProfileVerifier
 *
 * Checks a webhook call against its trigger's verification profile through the credential broker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\HmacCheck;
use OCA\OpenRegister\Service\Credential\HmacSignature;
use InvalidArgumentException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Builds the signed message and claimed signature from the call, then asks the broker.
 *
 * The secret is only ever read inside {@see CredentialBrokerService::verifyHmac()}; this
 * class never sees it.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */
class WebhookProfileVerifier {

	/**
	 * The app a flow's credential use is checked for.
	 */
	public const APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param CredentialBrokerService $broker Reads the secret and compares, inside its guards.
	 * @param ITimeFactory            $time   The current time, for the timestamp window.
	 */
	public function __construct(
		private readonly CredentialBrokerService $broker,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Whether a call passes the profile a trigger's config declares.
	 *
	 * @param array<string, mixed>  $config       The trigger node's config.
	 * @param string                $raw          The raw body.
	 * @param array<string, string> $headers      The request headers, names lower-cased.
	 * @param string                $actingUserId The flow's credential identity.
	 *
	 * @return bool False for a malformed profile, no identity, and everything {@see verify()} refuses.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	public function admits(array $config, string $raw, array $headers, string $actingUserId): bool {
		try {
			$profile = WebhookVerificationProfile::fromConfig(config: $config);
		} catch (InvalidArgumentException) {
			return false;
		}

		return trim($actingUserId) !== '' && $this->verify(profile: $profile, raw: $raw, headers: $headers, actingUserId: $actingUserId);
	}//end admits()

	/**
	 * Whether the call carries a valid signature under the profile.
	 *
	 * @param WebhookVerificationProfile $profile      The trigger's profile.
	 * @param string                     $raw          The raw body.
	 * @param array<string, string>      $headers      The request headers, names lower-cased.
	 * @param string                     $actingUserId The flow's credential identity.
	 *
	 * @return bool False on a missing signed part, a stale timestamp, a wrong signature and every broker refusal.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	public function verify(WebhookVerificationProfile $profile, string $raw, array $headers, string $actingUserId): bool {
		$message = $profile->messageOf(raw: $raw, headers: $headers);
		$given   = $profile->givenOf(headers: $headers);
		if ($message === null || $given === '' || $profile->isFresh(headers: $headers, now: $this->time->getTime()) === false) {
			return false;
		}

		return $this->broker->verifyHmac(
			check: new HmacCheck(
				credentialId: $profile->credentialRef,
				appId: self::APP_ID,
				actingUserId: $actingUserId,
				signature: new HmacSignature(
					algorithm: $profile->rule->algorithm,
					encoding: $profile->rule->encoding,
					message: $message,
					given: $given,
					secretSelector: $profile->rule->secretSelector
				)
			)
		);
	}//end verify()
}//end class
