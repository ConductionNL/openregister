<?php

/**
 * OpenRegister Schema Import — SourceReimport.
 *
 * Previews or applies an update from the schema provider a schema was imported from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\BreakingSchemaChangeException;
use OCA\OpenRegister\Service\SchemaImport\MergeInstruction;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;

/**
 * POST /api/schemas/{id}/reimport for a provider-imported schema.
 *
 * Merges the fresh mapping three-way against the baseline and the current
 * properties, keeps excluded properties out unless the request adds them,
 * refuses unconfirmed conflicts (409 conflicts_unresolved), a confirmed or
 * kept name that is no conflict (422 unknown_conflict), a name both
 * confirmed and kept (422 conflicting_decision) and an
 * unacknowledged breaking merge (409 breaking_change), and writes through
 * the schema update gate. A relink points the schema at another reference
 * of the same provider: every current property stays and the baseline is
 * rebuilt from the new reference.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SourceReimport {

	/**
	 * Constructor.
	 *
	 * @param SourceUpdateCheck    $check  Fresh drafts and the classification the check answers.
	 * @param SourceReimportWriter $writer The write half.
	 */
	public function __construct(
		private readonly SourceUpdateCheck $check,
		private readonly SourceReimportWriter $writer,
	) {
	}//end __construct()

	/**
	 * Preview or apply the update.
	 *
	 * @param Schema          $schema  The provider-imported schema.
	 * @param ReimportRequest $request The request.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function reimport(Schema $schema, ReimportRequest $request): array {
		$importSource = $this->sourceOf(schema: $schema, request: $request);
		$merge = $this->merge(schema: $schema, inputs: ['importSource' => $importSource, 'request' => $request]);
		$unwritten = $this->unwrittenAnswer(schema: $schema, merge: $merge);
		if ($unwritten !== null) {
			return $unwritten;
		}

		$fresh = ['draft' => $merge['draft'], 'incoming' => $merge['incoming'], 'include' => $merge['include']];
		$result = [
			'properties' => $this->kept(schema: $schema, merge: $merge),
			'importSource' => $this->refreshed(importSource: $importSource, fresh: $fresh),
		];
		return $this->written(schema: $schema, plan: new ReimportPlan(request: $request, result: $result));
	}//end reimport()

	/**
	 * The three-way merge of the taken fresh properties, with draft, incoming, include, excluded and the request beside it.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $inputs importSource and request.
	 *
	 * @return array<string, mixed>
	 */
	private function merge(Schema $schema, array $inputs): array {
		$draft = $this->check->draftFor(importSource: $inputs['importSource']);
		$included = new IncludedProperties(importSource: $inputs['importSource'], request: $inputs['request']);
		$properties = (array) $draft['properties'];
		$incoming = $included->taken(properties: $properties);
		$instruction = $this->instruction(schema: $schema, inputs: $inputs + ['incoming' => $incoming]);
		$merger = new ThreeWayMerge();
		$extra = ['draft' => $draft, 'incoming' => $incoming, 'include' => $included->names, 'excluded' => $included->excluded(properties: $properties)];
		$extra['unknown'] = $merger->unknownSettled(merge: $instruction);
		return $merger->compute(merge: $instruction) + $extra + ['request' => $inputs['request']];
	}//end merge()

	/**
	 * The merge instruction: baseline, current and taken fresh properties with the request's confirmed and kept conflicts.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $inputs importSource, request and incoming.
	 *
	 * @return MergeInstruction
	 */
	private function instruction(Schema $schema, array $inputs): MergeInstruction {
		$instruction = new MergeInstruction(
			baseline: (array) ($inputs['importSource']['baseline'] ?? []),
			current: $schema->getProperties(),
			incoming: $inputs['incoming'],
			resolved: $inputs['request']->resolvedConflicts
		);
		return $instruction->withKept(kept: $inputs['request']->keptConflicts);
	}//end instruction()

	/**
	 * The answer that writes nothing (refusal or preview), or null when the update is written.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $merge  The merge result with unknown and the request.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 */
	private function unwrittenAnswer(Schema $schema, array $merge): ?array {
		$both = $this->conflictingDecisions(request: $merge['request']);
		if ($both !== []) {
			return $this->conflictingDecision(names: $both);
		}

		if ($this->refusesUnknown(merge: $merge) === true) {
			return $this->unknownConflicts(unknown: $merge['unknown']);
		}

		if ($this->writes(merge: $merge) === false) {
			return $this->unwritten(schema: $schema, merge: $merge);
		}

		return null;
	}//end unwrittenAnswer()

	/**
	 * The names an applied update both takes from the source and keeps local.
	 *
	 * The merge checks the confirmed names first, so without this refusal a
	 * name in both lists would silently take the source over the local definition.
	 *
	 * @param ReimportRequest $request The request.
	 *
	 * @return list<string> The names in both lists; empty when there are none or nothing is applied.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	private function conflictingDecisions(ReimportRequest $request): array {
		if ($request->apply === false || $request->relink !== '') {
			return [];
		}

		return array_values(array_intersect($request->resolvedConflicts, $request->keptConflicts));
	}//end conflictingDecisions()

	/**
	 * The refusal of names that are both taken from the source and kept local.
	 *
	 * @param list<string> $names The names.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	private function conflictingDecision(array $names): array {
		$message = 'Take these properties from the source or keep them local, not both: '.implode(', ', $names).'.';
		return ['status' => 422, 'body' => ['error' => 'conflicting_decision', 'message' => $message, 'detail' => ['conflicting' => $names]]];
	}//end conflictingDecision()

	/**
	 * Whether an applied update names a confirmed or kept conflict that does not exist.
	 *
	 * @param array<string, mixed> $merge The merge result with unknown and the request.
	 *
	 * @return bool
	 */
	private function refusesUnknown(array $merge): bool {
		$request = $merge['request'];
		return $request->apply === true && $request->relink === '' && $merge['unknown'] !== [];
	}//end refusesUnknown()

	/**
	 * Whether the update is written: applied, and every conflict settled or a relink.
	 *
	 * @param array<string, mixed> $merge The merge result with the request.
	 *
	 * @return bool
	 */
	private function writes(array $merge): bool {
		$request = $merge['request'];
		return $request->apply === true && ($merge['conflicts'] === [] || $request->relink !== '');
	}//end writes()

	/**
	 * The stored importSource, pointed at the relink reference when the request names one.
	 *
	 * @param Schema          $schema  The schema.
	 * @param ReimportRequest $request The request.
	 *
	 * @return array<string, mixed>
	 */
	private function sourceOf(Schema $schema, ReimportRequest $request): array {
		$importSource = (array) (($schema->getConfiguration() ?? [])['importSource'] ?? []);
		if ($request->relink !== '') {
			$importSource['reference'] = $request->relink;
		}

		return $importSource;
	}//end sourceOf()

	/**
	 * The properties written: the merge without what the source dropped, or on a relink every current property.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $merge  The merge result with the request.
	 *
	 * @return array<string, mixed>
	 */
	private function kept(Schema $schema, array $merge): array {
		if ($merge['request']->relink !== '') {
			return $schema->getProperties();
		}

		return array_diff_key($merge['merged'], array_flip($merge['removed']));
	}//end kept()

	/**
	 * The preview, or the refusal of unconfirmed conflicts.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $merge  The merge result with excluded and the request.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private function unwritten(Schema $schema, array $merge): array {
		$preview = $this->check->classified(schema: $schema, merge: $merge);
		$preview['diff']['excluded'] = $merge['excluded'];
		if ($merge['request']->apply === false) {
			return ['status' => 200, 'body' => $preview];
		}

		$message = 'Take each conflicting property from the source (resolvedConflicts) or keep it local (keptConflicts) before applying.';
		$body = ['error' => 'conflicts_unresolved', 'message' => $message, 'detail' => ['conflicts' => $merge['conflicts']]];
		return ['status' => 409, 'body' => $body];
	}//end unwritten()

	/**
	 * The refusal of confirmed or kept names that are no conflict of this update.
	 *
	 * @param list<string> $unknown The names.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private function unknownConflicts(array $unknown): array {
		$message = 'These properties are no conflict of this update: '.implode(', ', $unknown).'.';
		return ['status' => 422, 'body' => ['error' => 'unknown_conflict', 'message' => $message, 'detail' => ['unknown' => $unknown]]];
	}//end unknownConflicts()

	/**
	 * Write the plan, or answer the breaking gate's refusal.
	 *
	 * @param Schema       $schema The schema.
	 * @param ReimportPlan $plan   The plan.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private function written(Schema $schema, ReimportPlan $plan): array {
		try {
			return ['status' => 200, 'body' => ['schema' => $this->writer->write(schema: $schema, plan: $plan)]];
		} catch (BreakingSchemaChangeException $e) {
			return ['status' => 409, 'body' => ['error' => 'breaking_change', 'message' => $e->getMessage()] + $e->toResponse()];
		}
	}//end written()

	/**
	 * The importSource block after the update: new baseline, upstream, include, importedAt and lastCheck.
	 *
	 * @param array<string, mixed> $importSource The stored block.
	 * @param array<string, mixed> $fresh        draft, incoming (the taken properties) and include.
	 *
	 * @return array<string, mixed>
	 */
	private function refreshed(array $importSource, array $fresh): array {
		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$upstream = (array) ($fresh['draft']['upstream'] ?? []);
		if ($upstream !== []) {
			$importSource['upstream'] = $upstream;
		}

		$lastCheck = (new LastCheck(at: $now))->checked(version: (string) ($upstream['version'] ?? ''), updateAvailable: false);
		return ['baseline' => $fresh['incoming'], 'include' => $fresh['include'], 'importedAt' => $now, 'lastCheck' => $lastCheck] + $importSource;
	}//end refreshed()

}//end class
