<?php
/**
 * FederationShareCreatorCheckInterface: judging a share as its creator when it is used.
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
 * Judges a federated share as the user who created it, each time it is used.
 *
 * Implemented by Core's Service/Federation/ShareCreatorCheck; federation
 * (FederationShareService) reaches it only through here.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface FederationShareCreatorCheckInterface {

	/**
	 * Why the share's creator may no longer grant it, or null when they still may.
	 *
	 * @param FederatedShareInterface $share The share.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function refusal(FederatedShareInterface $share): ?string;
}//end interface
