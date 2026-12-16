<?php

/**
 * OrganisationSpecialRightChecksInterface: whether a caller holds or may use a special right.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The read side of the special rights: on one record, and in one organisation.
 */
interface OrganisationSpecialRightChecksInterface {

	/**
	 * Whether a caller holds a special right on one record.
	 *
	 * The right is read from the organisation the RECORD belongs to, not from
	 * the caller's active organisation: a service identity has no active
	 * organisation, and a right over a record is the business of whoever the
	 * record belongs to. A record that names no organisation is read against
	 * the instance's default organisation, which is where the tenancy layer
	 * puts it too.
	 *
	 * @param string $right The special right's key.
	 * @param string[] $userGroups The caller's group ids.
	 * @param ObjectEntity $object The record.
	 *
	 * @return bool True when one of the caller's groups holds the right on this record.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function holdsOn(string $right, array $userGroups, ObjectEntity $object): bool;

	/**
	 * Whether a caller may use something a special right guards, in one organisation.
	 *
	 * For the rights in {@see OrganisationSpecialRightSetsInterface::OPEN_BY_DEFAULT}; any other right answers false.
	 * An administrator may. A key the organisation does not carry is not
	 * narrowed; a list holding `*` admits every signed-in user; otherwise the
	 * caller must be in one of the listed groups.
	 *
	 * @param string      $right            The special right's key.
	 * @param string      $userId           The caller.
	 * @param string|null $organisationUuid The organisation the used thing belongs to, or null.
	 *
	 * @return bool True when the caller may.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	public function mayUse(string $right, string $userId, ?string $organisationUuid): bool;
}//end interface
