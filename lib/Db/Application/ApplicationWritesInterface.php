<?php

/**
 * ApplicationWritesInterface: one role of ApplicationMapperInterface.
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
use OCP\AppFramework\Db\Entity;

/**
 * Insert an application, or update one from an array, typed by the entity class the template carries.
 *
 * @template-covariant TApplication of ApplicationInterface
 */
interface ApplicationWritesInterface {

	/**
	 * Insert a new application
	 *
	 * Creates a new application entity in the database.
	 * Automatically generates UUID if not set, sets timestamps, and applies organisation.
	 * Dispatches ApplicationCreatedEvent after successful insertion.
	 *
	 * @param Entity $entity Application entity to insert
	 *
	 * @return TApplication&Entity The inserted application with updated ID and timestamps
	 *
	 * @throws \Exception If user doesn't have create permission
	 *
	 * @psalm-return TApplication&Entity
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update an application from an array
	 *
	 * Updates an existing application entity from a data array.
	 * First retrieves the application by ID, then hydrates it with new data and updates.
	 *
	 * @param int $id The application database ID
	 * @param array<string, mixed> $data The application data as key-value pairs to update
	 *
	 * @return TApplication The updated application entity
	 *
	 * @throws DoesNotExistException If the application is not found with the given ID
	 *
	 * @psalm-return TApplication
	 */
	public function updateFromArray(int $id, array $data): ApplicationInterface;
}//end interface
