<?php

/**
 * ObjectDraftVersionsInterface: one role of ObjectDraftsInterface.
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
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;

/**
 * Named draft versions of an object: list, create, merge and delete them.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface}, which extends it.
 */
interface ObjectDraftVersionsInterface {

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
	 * @param ObjectEntity $object The live object.
	 * @param NewDraft     $new    The draft key (unique per object), its name (the key when blank), the changed fields and who made it.
	 *
	 * @return DraftVersion
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function createDraftVersion(ObjectEntity $object, NewDraft $new): DraftVersion;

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
