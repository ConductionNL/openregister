<?php

/**
 * OpenRegister HmacSignatureRule
 *
 * Where a webhook caller puts its HMAC signature and how it is computed.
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

/**
 * The algorithm, encoding, signature header and its prefix, and the secret selector of a
 * {@see WebhookVerificationProfile}.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */
final class HmacSignatureRule {

	/**
	 * Constructor.
	 *
	 * @param string $algorithm      The hash algorithm.
	 * @param string $encoding       `hex` or `base64`.
	 * @param string $header         The header carrying the signature.
	 * @param string $prefix         What precedes the signature in the header, such as `sha256=`; may be empty.
	 * @param string $secretSelector How the key is picked out of the stored secret.
	 */
	public function __construct(
		public readonly string $algorithm,
		public readonly string $encoding,
		public readonly string $header,
		public readonly string $prefix,
		public readonly string $secretSelector,
	) {
	}//end __construct()
}//end class
