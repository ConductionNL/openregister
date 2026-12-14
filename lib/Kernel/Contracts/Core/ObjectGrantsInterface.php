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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;

/**
 * What a caller outside Core asks of ownership and grants (core.md section 3.2).
 *
 * Implemented by Service/Rbac/ObjectGrants, a facade over the ownership, sharing,
 * grant resolver, definition write rights, permission catalogue, organisation special
 * rights and token grant services that delegates without changing their order, checks or failures.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectGrantsInterface {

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

	/**
	 * Make the caller the owner of a record, and of its children when cascading.
	 *
	 * @param OwnedRecord $record  The record.
	 * @param bool        $cascade Whether owned children follow.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function claim(OwnedRecord $record, bool $cascade=false): array;

	/**
	 * Hand the records over to another owner.
	 *
	 * @param array                 $identifiers  The record ids or uuids.
	 * @param OwnershipReassignment $reassignment The new owner and the scope.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function reassign(array $identifiers, OwnershipReassignment $reassignment): array;

	/**
	 * Share an object on the given terms.
	 *
	 * @param ObjectEntity $object  The object.
	 * @param GrantRequest $request Who, with which rights, until when.
	 *
	 * @return array<string, mixed> The grant.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function grant(ObjectEntity $object, GrantRequest $request): array;

	/**
	 * Withdraw one share of an object.
	 *
	 * @param ObjectEntity $object  The object.
	 * @param string       $shareId The share.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function revoke(ObjectEntity $object, string $shareId): void;

	/**
	 * The shares of an object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function grantsOf(ObjectEntity $object): array;

	/**
	 * Whether a grant lets the caller take an action on an object.
	 *
	 * @param GrantLookup $lookup The object and subject.
	 * @param string      $action The action.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isGranted(GrantLookup $lookup, string $action='read'): bool;

	/**
	 * Whether the caller may manage a definition with this authorization block.
	 *
	 * @param ?array $authorization The definition's authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function mayManageDefinition(?array $authorization): bool;

	/**
	 * The verbs a permission can carry.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function verbs(): array;

	/**
	 * Why a token grant may not be issued, or null when it may.
	 *
	 * @param TokenGrantIssue $issue The submitted grant, the issuer's verbs and the moment.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function tokenGrantRefusal(TokenGrantIssue $issue): ?string;

	/**
	 * Whether a user may use an organisation special right (such as `llm_use`) in an organisation.
	 *
	 * @param string      $right            The special right.
	 * @param string      $userId           The user.
	 * @param string|null $organisationUuid The organisation, or null when there is none.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	public function mayUse(string $right, string $userId, ?string $organisationUuid): bool;
}//end interface
