<?php

/**
 * ImportRowDecider: decides one import row: map, transform, validate, match, apply the policy.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupFailedException;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchQuery;
use Throwable;

/**
 * The decide half of the previewed import. Nothing here writes.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ConflictPolicy, ImportRowPayload and Provenance are pure static helpers.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportRowDecider {

	/**
	 * Constructor.
	 *
	 * @param ImportPreviewMatching $matching The match lookup, the saved column mapping and the row transform.
	 * @param ImportPreviewTargets  $targets  The schema validation.
	 */
	public function __construct(
		private readonly ImportPreviewMatching $matching,
		private readonly ImportPreviewTargets $targets,
	) {
	}//end __construct()

	/**
	 * Decide one row: map it, transform it, validate it, match it, and apply
	 * the policy. Nothing here writes.
	 *
	 * @param array{row: int, data: array<string, mixed>} $row The source row.
	 * @param ImportRun $run The preview, its destination and saved mapping, if any.
	 *
	 * @return array{decision: string, reason: string|null, targetUuid: string|null,
	 *               candidates: array<int, string>, payload: array<string, mixed>} The decision.
	 *
	 */
	public function decide(array $row, ImportRun $run): array {
		[$data, $provenance] = Provenance::split(data: $row['data']);
		$pack = $run->pack;

		if ($pack !== null) {
			$mapped = $this->matching->mappingEngine->mapRow(pack: $pack, sourceRow: $data, rowNumber: $row['row']);

			if (($mapped['errors'] ?? []) !== []) {
				return ImportRowPayload::refusal(reason: ImportRowPayload::mappingRefusal(errors: $mapped['errors']));
			}

			$data = $mapped['data'];
		}

		return $this->decideMappedRow(data: $data, frame: new ImportRowFrame(run: $run, provenance: $provenance));
	}//end decide()

	/**
	 * Decide a row after its column mapping: transform it and validate it.
	 *
	 * @param array<string, mixed> $data The (mapped) source row data.
	 * @param ImportRowFrame $frame The run and the row's provenance.
	 *
	 * @return array{decision: string, reason: string|null, targetUuid: string|null,
	 *               candidates: array<int, string>, payload: array<string, mixed>} The decision.
	 */
	private function decideMappedRow(array $data, ImportRowFrame $frame): array {
		$run = $frame->run;
		$destination = $run->destination;
		try {
			$object = $this->matching->importService->transformCsvRow(
				rowData: $data,
				target: new RowImportTarget(table: new RegisterSchema(register: $destination->register, schema: $destination->schema))
			);
		} catch (Throwable $exception) {
			return ImportRowPayload::refusal(reason: 'The row could not be mapped onto the schema: '.$exception->getMessage());
		}

		return ($this->validationRefusal(object: $object, run: $run)
			?? $this->decideValidObject(object: $object, frame: $frame));
	}//end decideMappedRow()

	/**
	 * The refusal for a mapped object that does not validate, or null when it does.
	 *
	 * @param array<string, mixed> $object The mapped object.
	 * @param ImportRun             $run    The run; its destination names the schema.
	 *
	 * @return array<string, mixed>|null The refusal decision.
	 */
	private function validationRefusal(array $object, ImportRun $run): ?array {
		$schema = $run->destination->schema;
		$validation = $this->targets->validateObject->validate(object: $object, schema: $schema);
		if ($validation->isValid() === true) {
			return null;
		}

		return ImportRowPayload::refusal(
			reason: 'The row does not validate against the schema: '
				.$this->targets->validateObject->generateErrorMessage(result: $validation),
			payload: $object
		);
	}//end validationRefusal()

	/**
	 * Decide a valid object: match it, and apply the policy.
	 *
	 * @param array<string, mixed> $object The transformed, valid object.
	 * @param ImportRowFrame $frame The run and the row's provenance.
	 *
	 * @return array{decision: string, reason: string|null, targetUuid: string|null,
	 *               candidates: array<int, string>, payload: array<string, mixed>} The decision.
	 */
	private function decideValidObject(array $object, ImportRowFrame $frame): array {
		$run = $frame->run;
		try {
			$candidates = $this->candidatesOf(object: $object, frame: $frame);
		} catch (MatchLookupFailedException $exception) {
			return ImportRowPayload::refusal(reason: $exception->getMessage(), payload: $object);
		}

		$decision = ConflictPolicy::decide(policy: (string)$run->preview->getPolicy(), candidates: $candidates);
		$decision['candidates'] = $candidates;

		return $this->decisionRow(decision: $decision, object: $object);

	}//end decideValidObject()

	/**
	 * The decision row for a valid object: the policy's verdict, the matches and the payload.
	 *
	 * @param array<string, mixed> $decision The policy's decision, with its candidates added.
	 * @param array<string, mixed> $object   The transformed, valid object.
	 *
	 * @return array The decision row.
	 */
	private function decisionRow(array $decision, array $object): array {
		return [
			'decision' => $decision['decision'],
			'reason' => $decision['reason'],
			'targetUuid' => $decision['targetUuid'],
			'candidates' => $decision['candidates'],
			'payload' => ImportRowPayload::withTargetId(object: $object, decision: $decision),
		];
	}//end decisionRow()

	/**
	 * The objects a row matches: on its provenance under the reserved key, else on the declared key.
	 *
	 * A migration record of a kind without a stable key (`matchable: false`)
	 * matches nothing, so it is only ever created (#4167).
	 *
	 * @param array<string, mixed> $object     The transformed, valid object.
	 * @param ImportRowFrame       $frame  The run and the row's provenance.
	 *
	 * @return array<int, string> The matching uuids.
	 *
	 * @throws MatchLookupFailedException When the lookup cannot run, or a provenance match has no provenance.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-migration-record-is-matched-on-its-provenance
	 */
	private function candidatesOf(array $object, ImportRowFrame $frame): array {
		$provenance = $frame->provenance;
		$run = $frame->run;
		if ($provenance !== null && $provenance->matchable === false) {
			return [];
		}

		if (($run->preview->getMatchKey() ?? []) === [Provenance::MATCH_KEY]) {
			return $this->provenanceCandidates(frame: $frame);
		}

		return $this->keyCandidates(object: $object, run: $run);
	}//end candidatesOf()

	/**
	 * The objects a row matches on the preview's declared match key, in the destination table.
	 *
	 * @param array<string, mixed> $object The transformed, valid object.
	 * @param ImportRun            $run    The preview and its destination.
	 *
	 * @return array<int, string> The matching uuids.
	 *
	 * @throws MatchLookupFailedException When the lookup cannot run.
	 */
	private function keyCandidates(array $object, ImportRun $run): array {
		return $this->matching->matchResolver->matchesOf(
			query: new MatchQuery(
				object: $object,
				matchKey: ($run->preview->getMatchKey() ?? []),
				table: new RegisterSchema(register: $run->destination->register, schema: $run->destination->schema)
			)
		);
	}//end keyCandidates()

	/**
	 * The candidates the provenance ledger names for a row matched on @provenance.
	 *
	 * @param ImportRowFrame $frame The run and the row's provenance.
	 *
	 * @return array<int, string> The candidate uuids.
	 *
	 * @throws MatchLookupFailedException When the ledger is missing or the record cannot be matched.
	 */
	private function provenanceCandidates(ImportRowFrame $frame): array {
		if ($this->matching->provenance === null) {
			throw new MatchLookupFailedException(message: 'The provenance ledger is not available.');
		}

		$candidates = $this->matching->provenance->candidatesFor(preview: $frame->run->preview, provenance: $frame->provenance);
		if ($candidates === null) {
			throw new MatchLookupFailedException(message: 'The match key @provenance needs a migration record with a provider and a source identifier.');
		}

		return $candidates;
	}//end provenanceCandidates()
}//end class
