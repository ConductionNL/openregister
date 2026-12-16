<?php

/**
 * OpenRegister ForwardedJobRunner
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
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

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The actor-forwarding run of ActorForwardedJob, offered to jobs outside Core.
 *
 * Never queued itself: a job outside Core extends QueuedJob and hands its
 * argument and its work to runForwarded(), which runs it exactly as an
 * ActorForwardedJob subclass would run its runDeferred().
 */
final class ForwardedJobRunner extends ActorForwardedJob implements ActorForwardedRunInterface {
	/**
	 * The work of the run in progress.
	 *
	 * @var (callable(list<array<string, mixed>>): void)|null
	 */
	private $work = null;

	/**
	 * The job class of the run in progress, named in the log lines.
	 *
	 * @var string
	 */
	private string $job = self::class;

	/**
	 * Wire the actor plumbing.
	 *
	 * @param ITimeFactory            $time  Time factory for the parent job class.
	 * @param ActorForwardingServices $actor The identity plumbing the work runs as.
	 *
	 * @return void
	 */
	public function __construct(ITimeFactory $time, ActorForwardingServices $actor) {
		parent::__construct(
			time: $time,
			userSession: $actor->userSession,
			userManager: $actor->userManager,
			organisation: $actor->organisation,
			logger: $actor->logger,
			entryStore: $actor->entryStore
		);
	}//end __construct()

	/**
	 * Run one job argument's deferred entries as the actor captured with them.
	 *
	 * @param mixed                                       $argument The queued job's argument.
	 * @param string                                      $job      The job class, named in the log lines.
	 * @param callable(list<array<string, mixed>>): void $work     The job's work, given the restored entries.
	 *
	 * @return void
	 */
	#[\Override]
	public function runForwarded(mixed $argument, string $job, callable $work): void {
		$previousWork = $this->work;
		$previousJob  = $this->job;
		$this->work   = $work;
		$this->job    = $job;
		try {
			$this->run(argument: $argument);
		} finally {
			$this->work = $previousWork;
			$this->job  = $previousJob;
		}
	}//end runForwarded()

	/**
	 * The job class whose work is running.
	 *
	 * @return string
	 */
	#[\Override]
	protected function jobName(): string {
		return $this->job;
	}//end jobName()

	/**
	 * Hand the restored entries to the work of the run in progress.
	 *
	 * @param DeferredListenerContext $context The captured dispatch-time context.
	 *
	 * @return void
	 */
	#[\Override]
	protected function runDeferred(DeferredListenerContext $context): void {
		if ($this->work !== null) {
			($this->work)(array_values($context->getEntries()));
		}
	}//end runDeferred()
}//end class
