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
	/**
	 * Which of these item keys still have their item on the case.
	 *
	 * @param string            $caseUuid The uuid of the object the plan is on.
	 * @param array<int, string> $itemKeys The item keys an earlier realise() created.
	 *
	 * @return array<int, string> The keys of those items still there.
	 *
	 * @throws \Throwable When the items cannot be read.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function realisedKeys(string $caseUuid, array $itemKeys): array;

	/**
	 * Delete the case's items with these keys, the newest first, each after the task that realises it.
	 *
	 * @param string            $caseUuid The uuid of the object the plan is on.
	 * @param array<int, string> $itemKeys The item keys an earlier realise() created.
	 *
	 * @return void
	 *
	 * @throws \Throwable When an item or its task cannot be deleted; a task already gone is no failure.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function unrealise(string $caseUuid, array $itemKeys): void;
}//end interface
