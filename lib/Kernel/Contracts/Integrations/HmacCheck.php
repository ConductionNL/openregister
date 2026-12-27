<?php

/**
 * HmacCheck — which credential an inbound HMAC is checked against, for which app and as whom.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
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

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * The input of {@see CredentialBrokerHmacInterface::verifyHmac()}.
 *
 * The credential id comes from configuration the acting identity controls (a flow's
 * trigger), never from the inbound request; the acting user is the flow's credential
 * identity, read from the flow, never from the request.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */
final class HmacCheck {

	/**
	 * Constructor.
	 *
	 * @param string        $credentialId The credential holding the shared secret.
	 * @param string        $appId        The app on whose behalf the check runs (allowedApps applies).
	 * @param string        $actingUserId The identity the broker's guards evaluate.
	 * @param HmacSignature $signature    The algorithm, encoding, message, claimed signature and secret selector.
	 */
	public function __construct(
		public readonly string $credentialId,
		public readonly string $appId,
		public readonly string $actingUserId,
		public readonly HmacSignature $signature,
	) {
	}//end __construct()
}//end class
