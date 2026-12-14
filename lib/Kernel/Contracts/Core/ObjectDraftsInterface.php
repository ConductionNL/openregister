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

use DateTimeImmutable;
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftAddress;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\Object\OwnDraftSearch;

/**
 * What a caller outside Core asks about draft objects and the named draft versions of an object (core.md section 3.2).
 *
 * Implemented by Service/Object/DraftFinder, the class that does this work today; the promotion,
 * the excusals and the announcement delegate to DraftStatusPolicy and ObjectEventGate unchanged; the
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

	/**
	 * Run a write with the one promotion of this draft to active allowed.
	 *
	 * The allowance is reset afterwards, also when the write throws.
	 *
	 * @param string   $uuid  The draft's uuid.
	 * @param callable $write The write; it must not return null.
	 *
	 * @return mixed What the write returned, or null when it did not use the allowance (another request promoted the draft first).
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function promoteOnce(string $uuid, callable $write): mixed;

	/**
	 * The properties a validation excuses as not supplied: filled by the server, and for a draft also `required`.
	 *
	 * @param Schema               $schema The destination schema.
	 * @param array<string, mixed> $object The object as validated.
	 * @param bool                 $draft  Whether it is validated as a draft.
	 *
	 * @return array<string, string> Property => why it is excused.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function excusals(Schema $schema, array $object, bool $draft): array;

	/**
	 * Announce that an object left draft: its held creation, then its activation, once.
	 *
	 * @param ObjectEntity      $object     The object, now active.
	 * @param DateTimeImmutable $receivedAt The moment it left draft.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function leftDraft(ObjectEntity $object, DateTimeImmutable $receivedAt): void;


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
