<?php

/**
 * Looks organisations up by uuid or slug, with their parent chain and names.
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

use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;

/**
 * Looks organisations up by uuid or slug, with their parent chain and names.
 *
 * One role of TenancyInterface: a caller that needs only this role types against it.
 */
interface TenancyLookupInterface {
	/**
	 * The organisation with a uuid.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return OrganisationInterface
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no organisation has the uuid.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function organisation(string $uuid): OrganisationInterface;

	/**
	 * The organisation with a slug.
	 *
	 * @param string $slug The organisation slug.
	 *
	 * @return OrganisationInterface
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no organisation has the slug.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function organisationBySlug(string $slug): OrganisationInterface;

	/**
	 * The uuids of an organisation's parents, direct parent first.
	 *
	 * @param string $organisationUuid The organisation.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function parentChain(string $organisationUuid): array;

	/**
	 * The name of every organisation by its uuid, in name order, with no access or tenant filter.
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function organisationNames(): array;
}//end interface
