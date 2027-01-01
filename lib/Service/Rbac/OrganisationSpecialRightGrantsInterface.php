<?php

/**
 * OrganisationSpecialRightGrantsInterface: the in-process writer of special rights.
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

/**
 * Give a group a special right in one organisation or in all of them, or open a right to everybody.
 */
interface OrganisationSpecialRightGrantsInterface {

	/**
	 * Give a group a special right in one organisation, or narrow or widen what it has.
	 *
	 * For code shipped with an app: an app that brings a service identity names
	 * what that identity may do when the app is installed. It is not reachable
	 * over HTTP; the organisation endpoint is, and it lets only an administrator
	 * or the organisation's owner change this right.
	 *
	 * One entry per group. Giving a group the right again replaces its entry, so
	 * an app that changes its list of schemas does not leave the old one behind.
	 *
	 * @param string            $organisationUuid The organisation.
	 * @param SpecialRightGrant $grant            The right, the group that holds it and what it is narrowed to.
	 *
	 * @return bool True when the stored block changed.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such organisation.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function give(string $organisationUuid, SpecialRightGrant $grant): bool;

	/**
	 * Give a group a special right in every organisation of the instance.
	 *
	 * The right is read from the organisation a record belongs to, so an app
	 * whose service identity works on records of every organisation names it in
	 * each. Run again on every upgrade: an organisation made since is covered
	 * then, and one that already has the entry is not written.
	 *
	 * @param SpecialRightGrant $grant The right, the group that holds it and what it is narrowed to.
	 *
	 * @return array{organisations: int, changed: int} How many organisations were seen and written.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function giveInEveryOrganisation(SpecialRightGrant $grant): array;

	/**
	 * Give every signed-in user a special right in every organisation that does not already.
	 *
	 * @param string $right The special right's key, one of {@see OrganisationSpecialRightSetsInterface::OPEN_BY_DEFAULT}.
	 *
	 * @return array{organisations: int, changed: int} How many organisations were seen and written.
	 *
	 * @throws \InvalidArgumentException When the right may not be given to everybody.
	 *
	 * @spec openspec/specs/organisation-special-rights/spec.md
	 */
	public function openToEveryoneInEveryOrganisation(string $right): array;
}//end interface
