<?php

/**
 * IdentifierSchemeMigrationService — rewrite issued identifiers after a scheme change.
 *
 * A schema property's `x-openregister-generated` format changed; the objects
 * already carry values in the previous format. A run reads each value back
 * through the previous format, renders the same number in the current one,
 * keeps the previous value as a foreign identifier issued by this instance
 * (so a number quoted in a letter still finds the object) and writes the new
 * value. It runs in batches from a background job and records its progress.
 * One run per sequence at a time: a unique index on the running sequence
 * refuses the second, naming the first.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\IdentifierSchemeMigrationJob;
use OCA\OpenRegister\Db\IdentifierSchemeRun;
use OCP\BackgroundJob\IJobList;
use OCP\DB\Exception as DbException;

/**
 * Starts, advances and reports identifier scheme migrations.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
class IdentifierSchemeMigrationService {

	/**
	 * Objects rewritten per background job run.
	 */
	public const DEFAULT_BATCH = 100;

	/**
	 * The issuer of a previous value: this instance, by its instance id.
	 */
	public const ISSUER_PREFIX = IdentifierSchemeCarryOver::ISSUER_PREFIX;

	/**
	 * Rewrites a run's batches.
	 *
	 * @var IdentifierSchemeBatch
	 */
	private readonly IdentifierSchemeBatch $batch;

	/**
	 * Constructor.
	 *
	 * @param IdentifierSchemeMigrationStores $stores    The runs, the schema and the objects.
	 * @param IdentifierSchemeCarryOver       $carryOver Keeps each previous value findable and the counter past it.
	 * @param IJobList                        $jobList   Queues the background job.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function __construct(
		private readonly IdentifierSchemeMigrationStores $stores,
		private readonly IdentifierSchemeCarryOver $carryOver,
		private readonly IJobList $jobList,
	) {
		$this->batch = new IdentifierSchemeBatch(stores: $stores, carryOver: $carryOver);
	}//end __construct()

	/**
	 * Start rewriting a property's issued identifiers from a previous format.
	 *
	 * @param IdentifierSchemeMigrationRequest $request The register, schema, property, previous format and who starts it.
	 *
	 * @return IdentifierSchemeRun The running run, queued for the background job.
	 *
	 * @throws InvalidArgumentException When the property, the formats or the kind do not allow a rewrite.
	 * @throws IdentifierSchemeMigrationRunningException When the sequence is already being migrated.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function start(IdentifierSchemeMigrationRequest $request): IdentifierSchemeRun {
		$sequence = $this->batch->sequenceOf(request: $request);
		$running = $this->stores->runs->findRunning(sequence: $sequence);
		if ($running !== null) {
			throw new IdentifierSchemeMigrationRunningException(sequence: $sequence, running: $running);
		}

		$run = $this->insertRunning(run: $this->newRun(request: $request, sequence: $sequence));
		$this->jobList->add(IdentifierSchemeMigrationJob::class, ['run_id' => $run->getId()]);

		return $run;
	}//end start()

	/**
	 * A new running run for the request, its total counted, not yet stored.
	 *
	 * @param IdentifierSchemeMigrationRequest $request  The register, schema, property, previous format and who starts it.
	 * @param string                           $sequence The sequence the property issues from.
	 *
	 * @return IdentifierSchemeRun The run.
	 */
	private function newRun(IdentifierSchemeMigrationRequest $request, string $sequence): IdentifierSchemeRun {
		$run = new IdentifierSchemeRun();
		$run->setSequence($sequence);
		$run->setActiveSequence($sequence);
		$run->setRegisterId($request->registerId);
		$run->setSchemaId($request->schemaId);
		$run->setProperty($request->property);
		$run->setPreviousFormat(trim($request->previousFormat));
		$run->setState(IdentifierSchemeRun::STATE_RUNNING);
		$run->setTotal($this->batch->population(run: $run));
		$run->setStartedBy($request->startedBy);
		$run->setStarted(new DateTime());

		return $run;
	}//end newRun()

	/**
	 * One run, or null.
	 *
	 * @param int $id The run id.
	 *
	 * @return IdentifierSchemeRun|null
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function find(int $id): ?IdentifierSchemeRun {
		return $this->stores->runs->findById(id: $id);
	}//end find()

	/**
	 * Rewrite the run's next batch of objects.
	 *
	 * @param IdentifierSchemeRun $run       The running run.
	 * @param int                 $batchSize The objects per batch.
	 *
	 * @return bool True when another batch may remain; false once the run stopped.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function processBatch(IdentifierSchemeRun $run, int $batchSize=self::DEFAULT_BATCH): bool {
		if ($run->getState() !== IdentifierSchemeRun::STATE_RUNNING) {
			return false;
		}

		if ($this->batch->next(run: $run, batchSize: max(1, $batchSize)) === false) {
			$this->finish(run: $run, state: IdentifierSchemeRun::STATE_COMPLETED);
			return false;
		}

		return true;
	}//end processBatch()

	/**
	 * Stop a run as failed, freeing its sequence for another migration.
	 *
	 * @param IdentifierSchemeRun $run   The run.
	 * @param string              $error Why it stopped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function fail(IdentifierSchemeRun $run, string $error): void {
		$run->setLastError($error);
		$this->finish(run: $run, state: IdentifierSchemeRun::STATE_FAILED);
	}//end fail()

	/**
	 * The issuer under which this instance keeps previous values.
	 *
	 * Look an old number up with
	 * `ForeignIdentifierRegistry::resolve(issuer: previousIssuer(), value: ...)`.
	 *
	 * @return string The issuer name.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function previousIssuer(): string {
		return $this->carryOver->previousIssuer();
	}//end previousIssuer()

	/**
	 * Store a new running run; a concurrent one on the same sequence wins.
	 *
	 * @param IdentifierSchemeRun $run The run.
	 *
	 * @return IdentifierSchemeRun The stored run.
	 *
	 * @throws IdentifierSchemeMigrationRunningException When another run took the sequence first.
	 * @throws DbException When the store fails for another reason.
	 */
	private function insertRunning(IdentifierSchemeRun $run): IdentifierSchemeRun {
		try {
			return $this->stores->runs->insert($run);
		} catch (DbException $e) {
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}

			$sequence = (string)$run->getSequence();
			throw new IdentifierSchemeMigrationRunningException(
				sequence: $sequence,
				running: $this->stores->runs->findRunning(sequence: $sequence),
				previous: $e
			);
		}
	}//end insertRunning()

	/**
	 * Stop a run and free its sequence.
	 *
	 * @param IdentifierSchemeRun $run   The run.
	 * @param string              $state Completed or failed.
	 *
	 * @return void
	 */
	private function finish(IdentifierSchemeRun $run, string $state): void {
		$run->setState($state);
		$run->setActiveSequence(null);
		$run->setFinished(new DateTime());
		$this->stores->runs->update($run);
	}//end finish()
}//end class
