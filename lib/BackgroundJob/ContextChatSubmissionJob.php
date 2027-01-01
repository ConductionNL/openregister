<?php

/**
 * OpenRegister ContextChatSubmissionJob
 *
 * Actor-forwarded background job carrying the deferred work of
 * `ContextChatSubmissionListener`: submit an object's content to Context
 * Chat, or remove it, after the object write has returned.
 *
 * The entry carries the object's uuid and schema id, not the operation. The
 * job reads the object as it is now and acts on that state:
 *
 * - the object resolves: submit it when it is eligible (the listener removes
 *   it instead when it is no longer publicly readable);
 * - the object is gone or soft-deleted: remove its content.
 *
 * So a delete whose uuid was re-created before the job ran does not remove
 * the new object's content (the same-uuid re-create race), and at-least-once
 * delivery or a deduped create-then-update converge on the same result.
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
 *
 * @psalm-suppress UnusedClass
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\Support\ContextChatEntrySync;
use OCA\OpenRegister\BackgroundJob\Support\ContextChatSubmissionWork;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Deferred Context Chat submit or remove under the forwarded actor.
 *
 * The actor forwarding (restoring entries stored aside, impersonating the
 * captured user, the captured write cause) runs through Core's
 * ActorForwardedRunInterface port.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-entries-must-carry-every-value-that-cannot-be-re-fetched-at-job-time
 */
class ContextChatSubmissionJob extends QueuedJob {
	/**
	 * Runs the work as the actor captured with the entries.
	 *
	 * @var ActorForwardedRunInterface
	 */
	private readonly ActorForwardedRunInterface $forwarded;

	/**
	 * Logs an entry whose update failed.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Submits an entry's live object, or removes a gone one's content.
	 *
	 * @var ContextChatEntrySync
	 */
	private readonly ContextChatEntrySync $entries;

	/**
	 * Wire the collaborators.
	 *
	 * @param JobRuntime                $runtime The job runtime: scheduler clock and run log.
	 * @param ContextChatSubmissionWork $work    The forwarded-actor port and the entry sync.
	 *
	 * @return void
	 */
	public function __construct(
		JobRuntime $runtime,
		ContextChatSubmissionWork $work,
	) {
		$this->forwarded = $work->forwarded;
		$this->logger = $runtime->logger;
		$this->entries = $work->entries;
		parent::__construct(time: $runtime->time);
	}//end __construct()

	/**
	 * Run the job's entries as the actor captured with them.
	 *
	 * @param mixed $argument The job argument ListenerDeferralService wrote.
	 *
	 * @return void
	 */
	#[\Override]
	protected function run($argument): void {
		$this->forwarded->runForwarded(
			argument: $argument,
			job: self::class,
			work: fn (array $entries) => $this->runDeferred(entries: $entries)
		);
	}//end run()

	/**
	 * Submit or remove each entry's object, by its state now.
	 *
	 * One entry's failure is logged and does not abort the chunk.
	 *
	 * @param list<array<string, mixed>> $entries The restored deferred entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-deferred-entries-must-carry-every-value-that-cannot-be-re-fetched-at-job-time
	 */
	private function runDeferred(array $entries): void {
		foreach ($entries as $entry) {
			$uuid = (string)($entry['uuid'] ?? '');
			if ($uuid === '') {
				continue;
			}

			try {
				$this->entries->sync(entry: $entry, uuid: $uuid);
			} catch (Throwable $e) {
				$this->logFailure(uuid: $uuid, error: $e);
			}
		}
	}//end runDeferred()

	/**
	 * Log that one entry's Context Chat update failed; the run goes on with the next entry.
	 *
	 * @param string    $uuid  The entry's object uuid.
	 * @param Throwable $error What went wrong.
	 *
	 * @return void
	 */
	private function logFailure(string $uuid, Throwable $error): void {
		$this->logger->warning(
			message: '[ContextChatSubmissionJob] Context Chat update failed for entry',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => $uuid,
				'error' => $error->getMessage(),
			]
		);
	}//end logFailure()
}//end class
