<?php

/**
 * UserServiceInterface: the part of UserService that the user controller uses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IUser;

/**
 * The methods of UserService that callers outside its component use.
 * Callers depend on this interface, not on the class.
 */
interface UserServiceInterface {

	/**
	 * Get current authenticated user
	 *
	 * @return IUser|null The current user or null if not authenticated
	 */
	public function getCurrentUser(): ?IUser;

	/**
	 * Build comprehensive user data array
	 *
	 * @param IUser $user The user object to build data for
	 *
	 * @return array The comprehensive user data array
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-compute-profile-org/tasks.md#task-3
	 */
	public function buildUserDataArray(IUser $user): array;

	/**
	 * Update user properties based on provided data
	 *
	 * @param IUser $user The user object to update
	 * @param array $data The data array containing updates
	 *
	 * @return array Result of the update operation including organization changes
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-compute-profile-org/tasks.md#task-3
	 */
	public function updateUserProperties(IUser $user, array $data): array;
}//end interface
