<?php

/**
 * Whose credentials a run resolves as, decided once at queue time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;

/**
 * `runner` (the default) resolves as the run's acting user; `owner` lends the
 * flow owner's credential. The answer is stored on the run and handed to the
 * steps from the RUN, never from a request, so no caller can name it
 * (design D5: the broker's sessionless `actingUserId` stays unreachable from
 * request input).
 *
 * Owner mode is safe to offer only because running somebody else's flow now
 * takes a `run` share (group 6, design D13).
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
final class FlowCredentialIdentity {

	/**
	 * The node-context key a step reads the identity from.
	 *
	 * @var string
	 */
	public const CONTEXT_KEY = 'credentialIdentity';

	/**
	 * The user a run's credentials resolve as.
	 *
	 * @param Flow|null   $flow  The flow being queued, or null when unknown.
	 * @param string|null $runAs The run's acting user.
	 *
	 * @return string|null The uid, or null when there is none.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public static function resolve(Flow|null $flow, string|null $runAs): string|null {
		if ($flow !== null && $flow->effectiveCredentialIdentity() === Flow::CREDENTIAL_IDENTITY_OWNER) {
			$owner = trim((string)$flow->getOwner());
			if ($owner !== '') {
				return $owner;
			}
		}

		return $runAs;
	}//end resolve()
}//end class
