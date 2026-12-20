<?php

/**
 * WebhookDelivery — one inbound webhook delivery as its signature check reads it.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The signature scheme, the raw body and the request headers of a delivery.
 *
 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-a-webhook-signature-is-verified-inside-openregister
 */
final class WebhookDelivery {
	/**
	 * Constructor.
	 *
	 * @param string               $scheme  `github`, `jira` or `tempo`.
	 * @param string               $payload The raw request body.
	 * @param array<string, mixed> $headers The request headers, by name in any case.
	 */
	public function __construct(public readonly string $scheme, public readonly string $payload, public readonly array $headers) {
	}//end __construct()
}//end class
