<?php

/**
 * ObjectGrants: the one Core class behind ObjectGrantsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;

/**
 * A thin facade over the ownership, sharing, grant, definition-rights, catalogue and
 * token-grant services: each method calls one of them with the same arguments.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ObjectGrants implements ObjectGrantsInterface {

	/**
	 * Constructor.
	 *
	 * @param GrantServices                      $services      The ownership, sharing, grant and rights services.
	 * @param TokenGrantValidator                $tokens        The token grant validator.
	 * @param OrganisationSpecialRightsInterface $specialRights The organisation special rights.
	 */
	public function __construct(
		private readonly GrantServices $services,
		private readonly TokenGrantValidator $tokens,
		private readonly OrganisationSpecialRightsInterface $specialRights,
	) {
	}//end __construct()

	/**
	 * Make the caller the owner of a record, and of its children when cascading.
	 *
	 * @param OwnedRecord $record The record.
	 * @param ClaimReach  $reach  The record alone, or the record and its owned children.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function claim(OwnedRecord $record, ClaimReach $reach=ClaimReach::Record): array {
		return $this->services->ownership->claim(record: $record, reach: $reach);
	}//end claim()

	/**
	 * Hand the records over to another owner.
	 *
	 * @param array<int, int|string> $identifiers  The record ids or uuids.
	 * @param OwnershipReassignment  $reassignment The new owner and the scope.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function reassign(array $identifiers, OwnershipReassignment $reassignment): array {
		return $this->services->ownership->reassign(identifiers: $identifiers, reassignment: $reassignment);
	}//end reassign()

	/**
	 * Hand the records to another owner, the records alone and not their children.
	 *
	 * @param array<int, int|string> $identifiers The record ids or uuids.
	 * @param string                 $newOwner    The uid of the new owner.
	 *
	 * @return array<string, mixed> What changed.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function handOver(array $identifiers, string $newOwner): array {
		return $this->reassign(identifiers: $identifiers, reassignment: new OwnershipReassignment(newOwner: $newOwner, cascade: false));
	}//end handOver()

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
	#[\Override]
	public function grant(ObjectEntity $object, GrantRequest $request): array {
		return $this->services->sharing->grantWithTerms(object: $object, request: $request);
	}//end grant()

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
	#[\Override]
	public function revoke(ObjectEntity $object, string $shareId): void {
		$this->services->sharing->revoke(object: $object, shareId: $shareId);
	}//end revoke()

	/**
	 * The shares of an object.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function grantsOf(ObjectEntity $object): array {
		return $this->services->sharing->listGrants(object: $object);
	}//end grantsOf()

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
	#[\Override]
	public function isGranted(GrantLookup $lookup, string $action='read'): bool {
		return $this->services->grants->isGranted(lookup: $lookup, action: $action);
	}//end isGranted()

	/**
	 * Whether the caller may manage a definition with this authorization block.
	 *
	 * @param array<string, mixed>|null $authorization The definition's authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function mayManageDefinition(?array $authorization): bool {
		return $this->services->rights->definitionRights->mayManage(authorization: $authorization);
	}//end mayManageDefinition()

	/**
	 * The verbs a permission can carry.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function verbs(): array {
		return $this->services->rights->catalogue->verbs();
	}//end verbs()

	/**
	 * Why a token grant may not be issued, or null when it may.
	 *
	 * @param TokenGrantIssue $issue The submitted grant, the issuer's verbs and the moment.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function tokenGrantRefusal(TokenGrantIssue $issue): ?string {
		return $this->tokens->refusalFor(issue: $issue);
	}//end tokenGrantRefusal()

	/**
	 * Whether a user may use an organisation special right in an organisation.
	 *
	 * @param string      $right            The special right.
	 * @param string      $userId           The user.
	 * @param string|null $organisationUuid The organisation, or null when there is none.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	#[\Override]
	public function mayUse(string $right, string $userId, ?string $organisationUuid): bool {
		return $this->specialRights->mayUse(right: $right, userId: $userId, organisationUuid: $organisationUuid);
	}//end mayUse()
}//end class
