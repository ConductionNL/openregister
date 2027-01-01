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

use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerHmacInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacCheck;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacSignature;
use InvalidArgumentException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Builds the signed message and claimed signature from the call, then asks the broker.
 *
 * The secret is only ever read inside {@see CredentialBrokerHmacInterface::verifyHmac()}; this
 * class never sees it.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */
class WebhookProfileVerifier {

	/**
	 * The app a flow's credential use is checked for when the flow names no owning app.
	 */
	public const APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param CredentialBrokerHmacInterface $broker Reads the secret and compares, inside its guards.
	 * @param ITimeFactory            $time   The current time, for the timestamp window.
	 */
	public function __construct(
		private readonly CredentialBrokerHmacInterface $broker,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Whether a call passes the profile a trigger's config declares.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 * @param WebhookCall          $call   The call and the flow's credential identity.
	 *
	 * @return bool False for a malformed profile, no identity, and everything {@see verify()} refuses for every credential.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 * @spec openspec/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-may-verify-with-alternative-credentials
	 */
	public function admits(array $config, WebhookCall $call): bool {
		if (trim($call->actingUserId) === '') {
			return false;
		}

		foreach (self::profilesOf(config: $config) as $profile) {
			if ($this->verify(profile: $profile, call: $call) === true) {
				return true;
			}
		}

		return false;
	}//end admits()

	/**
	 * The profile and its alternatives a trigger's config declares; none when the profile is malformed.
	 *
	 * @param array<string, mixed> $config The trigger node's config.
	 *
	 * @return list<WebhookVerificationProfile> The profiles, so a malformed one admits no call.
	 */
	private static function profilesOf(array $config): array {
		try {
			return WebhookVerificationProfile::allFromConfig(config: $config);
		} catch (InvalidArgumentException) {
			return [];
		}
	}//end profilesOf()

	/**
	 * Whether the call carries a valid signature under the profile.
	 *
	 * @param WebhookVerificationProfile $profile The trigger's profile.
	 * @param WebhookCall                $call    The call and the flow's credential identity.
	 *
	 * @return bool False on a missing signed part, a stale timestamp, a wrong signature and every broker refusal.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	public function verify(WebhookVerificationProfile $profile, WebhookCall $call): bool {
		$parts = $this->signedParts(profile: $profile, call: $call);
		if ($parts === null) {
			return false;
		}

		$signature = new HmacSignature(scheme: $profile->rule->scheme, message: $parts[0], given: $parts[1]);

		return $this->broker->verifyHmac(
			check: new HmacCheck(
				credentialId: $profile->credentialRef,
				appId: self::appOf(call: $call),
				actingUserId: $call->actingUserId,
				signature: $signature
			)
		);
	}//end verify()

	/**
	 * The signed message and the signature the call carries, or null when a part is missing or the timestamp is stale.
	 *
	 * @param WebhookVerificationProfile $profile The trigger's profile.
	 * @param WebhookCall                $call    The call and the flow's credential identity.
	 *
	 * @return array{0: string, 1: string}|null The message and the given signature.
	 */
	private function signedParts(WebhookVerificationProfile $profile, WebhookCall $call): ?array {
		$message = $profile->messageOf(raw: $call->raw, headers: $call->headers);
		$given   = $profile->givenOf(headers: $call->headers);
		if ($message === null || $given === '' || $profile->isFresh(headers: $call->headers, now: $this->time->getTime()) === false) {
			return null;
		}

		return [$message, $given];
	}//end signedParts()

	/**
	 * The app the broker checks the credential's allowedApps against: the flow's owning app, else {@see APP_ID}.
	 *
	 * @param WebhookCall $call The call and the flow's credential identity.
	 *
	 * @return string The app id.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
	 */
	private static function appOf(WebhookCall $call): string {
		$appId = trim($call->appId);
		if ($appId === '') {
			return self::APP_ID;
		}

		return $appId;
	}//end appOf()
}//end class
