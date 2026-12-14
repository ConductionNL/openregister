<?php
/**
 * ShareExpiryInterface: whether a federated share expires within a number of days.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The lifetime of a federated share (Core), read by callers in other areas.
 *
 * The share lifetime (Core) answers it and Core binds it in its own map.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md
 */
interface ShareExpiryInterface {

	/**
	 * Whether the share expires within the given days (an expired share does too).
	 *
	 * @param FederatedShareInterface $share The share.
	 * @param int                     $days  The days ahead.
	 *
	 * @return bool True when it expires within them.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md
	 */
	public function expiresWithin(FederatedShareInterface $share, int $days): bool;
}//end interface
