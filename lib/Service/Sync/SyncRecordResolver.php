<?php

/**
 * OpenRegister Sync Record Resolver
 *
 * The conflict queue of a source and a person's resolution of each conflict.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Lists a source's records and resolves its conflicts under the caller's own rights.
 *
 * `mappedData` is the harvested item through the source's mapping with the
 * protected fields removed and the provenance set: exactly what
 * `use-harvested` would write. It is computed when the queue is read, so it
 * follows a mapping edited after the item was queued. A resolution writes as
 * the caller, so the audit trail names the person who decided, and appends
 * itself to the record's `resolutions`.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
class SyncRecordResolver {

	/**
	 * Keep the local object; the record becomes shadowed.
	 */
	public const ACTION_KEEP_LOCAL = 'keep-local';

	/**
	 * Write the harvested item; the record becomes imported.
	 */
	public const ACTION_USE_HARVESTED = 'use-harvested';

	/**
	 * Take each named field from the local or the harvested side; the record becomes imported.
	 */
	public const ACTION_MERGE = 'merge';

	/**
	 * Drop the harvested item; the record becomes rejected.
	 */
	public const ACTION_DISCARD = 'discard';

	/**
	 * Every resolution action.
	 */
	public const ACTIONS = [self::ACTION_KEEP_LOCAL, self::ACTION_USE_HARVESTED, self::ACTION_MERGE, self::ACTION_DISCARD];

	/**
	 * Constructor.
	 *
	 * @param SyncRecordMapperInterface $records  The sync records.
	 * @param HarvestImportServices     $import   The mapping lookup and the object service.
	 * @param HarvestPipelineService    $pipeline Maps and guards a harvested item exactly as the import does.
	 * @param SyncObjectRights          $rights   Whether the caller may change a linked object.
	 */
	public function __construct(
		private readonly SyncRecordMapperInterface $records,
		private readonly HarvestImportServices $import,
		private readonly HarvestPipelineService $pipeline,
		private readonly SyncObjectRights $rights,
	) {
	}//end __construct()

	/**
	 * The source's latest record per external id, with mappedData on every conflict.
	 *
	 * @param Source          $source The source.
	 * @param SyncQueueFilter $filter The status to narrow to, and whether the caller sees every record.
	 *
	 * @return list<array<string, mixed>> The records.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function queue(Source $source, SyncQueueFilter $filter): array {
		$rows = [];
		foreach ($this->records->findLatestBySource(sourceId: (int)$source->getId(), status: $filter->status) as $record) {
			if ($filter->audience === QueueAudience::UpdatableOnly && $this->mayUpdateLinked(source: $source, record: $record) === false) {
				continue;
			}

			$row = $record->jsonSerialize();
			if ($record->getStatus() === SyncRecordStatus::CONFLICT) {
				$row = array_replace($row, $this->mappedOf(source: $source, record: $record));
			}

			$rows[] = $row;
		}

		return $rows;
	}//end queue()

	/**
	 * The harvested item as use-harvested would write it, or the mapping's failure.
	 *
	 * @param Source     $source The source.
	 * @param SyncRecord $record The record.
	 *
	 * @return array{mappedData: array<string, mixed>|null, mappingError?: string}
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function mappedOf(Source $source, SyncRecord $record): array {
		try {
			return ['mappedData' => $this->writableOf(source: $source, record: $record)];
		} catch (Throwable $e) {
			return ['mappedData' => null, 'mappingError' => $e->getMessage()];
		}
	}//end mappedOf()

	/**
	 * The harvested item mapped through the source's mapping (if any) into the payload use-harvested writes.
	 *
	 * @param Source     $source The source, and its mapping id.
	 * @param SyncRecord $record The record, with the harvested item and its external id.
	 *
	 * @return array<string, mixed> The writable payload.
	 *
	 * @throws Throwable When the mapping cannot be read or applied.
	 */
	private function writableOf(Source $source, SyncRecord $record): array {
		$mapping = null;
		if ($source->getMappingId() !== null) {
			$mapping = $this->import->mappingMapper->find($source->getMappingId());
		}

		return $this->pipeline->writablePayload(
			source: $source,
			mapping: $mapping,
			raw: ($record->getRawData() ?? []),
			externalId: (string)$record->getExternalId()
		);
	}//end writableOf()

	/**
	 * Resolve one conflict as the caller.
	 *
	 * @param ConflictCase  $conflict The source and the conflict.
	 * @param ResolutionAsk $ask      The action and fields, the caller, and whether it is part of a bulk resolution.
	 *
	 * @return SyncRecord The settled record.
	 *
	 * @throws ResolutionRefused 409 when the record is no conflict, 422 for a bad action, 403 when the caller may not change the object.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function resolve(ConflictCase $conflict, ResolutionAsk $ask): SyncRecord {
		$record = $conflict->record;
		$step   = $this->stepOf(conflict: $conflict, request: $ask->request);
		$status = $this->apply(conflict: $conflict, step: $step);

		// The object uuid is read after apply(): a use-harvested or merge sets it.
		$entry = self::resolutionEntry(ask: $ask, step: $step);
		$entry['objectUuid'] = $record->getObjectUuid();
		$record->setResolutions([...($record->getResolutions() ?? []), $entry]);

		return $this->records->transitionStatus(record: $record, newStatus: $status);
	}//end resolve()

	/**
	 * The audit entry a resolution appends to the record, with its object uuid still to fill in.
	 *
	 * @param ResolutionAsk  $ask  The caller and whether it is part of a bulk resolution.
	 * @param ResolutionStep $step The action and a merge's field choices.
	 *
	 * @return array<string, mixed> The entry, keys in their stored order.
	 */
	private static function resolutionEntry(ResolutionAsk $ask, ResolutionStep $step): array {
		return [
			'resolvedBy' => $ask->userId,
			'resolvedAt' => (new DateTime())->format(DATE_ATOM),
			'action' => $step->action,
			'fields' => $step->fields,
			'objectUuid' => null,
			'bulk' => $ask->scope === ResolutionScope::BulkItem,
		];
	}//end resolutionEntry()

	/**
	 * Validate the request against the conflict and the caller's rights.
	 *
	 * @param ConflictCase         $conflict The source and the conflict.
	 * @param array<string, mixed> $request  `action`, and `fields` for a merge.
	 *
	 * @return ResolutionStep The action, a merge's field choices and the local object.
	 *
	 * @throws ResolutionRefused 409 when the record is no conflict, 422 for a bad action, 403 when the caller may not change the object.
	 */
	private function stepOf(ConflictCase $conflict, array $request): ResolutionStep {
		if ($conflict->record->getStatus() !== SyncRecordStatus::CONFLICT) {
			throw new ResolutionRefused(status: 409, message: 'Only a conflict can be resolved; this record is '.$conflict->record->getStatus());
		}

		$action = (string)($request['action'] ?? '');
		if (in_array($action, self::ACTIONS, true) === false) {
			throw new ResolutionRefused(status: 422, message: 'action must be one of '.implode(', ', self::ACTIONS));
		}

		$fields = self::mergeFields(action: $action, fields: ($request['fields'] ?? []));
		$local  = $this->localObject(source: $conflict->source, record: $conflict->record);
		if ($this->rights->mayChange(source: $conflict->source, local: $local) === false) {
			throw new ResolutionRefused(status: 403, message: 'You may not change the object this record is linked to');
		}

		return new ResolutionStep(action: $action, fields: $fields, local: $local);
	}//end stepOf()

	/**
	 * A merge's field choices; empty for every other action.
	 *
	 * @param string $action The action.
	 * @param mixed  $fields The requested fields.
	 *
	 * @return array<string, string> Property => local|harvested.
	 *
	 * @throws ResolutionRefused 422 when a merge names no fields or a side that is neither.
	 */
	private static function mergeFields(string $action, mixed $fields): array {
		if ($action !== self::ACTION_MERGE) {
			return [];
		}

		if (is_array($fields) === false || $fields === []) {
			throw new ResolutionRefused(status: 422, message: 'A merge needs fields: property => local or harvested');
		}

		$choices = [];
		foreach ($fields as $property => $side) {
			$choices[(string)$property] = self::mergeSide(property: $property, side: $side);
		}

		return $choices;
	}//end mergeFields()

	/**
	 * The side a merge takes one field from.
	 *
	 * @param int|string $property The field.
	 * @param mixed      $side     `local` or `harvested`.
	 *
	 * @return string The side.
	 *
	 * @throws ResolutionRefused 422 when the side is neither.
	 */
	private static function mergeSide(int|string $property, mixed $side): string {
		if (in_array($side, ['local', 'harvested'], true) === false) {
			throw new ResolutionRefused(status: 422, message: 'fields.'.$property.' must be local or harvested');
		}

		return $side;
	}//end mergeSide()

	/**
	 * Carry out the action and return the status the record settles in.
	 *
	 * @param ConflictCase   $conflict The source and the conflict.
	 * @param ResolutionStep $step     The action, a merge's field choices and the local object.
	 *
	 * @return string The new status.
	 *
	 * @throws ResolutionRefused 422 when the harvested item cannot be mapped.
	 */
	private function apply(ConflictCase $conflict, ResolutionStep $step): string {
		$record = $conflict->record;
		if ($step->action === self::ACTION_KEEP_LOCAL) {
			return SyncRecordStatus::SHADOWED;
		}

		if ($step->action === self::ACTION_DISCARD) {
			$record->setRawData(null);
			return SyncRecordStatus::REJECTED;
		}

		$saved = $this->saveResolved(conflict: $conflict, step: $step);
		self::settleImported(record: $record, objectUuid: (string)($saved->getUuid() ?? $step->local?->getUuid()));

		return SyncRecordStatus::IMPORTED;
	}//end apply()

	/**
	 * Write what use-harvested or merge writes into the source's target, over the local object when there is one.
	 *
	 * @param ConflictCase   $conflict The source and the conflict.
	 * @param ResolutionStep $step     The action, a merge's field choices and the local object.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws ResolutionRefused 422 when the harvested item cannot be mapped.
	 */
	private function saveResolved(ConflictCase $conflict, ResolutionStep $step): ObjectEntity {
		$payload = $this->payloadOf(conflict: $conflict, step: $step);
		$source  = $conflict->source;

		return $this->import->objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $source->getTargetRegister(), schema: $source->getTargetSchema()),
				uuid: $step->local?->getUuid()
			)
		);
	}//end saveResolved()

	/**
	 * Settle the record on the object it was written to: no conflict left and no harvested item kept.
	 *
	 * @param SyncRecord $record     The record.
	 * @param string     $objectUuid The uuid of the written object.
	 *
	 * @return void
	 */
	private static function settleImported(SyncRecord $record, string $objectUuid): void {
		$record->setObjectUuid($objectUuid);
		$record->setLastAppliedAt(new DateTime());
		$record->setConflictReason(null);
		$record->setRawData(null);
	}//end settleImported()

	/**
	 * What use-harvested or merge writes: the mapped item, or for a merge the local object with the harvested fields.
	 *
	 * Protected fields and the provenance properties never come from the
	 * harvested side in a merge: a protected field keeps its local value, and
	 * the provenance properties take the source's own values.
	 *
	 * @param ConflictCase   $conflict The source and the conflict.
	 * @param ResolutionStep $step     The action, the field choices and the local object.
	 *
	 * @return array<string, mixed> The payload to write.
	 *
	 * @throws ResolutionRefused 422 when the harvested item cannot be mapped.
	 */
	private function payloadOf(ConflictCase $conflict, ResolutionStep $step): array {
		$mapped = $this->mappedOrRefused(conflict: $conflict);
		if ($step->action !== self::ACTION_MERGE) {
			return $mapped;
		}

		$payload = ($step->local?->getObject() ?? []);
		unset($payload['@self'], $payload['id']);

		$taken = self::harvestedTaken(fields: $step->fields, protected: HarvestSourceRules::protectedFieldsOf(source: $conflict->source));
		foreach ($taken as $property) {
			if (array_key_exists($property, $mapped) === true) {
				$payload[$property] = $mapped[$property];
				continue;
			}

			unset($payload[$property]);
		}

		// The provenance properties only: guarded() over an empty payload yields
		// just those, so the local values of protected fields stay as they are.
		$externalId = (string)$conflict->record->getExternalId();
		return array_replace($payload, HarvestSourceRules::guarded(source: $conflict->source, payload: [], externalId: $externalId));
	}//end payloadOf()

	/**
	 * The harvested item mapped to an object, refused when it cannot be mapped.
	 *
	 * @param ConflictCase $conflict The conflicting record and its source.
	 *
	 * @return array<string, mixed> The mapped item.
	 *
	 * @throws ResolutionRefused 422 when the mapping fails.
	 */
	private function mappedOrRefused(ConflictCase $conflict): array {
		$result = $this->mappedOf(source: $conflict->source, record: $conflict->record);
		if ($result['mappedData'] === null) {
			throw new ResolutionRefused(status: 422, message: 'The harvested item cannot be mapped: '.($result['mappingError'] ?? ''));
		}

		return $result['mappedData'];
	}//end mappedOrRefused()

	/**
	 * The fields a merge takes from the harvested item: those set to `harvested`, never a protected one.
	 *
	 * @param array<string, string> $fields    The merge's choices, field => side.
	 * @param array<int, string>    $protected The source's protected fields.
	 *
	 * @return array<int, string> The fields, in the order given.
	 */
	private static function harvestedTaken(array $fields, array $protected): array {
		$taken = [];
		foreach ($fields as $property => $side) {
			if ($side !== 'harvested' || in_array($property, $protected, true) === true) {
				continue;
			}

			$taken[] = $property;
		}

		return $taken;
	}//end harvestedTaken()

	/**
	 * The record's local object, read without an audit entry; null when it has none or it is gone.
	 *
	 * @param Source     $source The source.
	 * @param SyncRecord $record The record.
	 *
	 * @return ObjectEntity|null
	 */
	private function localObject(Source $source, SyncRecord $record): ?ObjectEntity {
		$uuid = trim((string)$record->getObjectUuid());
		if ($uuid === '') {
			return null;
		}

		try {
			return $this->import->objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(register: $source->getTargetRegister(), schema: $source->getTargetSchema(), audit: false)
			);
		} catch (Throwable) {
			return null;
		}
	}//end localObject()

	/**
	 * Whether the record links an object the caller may update; a record without one is not theirs to see.
	 *
	 * @param Source     $source The source.
	 * @param SyncRecord $record The record.
	 *
	 * @return bool
	 */
	private function mayUpdateLinked(Source $source, SyncRecord $record): bool {
		$local = $this->localObject(source: $source, record: $record);

		return $local !== null && $this->rights->mayChange(source: $source, local: $local);
	}//end mayUpdateLinked()
}//end class
