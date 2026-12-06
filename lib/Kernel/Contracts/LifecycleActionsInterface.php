<?php
/**
 * LifecycleActionsInterface: the lifecycle moves an object may make now.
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
 * Answers which declared transitions an object's current state allows.
 *
 * A consuming app asks BEFORE a side effect it cannot take back (asking a
 * trust service to sign, sending a letter), so it can refuse the move by the
 * schema's own `x-openregister-lifecycle` instead of a copy of the table. The
 * answer is the one the transitions endpoint gives the client; the save still
 * enforces the move on its own.
 *
 * It answers AS THE ACTING USER: an object that user may not read is not found,
 * and with no user in the session (a background job) that is every object a
 * user session would be needed for. A job asks inside its own system context,
 * or lets the save refuse.
 */
interface LifecycleActionsInterface {

	/**
	 * The actions whose `from` includes the object's current lifecycle state.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 *
	 * @return list<array<string, mixed>> Each entry carries at least `action` and `to`; empty when the
	 *                                    schema declares no lifecycle.
	 *
	 * @throws \Exception When the object cannot be found or the caller may not read it.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-consuming-app-asks-which-moves-an-object-may-make
	 */
	public function availableActions(string $objectId): array;
}//end interface
