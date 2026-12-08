<?php
/**
 * NodeRightsMapInterface: the administrator's map of flow node type to right, as the action-rights API asks it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The node map the action-rights API reads and writes beside the action rights.
 *
 * The action-rights API (Core) publishes and changes the map; Processes runs the
 * flows that the map guards, keeps it, and binds its answer in its own wiring.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-the-action-rights-are-administered-and-published
 */
interface NodeRightsMapInterface {

	/**
	 * Every node right starts with this prefix.
	 *
	 * @var string
	 */
	public const RIGHT_PREFIX = 'flow.node.';

	/**
	 * The administrator's map of node type to right (null lifts a node's own right).
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function adminMap(): array;

	/**
	 * Store the administrator's map of node type to right.
	 *
	 * The caller MUST have checked that the user is an administrator.
	 *
	 * @param array<string, string|null> $map The map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function setAdminMap(array $map): void;

	/**
	 * Refuse unless the signed-in caller may author the new or changed inline steps of the declared actions.
	 *
	 * A schema or register save (Core) asks this before it writes; the steps
	 * become a flow the first time the action runs, so this is where their
	 * author is judged. An action whose steps are unchanged from the stored
	 * configuration is not judged, so a step an administrator declared does not
	 * block a later save by a delegated manager. Work without a signed-in user
	 * is the app itself only on the command line.
	 *
	 * @param array<string, mixed> $configuration The configuration being saved.
	 * @param array<string, mixed> $stored        The stored configuration, or [] on create.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException For the first step whose right the caller lacks.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function assertCallerMayDeclareActionSteps(array $configuration, array $stored=[]): void;
}//end interface
