<?php

/**
 * ObjectOwnerGroupInterface: Sets the owning group of an object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-ownership/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Sets the owning group of an object.
 *
 * One role of ObjectOwnershipServiceInterface: a caller that needs only this role types against it.
 */
interface ObjectOwnerGroupInterface {
	/**
	 * Name the group that owns one record, or take the owning group away.
	 *
	 * Kept for the apps that call it by class name; setOwnerGroupFor takes the record.
	 *
	 * @param Register     $register The record's register.
	 * @param Schema       $schema   The record's schema.
	 * @param ObjectEntity $object   The record.
	 * @param string|null  $group    The group id, or null to remove the owning group.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor administrator.
	 * @throws \InvalidArgumentException When no such group exists.
	 *
	 * @return array The stored authorization block.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function setOwnerGroup(Register $register, Schema $schema, ObjectEntity $object, ?string $group): array;

	/**
	 * Name the group that owns one record, or take the owning group away.
	 *
	 * Owner or administrator, through the same resolver the read side uses, so
	 * "who may name the owning group" and "who is admitted unconditionally"
	 * cannot drift apart.
	 *
	 * @param OwnedRecord $record The record, its register and schema.
	 * @param string|null $group  The group id, or null to remove the owning group.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is neither owner nor administrator.
	 * @throws \InvalidArgumentException When no such group exists.
	 *
	 * @return array The stored authorization block.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function setOwnerGroupFor(OwnedRecord $record, ?string $group): array;
}//end interface
