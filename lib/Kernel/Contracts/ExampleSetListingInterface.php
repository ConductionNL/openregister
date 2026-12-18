<?php

/**
 * ExampleSetListingInterface: list the story example sets the enabled apps ship.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The read side of the example-set admin service, as a Kernel port so the setup
 * status document can list the sets without depending on the Configuration area.
 * Implemented by ExampleSetAdminService.
 */
interface ExampleSetListingInterface {

	/**
	 * Every set an enabled app ships, with its apps, whether it is loaded and its last run.
	 *
	 * @return array<int, array{id: string, apps: array<int, string>, loaded: bool, run: array<string, mixed>|null}>
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	public function sets(): array;
}//end interface
