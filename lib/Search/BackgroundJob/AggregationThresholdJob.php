<?php

/**
 * OpenRegister AggregationThresholdJob
 *
 * Actor-forwarded background job carrying the deferred work of
 * AggregationThresholdListener (created/updated/transitioned events):
 * re-evaluates threshold-typed `x-openregister-notifications` by running
 * their aggregations fresh and dispatching on rising-edge crossings.
 *
 * Entries are deduped per (register, schema) at enqueue time, so a bulk
 * save of N objects of one schema triggers ONE evaluation instead of N.
 * Idempotent: the aggregation is recomputed against current data and the
 * rising-edge dedup lives in the distributed state cache, exactly as the
 * inline evaluation. Delete events stay inline in the listener — a
 * hard-deleted object cannot be re-fetched here, and delete-driven
 * crossings (`lt`/`lte` rules) would be silently lost.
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

namespace OCA\OpenRegister\Search\BackgroundJob;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealingProcess;
use OCA\OpenRegister\Search\BackgroundJob\Support\AggregationThresholdServices;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Deferred threshold-notification evaluation under the forwarded actor.
 *
 * The actor forwarding (restoring entries stored aside, impersonating the
 * captured user, the captured write cause) runs through Core's
 * ActorForwardedRunInterface port.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class AggregationThresholdJob extends QueuedJob {
	/**
	 * Wire the evaluation collaborators.
	 *
	 * @param ITimeFactory                 $time       Time factory for the parent job class.
	 * @param ActorForwardedRunInterface   $forwarded  Runs the work as the actor captured with the entries.
	 * @param LoggerInterface              $logger     Logs an entry whose evaluation failed.
	 * @param AggregationThresholdServices $evaluation Entry re-fetch, schema lookup and threshold evaluation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly ActorForwardedRunInterface $forwarded,
		private readonly LoggerInterface $logger,
		private readonly AggregationThresholdServices $evaluation,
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
	 * Evaluate thresholds for every live entry's schema.
	 *
	 * Per-entry failures are logged and do not abort the chunk.
	 *
	 * @param list<array<string, mixed>> $entries The restored deferred entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function runDeferred(array $entries): void {
		$evaluate = fn () => $this->evaluateEntries(entries: $entries);
		if ($this->evaluation->processAudit === null) {
			$evaluate();
			return;
		}

		$this->evaluation->processAudit->run(run: new RevealingProcess(process: 'aggregation', runId: Uuid::v4()->toRfc4122()), operation: $evaluate);
	}//end runDeferred()

	/**
	 * Evaluate thresholds for every entry whose object still resolves; per-entry failures are logged.
	 *
	 * Each entry is re-fetched right before it is handled; an entry whose
	 * object is gone or soft-deleted is stale and skipped.
	 *
	 * @param list<array<string, mixed>> $entries The restored deferred entries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	private function evaluateEntries(array $entries): void {
		foreach ($entries as $entry) {
			$object = $this->evaluation->resolver->resolve(entry: $entry);
			if ($object !== null) {
				$this->evaluateEntry(entry: $entry, object: $object);
			}
		}
	}//end evaluateEntries()

	/**
	 * Evaluate the thresholds of one resolved entry; a failure is logged and the run goes on.
	 *
	 * @param array<string, mixed> $entry  The deferred entry, with its schema and uuid.
	 * @param ObjectEntity         $object The object the entry resolved to.
	 *
	 * @return void
	 */
	private function evaluateEntry(array $entry, ObjectEntity $object): void {
		try {
			// System read: the definition serves this step's own work (register-schema-read-rbac).
			$schema = $this->evaluation->schemaMapper->find((string)($entry['schema'] ?? ''), _rbac: false);
			$this->evaluation->evaluator->evaluateSchema(schema: $schema, object: $object);
		} catch (\Throwable $e) {
			$this->logFailure(entry: $entry, error: $e);
		}
	}//end evaluateEntry()

	/**
	 * Log that one entry's threshold evaluation failed.
	 *
	 * @param array<string, mixed> $entry The deferred entry, with its schema and uuid.
	 * @param \Throwable           $error What went wrong.
	 *
	 * @return void
	 */
	private function logFailure(array $entry, \Throwable $error): void {
		$this->logger->warning(
			message: '[AggregationThresholdJob] Threshold evaluation failed for entry',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'uuid' => ($entry['uuid'] ?? null),
				'schema' => ($entry['schema'] ?? null),
				'error' => $error->getMessage(),
			]
		);
	}//end logFailure()
}//end class
