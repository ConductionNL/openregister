<?php

/**
 * OpenRegister AppHost: reads a manifest's schedules and their flow nodes for the schedule sync.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Scheduling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Scheduling;

use OCA\OpenRegister\Kernel\Contracts\Integrations\ScheduleManifestReaderInterface;

/**
 * Parses a manifest with cron checking and answers each schedule's flow node.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ScheduleManifest::fromManifest is its named constructor.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
final class ScheduleManifestReader implements ScheduleManifestReaderInterface {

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
	#[\Override]
	public function read(string $applicationId, array $manifest): array {
		$parsed = ScheduleManifest::fromManifest(
			applicationId: $applicationId,
			manifest: $manifest,
			cron: new CronScheduleEvaluator()
		);

		return [
			'schedules' => $parsed->schedules,
			'diagnostics' => $parsed->diagnostics,
		];
	}//end read()

	/**
	 * The flow node a schedule compiles to, or null when its action or argument is not allowed.
	 *
	 * @param ScheduleDescriptor $schedule The schedule.
	 *
	 * @return array{type: string, config: array<string, string>}|null The node, or null.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	#[\Override]
	public function flowNode(ScheduleDescriptor $schedule): ?array {
		return (new ScheduleActionNodes())->flowNode(schedule: $schedule);
	}//end flowNode()
}//end class
