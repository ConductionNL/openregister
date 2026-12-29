<?php

/**
 * OpenRegister schema changelog and run history
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The read side of a schema's evolution: its classified changelog, its runs and
 * one run with its entries, each paged by the request's `_limit` and `_offset`.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaRunHistory {

	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationMappers $mappers Changelog, run and run-entry lookups.
	 * @param SchemaMigrationRuns    $runs    Checks a run belongs to the schema.
	 */
	public function __construct(
		private readonly SchemaMigrationMappers $mappers,
		private readonly SchemaMigrationRuns $runs,
	) {
	}//end __construct()

	/**
	 * A schema's changelog entries, newest first.
	 *
	 * @param int      $id      The schema id.
	 * @param IRequest $request Carries the paging.
	 *
	 * @return JSONResponse The entries.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function changelog(int $id, IRequest $request): JSONResponse {
		$ints = new RequestIntParam(request: $request);

		$limit  = $ints->read(name: '_limit');
		$offset = $ints->read(name: '_offset');

		$entries = $this->mappers->changelogMapper->findBySchema(
			schemaId: $id,
			query: new ListQuery(limit: ($limit ?? ListQuery::UNBOUNDED), offset: $offset)
		);

		return new JSONResponse(['results' => array_map(static fn ($e) => $e->jsonSerialize(), $entries)]);
	}//end changelog()

	/**
	 * A schema's runs.
	 *
	 * @param int      $id      The schema id.
	 * @param IRequest $request Carries the paging.
	 *
	 * @return JSONResponse The runs.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function runs(int $id, IRequest $request): JSONResponse {
		$ints = new RequestIntParam(request: $request);

		$runs = $this->mappers->runMapper->findBySchema(
			schemaId: $id,
			query: new ListQuery(limit: ($ints->read(name: '_limit') ?? ListQuery::UNBOUNDED), offset: $ints->read(name: '_offset'))
		);

		return new JSONResponse(['results' => array_map(static fn ($r) => $r->jsonSerialize(), $runs)]);
	}//end runs()

	/**
	 * One run with its entries, optionally narrowed to an outcome.
	 *
	 * @param int      $id      The schema id.
	 * @param int      $run     The run id.
	 * @param IRequest $request Carries the outcome and the paging.
	 *
	 * @return JSONResponse The run and its entries, or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function run(int $id, int $run, IRequest $request): JSONResponse {
		$entity = $this->runs->runOfSchema(id: $id, run: $run);
		if ($entity instanceof JSONResponse) {
			return $entity;
		}

		$outcome = $request->getParam('outcome');
		if (is_string($outcome) === false) {
			$outcome = null;
		}

		$ints    = new RequestIntParam(request: $request);
		$page    = new QueryPage(limit: $ints->read(name: '_limit'), offset: $ints->read(name: '_offset'));
		$entries = $this->mappers->runEntryMapper->findByRun(runId: $run, filter: new OutcomeFilter(outcome: $outcome, page: $page));

		$payload            = $entity->jsonSerialize();
		$payload['entries'] = array_map(static fn ($e) => $e->jsonSerialize(), $entries);

		return new JSONResponse($payload);
	}//end run()
}//end class
