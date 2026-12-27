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

use OCA\OpenRegister\Kernel\Contracts\Integrations\HmacScheme;

/**
 * The HMAC scheme, the signature header and its prefix of a
 * {@see WebhookVerificationProfile}.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */
final class HmacSignatureRule {

	/**
	 * Constructor.
	 *
	 * @param HmacScheme $scheme The algorithm, encoding and secret selector.
	 * @param string     $header The header carrying the signature.
	 * @param string     $prefix What precedes the signature in the header, such as `sha256=`; may be empty.
	 */
	public function __construct(
		public readonly HmacScheme $scheme,
		public readonly string $header,
		public readonly string $prefix,
	) {
	}//end __construct()
}//end class
