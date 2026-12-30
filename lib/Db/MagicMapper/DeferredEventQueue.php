<?php

/**
 * Queue the deferred object event job once the write commits.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\BackgroundJob\IJobList;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The job-list half of the updated and deleted event deferral: adds the job
 * after the commit, with the acting user, and falls back to the inline dispatch
 * when the job cannot be added.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
 */
final class DeferredEventQueue {

	/**
	 * Constructor.
	 *
	 * @param IJobList|null   $jobList     The job list, null when it cannot be had.
	 * @param IUserSession    $userSession The acting user, who travels with the job.
	 * @param LoggerInterface $logger      For a deferral that falls back to inline.
	 */
	public function __construct(
		private readonly ?IJobList $jobList,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a job list is there to queue on.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function available(): bool {
		return $this->jobList !== null;
	}//end available()

	/**
	 * Queue the job once the write commits; when adding it fails, log and dispatch inline.
	 *
	 * @param array<string, mixed> $argument The job argument without the acting user; carries the `uuid`. Gains `quiet`
	 *                                       for a write inside the quiet-write scope.
	 * @param callable             $inline   The inline dispatch, for a queueing failure after the commit.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AfterCommitQueue is the write transaction's ambient queue; a static call is how every writer reaches it.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function afterCommit(array $argument, callable $inline): void {
		// A job has no session and reads are organisation-filtered against
		// the session user: without the actor every listener sees nothing.
		$argument['user'] = ($this->userSession->getUser()?->getUID() ?? '');
		// The job runs outside the quiet scope, so a quiet write's event says so in its argument.
		$quiet = new QuietWrites();
		if ($quiet->active() === true) {
			$argument['quiet'] = true;
			$inline = static fn (): mixed => $quiet->during(operation: $inline);
		}


		if ($this->jobList === null) {
			$inline();
			return;
		}

		(new AfterCommitQueue())->defer(function () use ($argument, $inline): void {
			$this->enqueueOrRunInline(argument: $argument, inline: $inline);
		});
	}//end afterCommit()

	/**
	 * Queue the deferred event job; run the listeners inline when the queue refuses it.
	 *
	 * @param array<string, mixed> $argument The job argument, the actor included.
	 * @param callable $inline Runs the listeners in this request.
	 *
	 * @return void
	 */
	private function enqueueOrRunInline(array $argument, callable $inline): void {
		try {
			$this->jobList?->add(JobHandles::DEFERRED_OBJECT_EVENT, $argument);
		} catch (Throwable $e) {
			$this->logFallback(error: $e, uuid: (string)($argument['uuid'] ?? ''));
			$inline();
		}
	}//end enqueueOrRunInline()

	/**
	 * Log that a deferral falls back to the inline dispatch.
	 *
	 * @param Throwable $error The failure.
	 * @param string    $uuid  The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md#requirement-an-update-or-delete-event-can-run-after-the-response-with-the-state-before-the-write
	 */
	public function logFallback(Throwable $error, string $uuid): void {
		$this->logger->warning(
			message: '[MagicMapper] Could not defer an object event; dispatching inline instead: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid]
		);
	}//end logFallback()
}//end class
