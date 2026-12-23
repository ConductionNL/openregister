<?php

/**
 * OpenRegister Example Set Config Trigger Job
 *
 * Every five minutes, installs the example sets system config names when
 * their entry changed (ExampleSetConfigTrigger). It only queues runs; the
 * installs themselves run in ExampleSetRunJob, as a wizard's do.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigTrigger;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The cron leg of the system-config example-set trigger.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
 */
class ExampleSetConfigTriggerJob extends TimedJob {
	/**
	 * Records a failed tick.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime              $runtime The clock and logger.
	 * @param ExampleSetConfigTrigger $trigger Compares the config with what was applied.
	 *
	 * @return void
	 */
	public function __construct(
		JobRuntime $runtime,
		private readonly ExampleSetConfigTrigger $trigger,
	) {
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: 300);
	}//end __construct()

	/**
	 * Queue the changed sets.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's job contract.
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
	 */
	#[\Override]
	protected function run(mixed $argument): void {
		try {
			$report = $this->trigger->tick();
		} catch (Throwable $e) {
			$this->logger->error('[ExampleSetConfigTriggerJob] The example-set config trigger failed', ['exception' => $e->getMessage()]);
			return;
		}

		foreach ($report as $set => $outcome) {
			$this->logger->info('[ExampleSetConfigTriggerJob] Configured example set: '.$outcome, ['set' => $set]);
		}
	}//end run()
}//end class
