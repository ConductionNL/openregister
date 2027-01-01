<?php
/**
 * FederationShareGrantorInterface: what federation asks of the user granting a share.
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
 * The signed-in user granting or managing a federated share, as federation asks it.
 *
 * Who may grant a share is Core's work (Service/Federation/ShareGrantor, which
 * implements this); the share itself is stored and served by federation
 * (Integrations, FederationShareService), which reaches it only through here.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface FederationShareGrantorInterface {

	/**
	 * The signed-in user's id, or null when nobody is signed in.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function userId(): ?string;

	/**
	 * The signed-in user's active organisation uuid, or null.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function organisation(): ?string;

	/**
	 * Why the signed-in user may not grant or manage this share, or null when they may.
	 *
	 * @param FederatedShareInterface $share The share.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function refusal(FederatedShareInterface $share): ?string;

	/**
	 * Why the share's target may not be shared with another instance, or null.
	 *
	 * @param FederatedShareInterface $share The share.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function federationRefusal(FederatedShareInterface $share): ?string;

	/**
	 * Why the signed-in user may not change this share, or null when they may.
	 *
	 * @param FederatedShareInterface $share The share as stored.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function changeRefusal(FederatedShareInterface $share): ?string;
}//end interface
