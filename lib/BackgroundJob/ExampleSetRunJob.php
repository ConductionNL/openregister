<?php

/**
 * OpenRegister Example Set Run Job
 *
 * Performs a check, install or removal of an example set that an admin or a
 * setup wizard queued over HTTP. It runs with no signed-in user and inside
 * ExampleSetBackgroundRun, so the installer may act as cast accounts and its
 * store reads as the system, never as the admin who asked or as Anonymous.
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
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetBackgroundRun;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * One queued example-set run.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */
class ExampleSetRunJob extends QueuedJob {
	/**
	 * Records a malformed argument.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                    $time    The clock.
	 * @param LoggerInterface                 $logger  Records a malformed argument.
	 * @param ExampleSetAdminServiceInterface $service Performs the run.
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		LoggerInterface $logger,
		private readonly ExampleSetAdminServiceInterface $service,
	) {
		$this->logger = $logger;
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Perform the queued run of the set the argument names.
	 *
	 * @param mixed $argument `{set}`.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExampleSetBackgroundRun is the process-wide background-run frame.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
	 */
	#[\Override]
	protected function run(mixed $argument): void {
		if (is_array($argument) === false || is_string($argument['set'] ?? null) === false) {
			$this->logger->warning('[ExampleSetRunJob] A run without a set was skipped');
			return;
		}

		ExampleSetBackgroundRun::inBackgroundJob(run: fn () => $this->service->runQueued(set: $argument['set']));
	}//end run()
}//end class
