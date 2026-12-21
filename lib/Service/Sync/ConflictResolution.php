<?php

/**
 * OpenRegister Conflict Resolution
 *
 * A person's resolution of one sync conflict.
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

/**
 * Validates a resolution request, carries it out as the caller and appends it to the record's `resolutions`.
 *
 * A resolution writes as the caller, so the audit trail names the person who decided.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
class ConflictResolution {

	/**
	 * Constructor.
	 *
	 * @param SyncLocalObjects $locals The linked local object: read, rights, write.
	 * @param SyncMappedItem   $mapped The harvested item mapped as the import would.
	 */
	public function __construct(
		private readonly SyncLocalObjects $locals,
		private readonly SyncMappedItem $mapped,
	) {
	}//end __construct()

	/**
	 * Resolve one conflict as the caller and return the status the record settles in.
	 *
	 * @param ConflictCase  $conflict The source and the conflict.
	 * @param ResolutionAsk $ask      The action and fields, the caller, and whether it is part of a bulk resolution.
	 *
	 * @return string The new status; the record carries the resolution.
	 *
	 * @throws ResolutionRefused 409 when the record is no conflict, 422 for a bad action, 403 when the caller may not change the object.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function settle(ConflictCase $conflict, ResolutionAsk $ask): string {
		$record = $conflict->record;
		$step   = $this->stepOf(conflict: $conflict, request: $ask->request);
		$status = $this->apply(conflict: $conflict, step: $step);

		$entry = self::entry(ask: $ask, step: $step);
		$entry['objectUuid'] = $record->getObjectUuid();
		$record->setResolutions([...($record->getResolutions() ?? []), $entry]);

		return $status;
	}//end settle()

	/**
	 * The resolution as it is kept on the record.
	 *
	 * @param ResolutionAsk  $ask  The caller and the scope.
	 * @param ResolutionStep $step The action and the merge's fields.
	 *
	 * @return array<string, mixed> The entry; its objectUuid is filled in by the caller.
	 */
	private static function entry(ResolutionAsk $ask, ResolutionStep $step): array {
		return [
			'resolvedBy' => $ask->userId,
			'resolvedAt' => (new DateTime())->format(DATE_ATOM),
			'action' => $step->action,
			'fields' => $step->fields,
			'objectUuid' => null,
			'bulk' => $ask->scope === ResolutionScope::BulkItem,
		];
	}//end entry()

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
		if (in_array($action, SyncRecordResolver::ACTIONS, true) === false) {
			throw new ResolutionRefused(status: 422, message: 'action must be one of '.implode(', ', SyncRecordResolver::ACTIONS));
		}

		$fields = self::mergeFields(action: $action, fields: self::requestedFields(request: $request));
		$local  = $this->locals->of(source: $conflict->source, record: $conflict->record);
		if ($this->locals->mayChange(source: $conflict->source, local: $local) === false) {
			throw new ResolutionRefused(status: 403, message: 'You may not change the object this record is linked to');
		}

		return new ResolutionStep(action: $action, fields: $fields, local: $local);
	}//end stepOf()

	/**
	 * A merge's field choices; empty for every other action.
	 *
	 * @param string                    $action The action.
	 * @param array<int|string, mixed>|null $fields The requested fields; null when none or no list.
	 *
	 * @return array<string, string> Property => local|harvested.
	 *
	 * @throws ResolutionRefused 422 when a merge names no fields or a side that is neither.
	 */
	private static function mergeFields(string $action, ?array $fields): array {
		if ($action !== SyncRecordResolver::ACTION_MERGE) {
			return [];
		}

		if ($fields === null) {
			throw new ResolutionRefused(status: 422, message: 'A merge needs fields: property => local or harvested');
		}

		$choices = [];
		foreach ($fields as $property => $side) {
			$choices[(string)$property] = self::mergeSide(property: $property, side: self::sideName(side: $side));
		}

		return $choices;
	}//end mergeFields()

	/**
	 * The request's merge fields when they are a non-empty list; null otherwise.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array<int|string, mixed>|null
	 */
	private static function requestedFields(array $request): ?array {
		$fields = ($request['fields'] ?? []);

		if (is_array($fields) === false || $fields === []) {
			return null;
		}

		return $fields;
	}//end requestedFields()

	/**
	 * A requested side when it is a string; null otherwise.
	 *
	 * @param scalar|array<mixed>|null $side The requested side.
	 *
	 * @return string|null
	 */
	private static function sideName(string|int|float|bool|array|null $side): ?string {
		return is_string($side) === true ? $side : null;
	}//end sideName()

	/**
	 * The side a merge takes one field from.
	 *
	 * @param int|string  $property The field.
	 * @param string|null $side     `local` or `harvested`; null when it is no string.
	 *
	 * @return string The side.
	 *
	 * @throws ResolutionRefused 422 when the side is neither.
	 */
	private static function mergeSide(int|string $property, ?string $side): string {
		if ($side === null || in_array($side, ['local', 'harvested'], true) === false) {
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
		if ($step->action === SyncRecordResolver::ACTION_KEEP_LOCAL) {
			return SyncRecordStatus::SHADOWED;
		}

		if ($step->action === SyncRecordResolver::ACTION_DISCARD) {
			$record->setRawData(null);
			return SyncRecordStatus::REJECTED;
		}

		$payload = new HarvestedWrite(payload: $this->payloadOf(conflict: $conflict, step: $step), local: $step->local);

		return self::imported(conflict: $conflict, objectUuid: $this->locals->write(source: $conflict->source, write: $payload));
	}//end apply()

	/**
	 * Settle the record as imported into the written object.
	 *
	 * @param ConflictCase $conflict   The source and the conflict.
	 * @param string       $objectUuid The written object's uuid.
	 *
	 * @return string The imported status.
	 */
	private static function imported(ConflictCase $conflict, string $objectUuid): string {
		$record = $conflict->record;
		$record->setObjectUuid($objectUuid);
		$record->setLastAppliedAt(new DateTime());
		$record->setConflictReason(null);
		$record->setRawData(null);

		return SyncRecordStatus::IMPORTED;
	}//end imported()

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
		if ($step->action !== SyncRecordResolver::ACTION_MERGE) {
			return $this->mapped->orRefused(conflict: $conflict);
		}

		return $this->merged(conflict: $conflict, step: $step);
	}//end payloadOf()

	/**
	 * A merge's payload: the local object with the chosen harvested fields and the source's provenance.
	 *
	 * @param ConflictCase   $conflict The source and the conflict.
	 * @param ResolutionStep $step     The field choices and the local object.
	 *
	 * @return array<string, mixed> The payload to write.
	 *
	 * @throws ResolutionRefused 422 when the harvested item cannot be mapped.
	 */
	private function merged(ConflictCase $conflict, ResolutionStep $step): array {
		$mapped  = $this->mapped->orRefused(conflict: $conflict);
		$payload = ($step->local?->getObject() ?? []);
		unset($payload['@self'], $payload['id']);

		$protected = HarvestSourceRules::protectedFieldsOf(source: $conflict->source);
		foreach (self::harvestedTaken(fields: $step->fields, protected: $protected) as $property) {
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
	}//end merged()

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
}//end class
