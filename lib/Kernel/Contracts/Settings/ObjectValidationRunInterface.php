<?php

/**
 * ObjectValidationRunInterface: one role of AppSettingsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Settings;

use OCA\OpenRegister\Kernel\Contracts\MassValidationRequest;

/**
 * Validate objects in bulk from the settings page: a requested batch, or every object.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface}, which extends it.
 */
interface ObjectValidationRunInterface {

	/**
	 * Mass validate objects by re-saving them to trigger business logic
	 *
	 * Re-saves all objects in the system to ensure all business logic
	 * is triggered and objects are properly processed according to current rules.
	 *
	 * @param MassValidationRequest $request How many objects (0 = all), the batch size, the mode
	 *                                       ('serial' or 'parallel') and whether all errors are collected.
	 *
	 * @return array Mass validation results
	 *
	 * @throws \Exception If mass validation operation fails.
	 */
	public function massValidate(MassValidationRequest $request): array;

	/**
	 * Validate all objects in the system
	 *
	 * Triggers validation logic for all objects without re-saving them.
	 * This is a lighter-weight operation compared to massValidate.
	 *
	 * @return array Validation results
	 *
	 * @throws \Exception If validation operation fails.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-settings-mgmt/tasks.md#task-4
	 */
	public function validateAllObjects(): array;
}//end interface
