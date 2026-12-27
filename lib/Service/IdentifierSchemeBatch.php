<?php

/**
 * IdentifierSchemeBatch — rewrite the next batch of a scheme migration run.
 *
 * Counts a run's objects, fetches the next batch past the processed ones and rewrites each, tallying the outcomes on the run.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\IdentifierSchemeRun;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * One batch of a scheme migration run.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierSchemeBatch {

	/**
	 * Rewrites one object.
	 *
	 * @var IdentifierObjectRewrite
	 */
	private readonly IdentifierObjectRewrite $rewrite;

	/**
	 * Constructor.
	 *
	 * @param IdentifierSchemeMigrationStores $stores    The runs, the schema and the objects.
	 * @param IdentifierSchemeCarryOver       $carryOver Keeps each previous value findable and the counter past it.
	 */
	public function __construct(
		private readonly IdentifierSchemeMigrationStores $stores,
		IdentifierSchemeCarryOver $carryOver,
	) {
		$this->rewrite = new IdentifierObjectRewrite(stores: $stores, carryOver: $carryOver);
	}//end __construct()

	/**
	 * The sequence the request's property issues from, once both its formats allow a rewrite.
	 *
	 * @param IdentifierSchemeMigrationRequest $request The register, schema, property and previous format.
	 *
	 * @return string The sequence.
	 *
	 * @throws InvalidArgumentException When the property, the formats or the kind do not allow a rewrite.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function sequenceOf(IdentifierSchemeMigrationRequest $request): string {
		$declarations = new IdentifierSchemeDeclarations(schema: $this->stores->schemas->find($request->schemaId), property: $request->property);
		$current      = $declarations->current();
		$declarations->previous(previousFormat: $request->previousFormat);

		return $current->sequence();
	}//end sequenceOf()

	/**
	 * Rewrite the run's next batch; false when no object is left.
	 *
	 * @param IdentifierSchemeRun $run       The running run.
	 * @param int                 $batchSize The objects per batch, at least 1.
	 *
	 * @return bool True when a batch was rewritten.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function next(IdentifierSchemeRun $run, int $batchSize): bool {
		$pass    = $this->passFor(run: $run);
		$objects = $this->nextBatch(run: $run, batchSize: $batchSize);
		if ($objects === []) {
			return false;
		}

		$this->rewriteBatch(pass: $pass, objects: $objects);

		return true;
	}//end next()

	/**
	 * The objects of the schema when the run starts, 0 when they cannot be counted.
	 *
	 * @param IdentifierSchemeRun $run The run.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function population(IdentifierSchemeRun $run): int {
		try {
			return $this->stores->objects->count(config: ['filters' => self::filters(run: $run)]);
		} catch (Throwable) {
			return 0;
		}
	}//end population()

	/**
	 * The run with its schema and the property's current and previous declarations.
	 *
	 * @param IdentifierSchemeRun $run The running run.
	 *
	 * @return IdentifierSchemePass The pass.
	 */
	private function passFor(IdentifierSchemeRun $run): IdentifierSchemePass {
		$schema   = $this->stores->schemas->find((int)$run->getSchemaId());
		$property = (string)$run->getProperty();

		$declarations = new IdentifierSchemeDeclarations(schema: $schema, property: $property);

		return new IdentifierSchemePass(
			run: $run,
			schema: $schema,
			current: $declarations->current(),
			previous: $declarations->previous(previousFormat: (string)$run->getPreviousFormat())
		);
	}//end passFor()

	/**
	 * The run's next objects, in id order after those already visited.
	 *
	 * @param IdentifierSchemeRun $run       The run.
	 * @param int                 $batchSize The batch size.
	 *
	 * @return ObjectEntity[]
	 */
	private function nextBatch(IdentifierSchemeRun $run, int $batchSize): array {
		$found = $this->stores->objects->findAll(
			config: [
				'limit'   => $batchSize,
				'offset'  => $run->getProcessed(),
				'sort'    => ['id' => 'ASC'],
				'filters' => self::filters(run: $run),
			],
			_rbac: false,
			_multitenancy: false
		);

		return array_values(array_filter($found, static fn ($candidate): bool => $candidate instanceof ObjectEntity));
	}//end nextBatch()

	/**
	 * The register and schema filter of a run.
	 *
	 * @param IdentifierSchemeRun $run The run.
	 *
	 * @return array{register: int, schema: int}
	 */
	private static function filters(IdentifierSchemeRun $run): array {
		return ['register' => (int)$run->getRegisterId(), 'schema' => (int)$run->getSchemaId()];
	}//end filters()

	/**
	 * Rewrite one batch, tally each outcome and store the run's progress.
	 *
	 * @param IdentifierSchemePass $pass    The run and its two declarations.
	 * @param list<ObjectEntity>   $objects The batch.
	 *
	 * @return void
	 */
	private function rewriteBatch(IdentifierSchemePass $pass, array $objects): void {
		foreach ($objects as $object) {
			$this->tally(run: $pass->run, outcome: $this->rewrite->rewrite(pass: $pass, object: $object));
		}

		$pass->run->setProcessed($pass->run->getProcessed() + count($objects));
		$this->stores->runs->update($pass->run);
	}//end rewriteBatch()

	/**
	 * Count one object's outcome on the run.
	 *
	 * @param IdentifierSchemeRun $run     The run.
	 * @param string              $outcome `rewritten`, `skipped` or `failed`.
	 *
	 * @return void
	 */
	private function tally(IdentifierSchemeRun $run, string $outcome): void {
		match ($outcome) {
			'rewritten' => $run->setRewritten($run->getRewritten() + 1),
			'failed' => $run->setFailed($run->getFailed() + 1),
			default => $run->setSkipped($run->getSkipped() + 1),
		};
	}//end tally()
}//end class
