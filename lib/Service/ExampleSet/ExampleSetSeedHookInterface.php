<?php

/**
 * OpenRegister Example Set Seed Hook Interface
 *
 * The shape of an app's seed hook: content an app keeps outside OpenRegister
 * (its own tables), applied and reverted as part of an example set. A hook
 * need not implement this interface (an app may not depend on OpenRegister's
 * classes); OpenRegister only calls the two methods it declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * An app's seed: applied with the set's accounts, reverted with what it recorded.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
 */
interface ExampleSetSeedHookInterface {
	/**
	 * Apply a seed. Called on every install and refresh, so it must be idempotent.
	 *
	 * @param string               $seed    The seed id the fragment names.
	 * @param array<string, mixed> $options The fragment's options for the seed, plus `accounts` (the set's people:
	 *                                      cast key to account id) and, when the run has one, `password`.
	 *
	 * @return array<string, mixed> What this call created, for revert(); [] when it created nothing.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function apply(string $seed, array $options): array;

	/**
	 * Revert what one apply() call recorded.
	 *
	 * @param string               $seed   The seed id.
	 * @param array<string, mixed> $record What apply() returned.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-fragment-may-name-an-app-seed-hook
	 */
	public function revert(string $seed, array $record): void;
}//end interface
