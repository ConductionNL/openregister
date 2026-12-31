<?php
/**
 * FederationShareLifetimeInterface: how long a federated share is served.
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

use DateTime;

/**
 * How long a federated share is served.
 *
 * Implemented by Core's Service/Federation/ShareLifetime; federation
 * (FederationShareService) reaches it only through here.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface FederationShareLifetimeInterface {

	/**
	 * The days a share is served from its creation or renewal.
	 *
	 * @var int
	 */
	public const DAYS = 90;

	/**
	 * The expiry of a share created or renewed now.
	 *
	 * @return DateTime
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function newExpiry(): DateTime;

	/**
	 * Whether the share is past its expiry (a share without one counts as expired).
	 *
	 * @param FederatedShareInterface $share The share.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hasExpired(FederatedShareInterface $share): bool;
}//end interface
