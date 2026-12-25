<?php
/**
 * CredentialBrokerHmacInterface: checking an inbound HMAC without the secret leaving the broker.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

/**
 * Checking an inbound HMAC against a stored secret; only a boolean comes back.
 *
 * The port through which the flow engine's webhook trigger reaches the credential
 * broker (ADR-013 Rule 1). Internal: not HTTP-routed and not part of
 * {@see CredentialBrokerInterface}.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
 */
interface CredentialBrokerHmacInterface {

	/**
	 * Check an inbound HMAC against the secret held under a credential.
	 *
	 * @param HmacCheck $check The credential, app, acting user and the signature to check.
	 *
	 * @return bool True only when the signature matches; false on a mismatch and on every refusal.
	 *
	 * @spec openspec/changes/credential-broker-webhook-verification/specs/credential-broker/spec.md#requirement-the-broker-verifies-an-inbound-hmac-without-the-secret-leaving-openregister
	 */
	public function verifyHmac(HmacCheck $check): bool;
}//end interface
