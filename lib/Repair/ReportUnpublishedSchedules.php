<?php

/**
 * Logs the schedules an on-disk app ships that nobody has published.
 *
 * A manifest in an app's own `src/manifest.json` has no publisher, so its
 * schedules do not run. Saying so at upgrade keeps that refusal visible.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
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

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Repair\Support\ScheduleSources;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\OnDiskSchedulesInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Reports each on-disk schedule with no compiled flow as refused.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
class ReportUnpublishedSchedules implements IRepairStep {
	/**
	 * The schedules the on-disk manifests declare.
	 *
	 * @var OnDiskSchedulesInterface
	 */
	private readonly OnDiskSchedulesInterface $manifests;

	/**
	 * The compiled flows.
	 *
	 * @var ScheduleFlowStoreInterface
	 */
	private readonly ScheduleFlowStoreInterface $flows;

	/**
	 * Constructor.
	 *
	 * @param ScheduleSources $pair The schedules the on-disk manifests declare and the compiled flows.
	 * @param LoggerInterface $logger Refusals.
	 */
	public function __construct(
		ScheduleSources $pair,
		private readonly LoggerInterface $logger,
	) {
		$this->manifests = $pair->manifests;
		$this->flows = $pair->flows;
	}//end __construct()

	/**
	 * The repair step's name.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Report schedules in app manifests that nobody published';
	}//end getName()

	/**
	 * Log every on-disk schedule without a publisher.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		foreach ($this->manifests->scheduleIdsByApp() as $applicationId => $scheduleIds) {
			if ($this->flows->hasFlowsNamedFor(slug: (string)$applicationId) === false) {
				$this->refuse(messages: $this->refusals(applicationId: (string)$applicationId, scheduleIds: $scheduleIds), output: $output);
			}
		}
	}//end run()

	/**
	 * The refusal message of each of one app's schedules.
	 *
	 * @param string $applicationId The app whose schedules nobody published.
	 * @param array  $scheduleIds   The ids of its schedules.
	 *
	 * @return list<string> One message per schedule.
	 *
	 * @psalm-param list<string> $scheduleIds
	 */
	private function refusals(string $applicationId, array $scheduleIds): array {
		$messages = [];
		foreach ($scheduleIds as $scheduleId) {
			$messages[] = sprintf(
				'Schedule "%s" of app "%s" refused: nobody published it, so it has no identity to run as.',
				$scheduleId,
				$applicationId
			);
		}

		return $messages;
	}//end refusals()

	/**
	 * Log refusal messages, to the log and to the repair output.
	 *
	 * @param list<string> $messages The refusal messages.
	 * @param IOutput      $output   The repair output.
	 *
	 * @return void
	 */
	private function refuse(array $messages, IOutput $output): void {
		foreach ($messages as $message) {
			$this->logger->warning(message: '[AppHost\\Scheduling] ' . $message);
			$output->warning($message);
		}
	}//end refuse()
}//end class
