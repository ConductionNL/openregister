<?php

/**
 * ViewSeedInterface: saved views another area writes from declared data, under a uuid it chooses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

use OCA\OpenRegister\Kernel\Contracts\ViewInterface;

/**
 * Writes, rewrites, reads and deletes a saved view by a uuid the caller chooses.
 *
 * The example-set view rows (Configuration) ask; Search keeps the view
 * service, which validates a view's presentation and alert, and the view
 * store. The declared data carries the view fields an example set may write
 * (name, description, owner, isPublic, query, presentation, alert,
 * sharedWith); the caller checks them first. Each call runs in the caller's
 * user context, so a caller acting as the view's owner writes in the owner's
 * organisation.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
interface ViewSeedInterface {

	/**
	 * Create the view the data declares, through the view service, and store it under the uuid.
	 *
	 * @param string               $uuid The uuid the view is stored under.
	 * @param array<string, mixed> $data The declared view fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function seed(string $uuid, array $data): void;

	/**
	 * Revise the view under the uuid to what the data declares, through the view service.
	 *
	 * @param string               $uuid The view's uuid.
	 * @param array<string, mixed> $data The declared view fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function reseed(string $uuid, array $data): void;

	/**
	 * The view under the uuid, read without access or organisation checks; null when there is none.
	 *
	 * @param string $uuid The view's uuid.
	 *
	 * @return ViewInterface|null The stored view.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function stored(string $uuid): ?ViewInterface;

	/**
	 * Delete the view under the uuid, read without access or organisation checks; the store's write guard applies.
	 *
	 * @param string $uuid The view's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
	 */
	public function remove(string $uuid): void;
}//end interface
