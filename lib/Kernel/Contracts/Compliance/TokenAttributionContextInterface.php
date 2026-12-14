<?php
/**
 * TokenAttributionContextInterface: the token identity the authorisation layer hands to the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

use OCA\OpenRegister\Kernel\Contracts\Value\TokenIdentity;

/**
 * Takes the token identity the authorisation layer established for this request.
 *
 * The audit trail (Compliance) names the token on every row it writes; the
 * layer that authenticated the call (Integrations) claims the identity here so
 * the trail does not resolve it a second time.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
interface TokenAttributionContextInterface {

	/**
	 * Record the identity the authorisation layer established.
	 *
	 * @param TokenIdentity|null $identity The identity, or null to clear.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function claim(?TokenIdentity $identity): void;
}//end interface
