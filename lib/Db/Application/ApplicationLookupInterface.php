<?php

/**
 * ApplicationLookupInterface: one role of ApplicationMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Application
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Application;

use OCA\OpenRegister\Kernel\Contracts\ApplicationInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

/**
 * Find one application, or list them, typed by the entity class the template carries.
 *
 * @template-covariant TApplication of ApplicationInterface
 */
interface ApplicationLookupInterface {

	/**
	 * Find an application by its ID
	 *
	 * Retrieves a single application entity by database ID.
	 * Applies RBAC permission checks and organisation filtering.
	 *
	 * @param int $id Application database ID
	 *
	 * @return TApplication The application entity
	 *
	 * @throws DoesNotExistException If application not found with the given ID
	 * @throws MultipleObjectsReturnedException If multiple applications found (should not happen)
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return TApplication
	 */
	public function find(int $id): ApplicationInterface;

	/**
	 * Find all applications
	 *
	 * Retrieves all applications with optional pagination and filtering.
	 * Results are ordered by creation date (newest first).
	 * Automatically applies organisation filtering for multi-tenancy.
	 *
	 * @param int|null $limit Maximum number of results to return (null for all)
	 * @param int|null $offset Number of results to skip for pagination (null for no offset)
	 * @param array<string, mixed> $filters Filter conditions as key-value pairs (default: empty array)
	 *
	 * @return TApplication[]
	 *
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @psalm-return list<TApplication>
	 */
	public function findAll(
		?int $limit = null,
		?int $offset = null,
		array $filters = [],
	): array;
}//end interface
