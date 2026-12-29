<?php

/**
 * OpenRegister SourceRecordRecomputeJob
 *
 * Actor-forwarded background job carrying the deferred work of
 * `SourceRecordChangeListener`: recompute the golden record of every
 * reverse-FK master referenced by a changed source object.
 *
 * WHY THIS JOB EXISTS (openregister#2420). The listener used to call
 * `ObjectService::saveObject()` SYNCHRONOUSLY inside the handling of every
 * `ObjectCreated`/`Updated`/`Deleted` event — a full object write nested
 * inside another object's write, with no deferral and no coalescing, and
 * twice per update when a source was reassigned between masters. ADR-078
 * requires that work to leave the request. A synchronous fan-out of
 * `saveObject()` inside a request is the same shape that serialised every
 * object write on a live instance on 2026-08-11.
 *
 * Entries are deduped on the MASTER uuid at enqueue time, so N source objects
 * pointing at one master — the ordinary case for a reverse-FK relationship,
 * and the whole point of one — collapse into ONE recompute instead of N.
 *
 * Idempotent: `MasterRecomputeService::recompute()` reads the master fresh and
 * re-persists it, so at-least-once delivery produces the same golden record as
 * exactly-once. A master that no longer resolves is a stale no-op.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;

/**
 * Deferred reverse-FK master recompute under the forwarded actor.
 *
 * The actor forwarding (restoring entries stored aside, impersonating the
 * captured user, the captured write cause) runs through Core's
 * ActorForwardedRunInterface port.
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#4.1
 */
class SourceRecordRecomputeJob extends QueuedJob {
	/**
	 * Wire the recompute collaborator.
	 *
	 * @param ITimeFactory               $time      Time factory for the parent job class.
	 * @param ActorForwardedRunInterface $forwarded Runs the work as the actor captured with the entries.
	 * @param ObjectWriterInterface      $recompute The Core object writes, for the shared golden-record recompute.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ActorForwardedRunInterface $forwarded,
		private readonly ObjectWriterInterface $recompute,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Run the job's entries as the actor captured with them.
	 *
	 * @param mixed $argument The job argument ListenerDeferralService wrote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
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
	 * Recompute every buffered master's golden record.
	 *
	 * `MasterRecomputeService::recompute()` already swallows and logs its own
	 * failures, so one unresolvable master cannot abort the chunk.
	 *
	 * @param list<array<string, mixed>> $entries The restored deferred entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function runDeferred(array $entries): void {
		foreach ($entries as $entry) {
			$masterUuid = (string)($entry['masterUuid'] ?? '');
			if ($masterUuid === '') {
				continue;
			}

			$this->recompute->recomputeMaster(objectUuid: $masterUuid);
		}//end foreach
	}//end runDeferred()
}//end class
