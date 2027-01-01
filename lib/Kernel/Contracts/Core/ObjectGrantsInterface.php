<?php

/**
 * Core port: ownership, shares and grants on objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * What a caller outside Core asks of ownership and grants (core.md section 3.2), as the union of three roles.
 *
 * Callers depend on this interface or on the thinnest role that covers their use.
 *
 * Implemented by Service/Rbac/ObjectGrants, a facade over the ownership, sharing,
 * grant resolver, definition write rights, permission catalogue, organisation special
 * rights and token grant services that delegates without changing their order, checks or failures.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectGrantsInterface extends
	ObjectOwnershipInterface, ObjectShareGrantsInterface, ObjectGrantPolicyInterface
{

	/**
	 * The organisation special right to run an agent, a literal equal to OrganisationSpecialRightsInterface's.
	 */
	public const AGENT_USE = 'agent_use';

	/**
	 * The organisation special right to call a language model, a literal equal to OrganisationSpecialRightsInterface's.
	 */
	public const LLM_USE = 'llm_use';

	/**
	 * The key a token grant sits under in a consumer's authorization configuration, a literal equal to TokenGrant::KEY.
	 */
	public const TOKEN_GRANT_KEY = 'grant';
}//end interface
