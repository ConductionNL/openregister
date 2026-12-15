<?php

/**
 * ObjectReadDecisionsInterface: who may read an object, which denials apply, and whether its files may be written.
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
use OCA\OpenRegister\Service\Object\DenialQuestion;

/**
 * Who may read an object, which denials apply, and whether its files may be written.
 *
 * A role of ObjectAccessInterface; type a caller against the role it uses instead of the whole interface.
 */
interface ObjectReadDecisionsInterface {

	/**
	 * The users who may read an object, or none when it is open or unresolvable.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getReadableByUsers(ObjectEntity $object): array;

	/**
	 * True when the object's schema names no reader groups, so the object may be announced to anybody.
	 *
	 * An empty getReadableByUsers() answer also comes from an unresolvable schema or authorization; this tells the open case apart.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function readsAreOpen(ObjectEntity $object): bool;

	/**
	 * Whether a caller is admitted to an object without any rule: its owner, its owning group, or an administrator.
	 *
	 * @param string|null               $userId        The caller, or null when anonymous.
	 * @param array<int, string>        $userGroups    The caller's group ids.
	 * @param string|null               $objectOwner   The object's owner.
	 * @param array<string, mixed>|null $authorization The object's authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization=null): bool;

	/**
	 * The enforced denial that decides a verb for a caller, or null when none reaches them.
	 *
	 * @param DenialQuestion       $question The cascaded authorization block, the verb and the row, when there is one.
	 * @param string|null          $userId   The caller, or null to resolve from the session.
	 * @param array<string, mixed> $context  Where this happened, for the staging record.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function enforcedDenialFor(DenialQuestion $question, ?string $userId = null, array $context = []): ?array;

	/**
	 * Refuse a file write on an archived or frozen object.
	 *
	 * @param ObjectEntity $object The object that owns the files.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\ObjectStateWriteException When the object is archived or frozen.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function assertFileWritable(ObjectEntity $object): void;
}//end interface
