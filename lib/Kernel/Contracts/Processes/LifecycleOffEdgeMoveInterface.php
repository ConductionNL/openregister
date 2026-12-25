<?php
/**
 * LifecycleOffEdgeMoveInterface: moving an object to a known state its declared transitions do not reach.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * An audited move off the declared transitions, for an app that checked its caller itself.
 *
 * Writes only the lifecycle field, as the system for the calling app, to a
 * state the lifecycle knows. No guard, no action and no ObjectTransitionedEvent
 * run; the audit row carries `offEdge` with the app and the reason. Never
 * reachable from the HTTP API: call it only after your own code checked the
 * caller (for example an administrator correcting a stuck case).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
interface LifecycleOffEdgeMoveInterface {

	/**
	 * Move an object to a known state without judging the move against its transitions.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 * @param string $toState  The state to move to; it must be one the lifecycle knows.
	 * @param string $app      The id of the app that checked the caller.
	 * @param string $reason   Why the object is moved, recorded on the audit row.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws \OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException When the object has no
	 *         lifecycle, the state is unknown or current, or the app or reason is empty.
	 * @throws \OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException When the object does not exist.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function moveOffTheEdges(string $objectId, string $toState, string $app, string $reason): ObjectEntity;

	/**
	 * Move an object to a known state together with the fields that change with it.
	 *
	 * An import that writes a case of another case type writes the new type and that type's
	 * state at once. The state is judged against the lifecycle of the object as it will be,
	 * with `with` laid over the stored fields, and the move saves those fields with the state.
	 * Without `with` this is {@see self::moveOffTheEdges()}.
	 *
	 * @param string                                                                       $objectId Object id, uuid or slug.
	 * @param array{toState: string, app: string, reason: string, with?: array<string, mixed>} $move     The state, the app that
	 *        checked the caller, the reason for the audit row, and the fields that change with the state.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws \OCA\OpenRegister\Exception\LifecycleOffEdgeRefusedException When the object has no
	 *         lifecycle, the state is unknown or current, or the app or reason is empty.
	 * @throws \OCA\OpenRegister\Exception\LifecycleSubjectNotFoundException When the object does not exist.
	 *
	 * @spec openspec/changes/lifecycle-import-moves-with-its-fields/specs/object-lifecycle/spec.md
	 */
	public function moveOffTheEdgesWith(string $objectId, array $move): ObjectEntity;
}//end interface
