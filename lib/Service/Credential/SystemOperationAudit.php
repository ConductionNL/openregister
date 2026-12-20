<?php

/**
 * SystemOperationAudit — what one sessionless credential use records.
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
 * The credential, the calling app, the purpose and, once admitted, the acting identity.
 *
 * @spec openspec/changes/sessionless-inject-resolve/specs/credential-broker/spec.md#requirement-every-sessionless-credential-use-is-audited
 */
final class SystemOperationAudit {
	/**
	 * The owner uid or `organisation:<uuid>` the use acts as; empty until admitted.
	 *
	 * @var string
	 */
	public string $actingIdentity = '';

	/**
	 * Why the use was refused, when it was; never contains a secret.
	 *
	 * @var string
	 */
	public string $reason = '';

	/**
	 * Whether the secret is used to verify a webhook rather than resolved for a job.
	 *
	 * @var boolean
	 */
	public bool $forWebhook = false;

	/**
	 * Constructor.
	 *
	 * @param string $credentialId The credential.
	 * @param string $appId        The calling app.
	 * @param string $purpose      What the credential is used for.
	 */
	public function __construct(public readonly string $credentialId, public readonly string $appId, public readonly string $purpose) {
	}//end __construct()
}//end class
