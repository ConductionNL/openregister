<?php
/**
 * CasePlanSeedInterface: realising a declared case plan on an object.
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

/**
 * Seeded case plans, for an area above Processes that ships example or seed data.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
interface CasePlanSeedInterface {

	/**
	 * Ensure the plan items a definition declares on a case object, as the system for an app.
	 *
	 * The definition is the plan's `settings` and nested `items`; an optional `history` list (entries
	 * `{item, from?, to, at, actor?, reason?}`) rides along under `history` and is not part of the plan.
	 *
	 * @param string               $caseUuid   The object the plan is on.
	 * @param array<string, mixed> $definition The plan definition, with its optional history.
	 * @param string               $app        The app that realises the plan, recorded as the acting system.
	 *
	 * @return array<string, string> The key of every item this call created => the uuid of the task that realises it, '' when no task does.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such object.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function realise(string $caseUuid, array $definition, string $app): array;
}//end interface
