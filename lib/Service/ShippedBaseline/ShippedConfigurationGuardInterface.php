<?php

/**
 * ShippedConfigurationGuardInterface: what the schema and register import use of ShippedConfigurationGuard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

/**
 * Guarding a schema upgrade against local changes, and recording what an app shipped.
 *
 * The import steps type against this interface; ConfigurationServiceFactories
 * builds ShippedConfigurationGuard and hands it to them.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
interface ShippedConfigurationGuardInterface {

	/**
	 * What an upgrade should write for one schema, and what it could not decide.
	 *
	 * @param SchemaUpgrade        $upgrade The schema, what the instance runs and what the app now ships.
	 * @param SchemaUpgradeOptions $options The administrator's decisions and whether to record the baseline.
	 *
	 * @return array{
	 *     definition: array<string, mixed>,
	 *     baseline: array<string, mixed>|null,
	 *     guarded: bool,
	 *     applied: array<int, string>,
	 *     preserved: array<int, string>,
	 *     conflicts: array<int, array<string, mixed>>
	 * } What to write, the baseline that goes with it (null: record nothing), and what happened.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function guardUpgrade(SchemaUpgrade $upgrade, SchemaUpgradeOptions $options=new SchemaUpgradeOptions()): array;

	/**
	 * Record what an app shipped for a schema, with the release that shipped it.
	 *
	 * @param string            $slug    The schema slug.
	 * @param ShippedDefinition $shipped What the app ships, and which release.
	 *
	 * @return bool True when it was recorded.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function recordShippedSchema(string $slug, ShippedDefinition $shipped): bool;

	/**
	 * Record the conflicts an import kept local for a schema, so an administrator can decide them later.
	 *
	 * @param string            $slug      The schema slug.
	 * @param ShippedDefinition $conflicts `{conflicts: list<{path, shipped, live}>}` and the release.
	 *
	 * @return bool Whether a record was written.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function recordShippedConflicts(string $slug, ShippedDefinition $conflicts): bool;

	/**
	 * Record what an app shipped for a register, with the release that shipped it.
	 *
	 * @param string            $slug    The register slug.
	 * @param ShippedDefinition $shipped What the app ships, and which release.
	 *
	 * @return bool True when it was recorded.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function recordShippedRegister(string $slug, ShippedDefinition $shipped): bool;
}//end interface
