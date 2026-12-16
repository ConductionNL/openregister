<?php

/**
 * ObjectDraftPromotionInterface: one role of ObjectDraftsInterface.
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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * Promote a draft once, the required fields a draft is excused from, and announce it left draft.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface}, which extends it.
 */
interface ObjectDraftPromotionInterface {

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
}//end interface
