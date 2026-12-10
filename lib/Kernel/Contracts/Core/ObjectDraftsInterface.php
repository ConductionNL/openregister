<?php

/**
 * Core port: a caller's own draft objects.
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

use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DraftAddress;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\Object\OwnDraftSearch;

/**
 * What a caller outside Core asks about draft objects and the named draft versions of an object (core.md section 3.2).
 *
 * Implemented by Service/Object/DraftFinder, the class that does this work today; the
 * draft-version operations delegate to DraftService and DraftVersionMapper unchanged.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectDraftsInterface {

	/**
	 * The owner's draft with this id, or null when it is unknown, not a draft, or someone else's.
	 *
	 * @param DraftAddress    $address The destination register and schema and the draft's uuid.
	 * @param DraftOwner|null $owner   The asserted owner; null finds nothing.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function own(DraftAddress $address, ?DraftOwner $owner): ?ObjectEntity;

	/**
	 * The owner's most recently changed draft in a destination that matches the search.
	 *
	 * @param OwnDraftSearch $search The destination, the owner and the values to match.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function newest(OwnDraftSearch $search): ?ObjectEntity;

	/**
	 * Every draft version of one object.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, DraftVersion>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function draftVersionsOf(string $objectUuid): array;

	/**
	 * Store a new draft version of an object: the changes against its live data, under a key and a name.
	 *
	 * @param ObjectEntity         $object  The live object.
	 * @param string               $key     The draft key, unique per object.
	 * @param string               $name    The display name; the key when blank.
	 * @param array<string, mixed> $changes The changed fields.
	 * @param string               $actor   Who made the draft.
	 *
	 * @return DraftVersion
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function createDraftVersion(ObjectEntity $object, string $key, string $name, array $changes, string $actor): DraftVersion;

	/**
	 * The live data with a draft version's changes on top.
	 *
	 * @param ObjectEntity $object The live object.
	 * @param DraftVersion $draft  The draft version.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function mergedDraftVersion(ObjectEntity $object, DraftVersion $draft): array;

	/**
	 * Delete a draft version.
	 *
	 * @param DraftVersion $draft The draft version.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function deleteDraftVersion(DraftVersion $draft): void;
}//end interface
