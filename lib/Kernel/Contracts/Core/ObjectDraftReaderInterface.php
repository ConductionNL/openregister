<?php

/**
 * ObjectDraftReaderInterface: one role of ObjectDraftsInterface.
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
use OCA\OpenRegister\Service\Object\DraftAddress;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\Object\OwnDraftSearch;

/**
 * Find an owner's draft, the newest matching one, and read its answer and data.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface}, which extends it.
 */
interface ObjectDraftReaderInterface {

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
	 * A draft as callers get it: id, status, data and when it last changed.
	 *
	 * @param ObjectEntity $draft The draft.
	 *
	 * @return array{id: string, status: string, data: array<string, mixed>, updatedAt: string}
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function draftAnswer(ObjectEntity $draft): array;

	/**
	 * A draft's stored data, without its id and metadata.
	 *
	 * @param ObjectEntity $draft The draft.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function draftData(ObjectEntity $draft): array;
}//end interface
