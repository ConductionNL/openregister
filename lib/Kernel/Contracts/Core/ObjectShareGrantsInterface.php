<?php

/**
 * ObjectShareGrantsInterface: one role of ObjectGrantsInterface.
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

/**
 * Grant, revoke, list and check the shares on an object.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface}, which extends it.
 */
interface ObjectShareGrantsInterface {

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
}//end interface
