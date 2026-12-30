<?php

/**
 * Reads an object-read step's objects as the run owner.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Resolves the step's run once, then reads each item's objects under the owner's RBAC.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
final class ObjectReadReader {

	/**
	 * Builds each item's query.
	 *
	 * @var ObjectReadQueries
	 */
	private readonly ObjectReadQueries $queries;

	/**
	 * Constructor.
	 *
	 * @param ObjectNodeSources    $sources      The object service and the register and schema mappers.
	 * @param ObjectReadOwner      $owner        Resolves the user the read acts as.
	 * @param FlowNodePresentation $presentation Translations for the refusals.
	 */
	public function __construct(
		private readonly ObjectNodeSources $sources,
		private readonly ObjectReadOwner $owner,
		private readonly FlowNodePresentation $presentation,
	) {
		$this->queries = new ObjectReadQueries(presentation: $presentation);
	}//end __construct()

	/**
	 * The step's run: its owner, register and schema, resolved once for every item.
	 *
	 * @param NodeInvocation $step The items, the step configuration and the run metadata.
	 *
	 * @return ObjectReadRun
	 *
	 * @throws RuntimeException When the run has no resolvable owner.
	 * @throws UnexpectedValueException When the register or schema does not resolve.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function readRun(NodeInvocation $step): ObjectReadRun {
		$owner    = $this->owner->resolve(context: $step->context);
		$targets  = new ObjectReadTargets(sources: $this->sources, presentation: $this->presentation);
		$register = $targets->resolveRegister(config: $step->config);
		return new ObjectReadRun(
			step: $step,
			owner: $owner,
			register: $register,
			schema: $targets->resolveSchema(config: $step->config, register: $register)
		);
	}//end readRun()

	/**
	 * One item's objects: its query built from the item, read as the run owner.
	 *
	 * @param ObjectReadRun $run  The step's run.
	 * @param array         $json The item's record.
	 *
	 * @return array<int, array> The matched objects, as plain records.
	 *
	 * @throws RuntimeException When a filter placeholder renders empty, or the read itself fails.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function recordsFor(ObjectReadRun $run, array $json): array {
		return $this->read(query: $this->queries->queryFor(run: $run, json: $json), run: $run);
	}//end recordsFor()

	/**
	 * Perform one read as the run owner.
	 *
	 * A failure THROWS rather than returning an empty list. "No objects
	 * matched" and "the read did not happen" are different answers, and a
	 * caller that cannot tell them apart — a reaper, a guard, a count — will
	 * read the second as the first and quietly do nothing.
	 *
	 * @param ObjectReadQuery $query The resolved register and schema, the rendered filters and the cap.
	 * @param ObjectReadRun   $run   The step's run; its owner is the subject whose RBAC applies.
	 *
	 * @return array<int, array> The matched objects, as plain records.
	 *
	 * @throws RuntimeException When the read itself fails.
	 */
	private function read(ObjectReadQuery $query, ObjectReadRun $run): array {
		try {
			// The read runs AS the owner. `$owner` was resolved, declared and
			// documented as "the subject whose RBAC applies" — and then never
			// used, so the read actually ran under whatever subject the ambient
			// session happened to carry. Under CLI cron that is no subject at
			// all, and both the RBAC and the organisation filter treat a
			// sessionless CLI context as trusted and skip themselves entirely.
			// So a scheduled flow read past the very access control this
			// parameter names.
			//
			// ObjectService::findAll() has no acting-user parameter anywhere on
			// its chain, so the subject is set for the duration of the call and
			// restored afterwards. See ObjectService::runAs() for why that is
			// the seam rather than threading a user through the query layer.
			$found = $this->sources->objects->runAs($run->owner, fn (): array => $this->findAll(query: $query));
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->presentation->l10n->t('The object-read step could not read from the register: %s', [$e->getMessage()]),
				0,
				$e
			);
		}//end try

		return $this->recordsOf(found: $found);
	}//end read()

	/**
	 * The query's objects, read under whatever subject is current.
	 *
	 * @param ObjectReadQuery $query The resolved register and schema, the rendered filters and the cap.
	 *
	 * @return array The found objects.
	 */
	private function findAll(ObjectReadQuery $query): array {
		return $this->sources->objects
			->setRegister($query->register)
			->setSchema($query->schema)
			->findAll(config: ['filters' => $query->filters, 'limit' => $query->page->limit, 'offset' => $query->page->offset]);
	}//end findAll()

	/**
	 * The found objects as plain records, each carrying its uuid; anything else is skipped.
	 *
	 * @param array $found The read's result.
	 *
	 * @return array<int, array> The records.
	 */
	private function recordsOf(array $found): array {
		$records = [];
		foreach ($found as $object) {
			if (($object instanceof ObjectEntity) === false) {
				continue;
			}

			$record = (array)$object->getObject();
			// The uuid is what a follow-up write or delete needs to name this
			// row, and it does not live in the record's own fields.
			$record['uuid'] = $object->getUuid();

			$records[] = $record;
		}

		return $records;
	}//end recordsOf()

}//end class
