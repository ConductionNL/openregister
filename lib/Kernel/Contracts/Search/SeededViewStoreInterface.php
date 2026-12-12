<?php

/**
 * SeededViewStoreInterface: the saved-view writes an example set makes.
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
use OCA\OpenRegister\Search\Service\ViewEdit;

/**
 * Writes, finds and deletes the saved views an example set declares, through Search's own store.
 *
 * Each method is the view service or view mapper call the example set made before, so
 * validation, access checks and failures are unchanged. Search keeps the entity and the store.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-declare-saved-views-for-the-sets-own-accounts
 */
interface SeededViewStoreInterface {

	/**
	 * Create a view from an edit and give it this uuid.
	 *
	 * The view service creates the view; the mapper then stores it again under the uuid.
	 *
	 * @param ViewEdit $edit The view's definition, audience and alert.
	 * @param string   $uuid The uuid the view keeps.
	 *
	 * @return ViewInterface The stored view.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function createWithUuid(ViewEdit $edit, string $uuid): ViewInterface;

	/**
	 * Revise a stored view to an edit, through the view service.
	 *
	 * @param string   $id   The view's id or uuid.
	 * @param ViewEdit $edit The view's definition, audience and alert.
	 *
	 * @return ViewInterface The revised view.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function revise(string $id, ViewEdit $edit): ViewInterface;

	/**
	 * The stored view with this id or uuid, whatever organisation holds it, without access checks.
	 *
	 * @param string $id The view's id or uuid.
	 *
	 * @return ViewInterface The view.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no view has this id.

	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-seeded-view-keeps-its-uuid
	 */
	public function findUnscoped(string $id): ViewInterface;

	/**
	 * Delete a stored view.
	 *
	 * @param ViewInterface $view A view this store handed out.
	 *
	 * @return ViewInterface The deleted view.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-the-views-a-set-wrote
	 */
	public function delete(ViewInterface $view): ViewInterface;
}//end interface
