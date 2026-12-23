<?php

/**
 * OpenRegister WebhookCall
 *
 * One incoming webhook call as a verification profile reads it.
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
 * The raw body and headers of a call, and the identity and app the flow's credentials resolve as.
 *
 * @spec openspec/changes/credential-broker-webhook-verification/specs/flow-webhook-delivery/spec.md#requirement-a-webhook-trigger-verifies-a-signature-by-a-profile
 */
final class WebhookCall {

	/**
	 * Constructor.
	 *
	 * @param string                $raw          The raw body.
	 * @param array<string, string> $headers      The request headers, names lower-cased.
	 * @param string                $actingUserId The flow's credential identity.
	 * @param string                $appId        The app that owns the flow, or empty when it names none.
	 */
	public function __construct(
		public readonly string $raw,
		public readonly array $headers,
		public readonly string $actingUserId,
		public readonly string $appId='',
	) {
	}//end __construct()
}//end class
