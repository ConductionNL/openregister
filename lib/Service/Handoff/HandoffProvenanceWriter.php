<?php

/**
 * HandoffProvenanceWriter — the provenance relations a completed handoff writes on both objects.
 *
 * Links the source to the created target and the target back to its source under a
 * `handoff:<id>:<direction>` relation key, written straight through the object mapper.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Writes the two provenance relations of one handoff run.
 */
final class HandoffProvenanceWriter {
	/**
	 * Constructor.
	 *
	 * @param HandoffObjectAccess $objects   The handoff object access (object and schema mappers).
	 * @param HandoffProviders    $providers The handoff providers (semantic type resolver).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffObjectAccess $objects,
		private readonly HandoffProviders $providers,
	) {
	}//end __construct()

	/**
	 * Write the typed `handoff` provenance relation on both objects:
	 * `handoff:<id>:handed-off-to` → target on the source and
	 * `handoff:<id>:originated-from` → source on the target (Related-widget
	 * surface, MergeHandler precedent for engine-written relation keys).
	 *
	 * Register + schema context is passed explicitly so MagicMapper hits the
	 * one correct magic table instead of scanning across all of them
	 * (`findAcrossAllMagicTables` is prohibitively slow inside the handoff
	 * transaction on large instances).
	 *
	 * @param HandoffRun $run The plan (source, source schema as magic-table context, handoff id)
	 *                        and the created target object, in its magic-table context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Scenario: Successful request-to-case handoff)
	 */
	public function writeProvenanceRelations(HandoffRun $run): void {
		$this->linkSourceToTarget(run: $run);
		$this->linkTargetToSource(run: $run);

	}//end writeProvenanceRelations()

	/**
	 * Write `handoff:<id>:handed-off-to` → target on the source row.
	 *
	 * @param HandoffRun $run The plan (source, its schema, handoff id) and the created target object.
	 *
	 * @return void
	 */
	private function linkSourceToTarget(HandoffRun $run): void {
		$plan = $run->plan;
		$sourceSchema = $plan->sourceSchema;
		$sourceRegister = $this->providers->semanticTypeResolver->findRegisterForSchema(schema: $sourceSchema);

		// Fresh raw source row: applyOnSuccess() may have rewritten it (and
		// rebuilt its relations map from data) moments ago.
		$rawSource = $this->objects->objectMapper->find(
			identifier: (string)$plan->source->getUuid(),
			register: $sourceRegister,
			schema: $sourceSchema,
			_rbac: false,
			_multitenancy: false
		);

		$relationKey = $this->relationKey(run: $run, direction: 'handed-off-to');
		$this->addRelation(row: $rawSource, relation: [$relationKey => (string)$run->target->object->getUuid()]);
		$this->objects->objectMapper->update(entity: $rawSource, register: $sourceRegister, schema: $sourceSchema);
	}//end linkSourceToTarget()

	/**
	 * Write `handoff:<id>:originated-from` → source on the created target row.
	 *
	 * @param HandoffRun $run The plan (source, handoff id) and the created target object.
	 *
	 * @return void
	 */
	private function linkTargetToSource(HandoffRun $run): void {
		$target = $run->target;
		$rawTarget = $this->rawTarget(target: $target);

		$relationKey = $this->relationKey(run: $run, direction: 'originated-from');
		$this->addRelation(row: $rawTarget, relation: [$relationKey => (string)$run->plan->source->getUuid()]);
		$this->objects->objectMapper->update(entity: $rawTarget, register: $target->register, schema: $target->schema);
	}//end linkTargetToSource()

	/**
	 * The relation key of a handoff provenance direction: `handoff:<id>:<direction>`.
	 *
	 * @param HandoffRun $run       The run (its handoff id).
	 * @param string     $direction `handed-off-to` or `originated-from`.
	 *
	 * @return string The relation key.
	 */
	private function relationKey(HandoffRun $run, string $direction): string {
		return HandoffService::RELATION_PREFIX . ':' . $run->plan->request->handoffId . ':' . $direction;
	}//end relationKey()

	/**
	 * Add relations to a raw row's relations map.
	 *
	 * @param ObjectEntity          $row      The raw row.
	 * @param array<string, string> $relation The relation key(s) and target uuid(s) to add.
	 *
	 * @return void
	 */
	private function addRelation(ObjectEntity $row, array $relation): void {
		$relations = ($row->getRelations() ?? []);
		foreach ($relation as $key => $uuid) {
			$relations[$key] = $uuid;
		}

		$row->setRelations($relations);
	}//end addRelation()

	/**
	 * The raw row of the created target, read in its own magic-table context (no RBAC, no multitenancy).
	 *
	 * @param HandoffTarget $target The created target object, in its magic-table context.
	 *
	 * @return ObjectEntity The raw target row.
	 */
	public function rawTarget(HandoffTarget $target): ObjectEntity {
		return $this->objects->objectMapper->find(
			identifier: (string)$target->object->getUuid(),
			register: $target->register,
			schema: $target->schema,
			_rbac: false,
			_multitenancy: false
		);
	}//end rawTarget()
}//end class
