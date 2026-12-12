<?php
/**
 * TokenClaimInterface: hands the audit writer the token a request was authenticated with.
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
 * Claims the calling token for this request, so the audit writer attributes its rows to it.
 *
 * The consumer authentication (Integrations) claims the token it verified; the
 * audit trail's request token context (Compliance) is bound to this contract.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
interface TokenClaimInterface {

	/**
	 * Claim the identity of the token this request presented, or clear the claim with null.
	 *
	 * @param TokenIdentity|null $identity The token, its owner and its consumer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function claim(?TokenIdentity $identity): void;
}//end interface
