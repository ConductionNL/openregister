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
use InvalidArgumentException;
use OCA\OpenRegister\Exception\BreakingSchemaChangeException;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\MergeInstruction;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;

/**
 * POST /api/schemas/{id}/reimport for a provider-imported schema.
 *
 * Merges the fresh mapping three-way against the baseline and the current
 * properties, keeps excluded properties out unless the request adds them,
 * refuses unconfirmed conflicts (409 conflicts_unresolved) and an
 * unacknowledged breaking merge (409 breaking_change), and writes through
 * the schema update gate.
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
	 * Answer a reimport request in the error model of the schema providers.
	 *
	 * @param Schema               $schema The provider-imported schema.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array{status: int, body: array<string, mixed>} The answer.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function answer(Schema $schema, array $params): array {
		try {
			return $this->reimport(schema: $schema, request: new ReimportRequest(params: $params));
		} catch (InvalidArgumentException $e) {
			return ['status' => 400, 'body' => ['error' => 'invalid_request', 'message' => $e->getMessage(), 'detail' => ['field' => 'changeNotice']]];
		} catch (SchemaFetchException $e) {
			return ['status' => $e->httpStatus, 'body' => $e->toArray()];
		} catch (SchemaImportException $e) {
			return ['status' => $e->getHttpStatus(), 'body' => ['error' => 'source_update_failed', 'message' => $e->getMessage(), 'detail' => []]];
		}
	}//end answer()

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
		$importSource = (array) (($schema->getConfiguration() ?? [])['importSource'] ?? []);
		$draft = $this->check->draftFor(importSource: $importSource);
		$included = new IncludedProperties(importSource: $importSource, request: $request);
		$incoming = $included->taken(properties: (array) $draft['properties']);
		$merge = (new ThreeWayMerge())->compute(merge: new MergeInstruction(baseline: (array) ($importSource['baseline'] ?? []), current: $schema->getProperties(), incoming: $incoming, resolved: $request->resolvedConflicts));
		$merge['excluded'] = $included->excluded(properties: (array) $draft['properties']);

		if ($request->apply === false || $merge['conflicts'] !== []) {
			return $this->unwritten(schema: $schema, merge: $merge + ['request' => $request]);
		}

		$result = ['properties' => array_diff_key($merge['merged'], array_flip($merge['removed'])), 'importSource' => $this->refreshed(importSource: $importSource, fresh: ['draft' => $draft, 'incoming' => $incoming, 'include' => $included->names])];
		return $this->written(schema: $schema, plan: new ReimportPlan(request: $request, result: $result));
	}//end reimport()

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

		$body = ['error' => 'conflicts_unresolved', 'message' => 'Confirm each conflicting property in resolvedConflicts before applying.', 'detail' => ['conflicts' => $merge['conflicts']]];
		return ['status' => 409, 'body' => $body];
	}//end unwritten()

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
