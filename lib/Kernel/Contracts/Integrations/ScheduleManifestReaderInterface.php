<?php
/**
 * ScheduleManifestReaderInterface: an app's manifest schedules and the flow node each one runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor;

/**
 * Reads the schedules a published manifest declares and maps each to its flow node.
 *
 * The schedule sync (Processes) compiles the flows; Integrations parses the
 * manifest, checks cron expressions and owns the closed action-to-node map, and
 * binds its reader in its own wiring.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
interface ScheduleManifestReaderInterface {

	/**
	 * The manifest's structurally valid schedules and a diagnostic per rejected entry.
	 *
	 * @param string               $applicationId The owning application identifier.
	 * @param array<string, mixed> $manifest      The published manifest.
	 *
	 * @return array{schedules: array<int, ScheduleDescriptor>, diagnostics: array<int, string>} The schedules and diagnostics.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	public function read(string $applicationId, array $manifest): array;

	/**
	 * The flow node a schedule compiles to, or null when its action or argument is not allowed.
	 *
	 * @param ScheduleDescriptor $schedule The schedule.
	 *
	 * @return array{type: string, config: array<string, string>}|null The node, or null.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	public function flowNode(ScheduleDescriptor $schedule): ?array;
}//end interface
