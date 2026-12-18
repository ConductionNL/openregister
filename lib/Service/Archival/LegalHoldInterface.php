<?php

/**
 * LegalHoldInterface: one role of RetentionServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\HoldOrder;

/**
 * Legal holds and immutability: place and release a hold, and say whether an object or an ancestor holds it back.
 *
 * A role of {@see \OCA\OpenRegister\Service\RetentionServiceInterface}, which extends it.
 */
interface LegalHoldInterface {

	/**
	 * Place a legal hold on an object.
	 *
	 * @param ObjectEntity $object The object to place the hold on
	 * @param HoldOrder    $order  Why, and for which matter; no matter for a manual hold
	 *
	 * @return ObjectEntity The object with legal hold applied
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function placeHold(ObjectEntity $object, HoldOrder $order): ObjectEntity;

	/**
	 * Release a legal hold on an object.
	 *
	 * @param ObjectEntity $object The object to release the hold from
	 * @param HoldOrder    $order  Why, and for which matter; no matter releases every hold
	 *
	 * @return ObjectEntity The object with legal hold released
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function releaseHold(ObjectEntity $object, HoldOrder $order): ObjectEntity;

	/**
	 * Check if an object has an active legal hold.
	 *
	 * Delegates to {@see ObjectEntity::hasActiveLegalHold()}, the single
	 * definition of "held". Kept as a service method because the destruction
	 * and sweep jobs already ask the question here.
	 *
	 * @param ObjectEntity $object The object to check
	 *
	 * @return bool True if object has active legal hold
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function hasActiveLegalHold(ObjectEntity $object): bool;

	/**
	 * Why a declared ancestor holds an object back, or null when none does.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null An InheritedAppraisal reason naming the ancestor or the unresolved reference.
	 *
	 * @spec openspec/specs/archivering-vernietiging/spec.md
	 */
	public function heldBackByAncestor(ObjectEntity $object): ?string;

	/**
	 * Validate that an object is not in an immutable archival status.
	 *
	 * @param ObjectEntity $object The object to check
	 *
	 * @return string|null Error code if immutable, null if mutable
	 *
	 * @spec exclude Archival-status immutability guard (vernietigd/overgebracht → error code); sibling of the
	 *              already-annotated archival methods, owned by archival-destruction-workflow. No distinct contract.
	 */
	public function validateNotImmutable(ObjectEntity $object): ?string;
}//end interface
