<?php

/**
 * ConfigurationFinderInterface: one role of ConfigurationMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Db\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Configuration;

use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Find one configuration by id or source url, or the configurations of one app.
 *
 * A role of {@see \OCA\OpenRegister\Db\ConfigurationMapperInterface}, which extends it.
 */
interface ConfigurationFinderInterface {

	/**
	 * Find a configuration by its ID.
	 *
	 * @param integer $id            Configuration ID.
	 * @param boolean $_multitenancy Whether to apply multi-tenancy rules.
	 *
	 * @return Configuration The configuration entity.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An interface contract other apps implement and call by name.
	 */
	public function find(int $id, bool $_multitenancy = true): Configuration;

	/**
	 * Find a configuration by source URL.
	 *
	 * @param string  $sourceUrl    Source URL to search for.
	 * @param boolean $systemLookup When true, bypass the organisation filter.
	 *
	 * @return Configuration|null The configuration, or null if not found.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An interface contract other apps implement and call by name.
	 */
	public function findBySourceUrl(string $sourceUrl, bool $systemLookup = false): ?Configuration;

	/**
	 * Find configurations by app.
	 *
	 * @param string  $app          App identifier.
	 * @param integer $limit        Maximum number of results.
	 * @param integer $offset       Offset for pagination.
	 * @param boolean $systemLookup When true, bypass the organisation filter.
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) An interface contract other apps implement and call by name.
	 */
	public function findByApp(string $app, int $limit = 50, int $offset = 0, bool $systemLookup = false): array;

	/**
	 * A page of an app's configurations within the active organisation.
	 *
	 * @param string    $app   App identifier.
	 * @param ListQuery $query The page: limit and offset.
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @spec exclude ADR-011 ListQuery variant of findByApp(), no capability of its own
	 */
	public function findByAppInOrganisation(string $app, ListQuery $query): array;

	/**
	 * A page of an app's configurations in every organisation (global platform lookup).
	 *
	 * @param string    $app   App identifier.
	 * @param ListQuery $query The page: limit and offset.
	 *
	 * @return Configuration[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Configuration>
	 *
	 * @spec exclude ADR-011 ListQuery variant of findByApp(), no capability of its own
	 */
	public function findByAppAcrossOrganisations(string $app, ListQuery $query): array;
}//end interface
