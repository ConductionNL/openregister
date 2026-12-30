<?php

/**
 * SchemaRunReads — reads a schema's changelog, runs and one run's entries.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The read side of the schema migration API.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaRunReads {

	/**
	 * Reads the paging parameters of the request.
	 *
	 * @var RequestIntParam
	 */
	private readonly RequestIntParam $ints;

	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationMappers $mappers The changelog, run and run-entry lookups.
	 * @param IRequest               $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMigrationMappers $mappers,
		private readonly IRequest $request,
	) {
		$this->ints = new RequestIntParam(request: $request);
	}//end __construct()

	/**
	 * A schema's classified changelog, newest-first.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The changelog entries.
	 */
	public function changelog(int $id): JSONResponse {
		$entries = $this->mappers->changelogMapper->findBySchema(schemaId: $id, query: $this->query());

		return new JSONResponse(['results' => array_map(static fn ($e) => $e->jsonSerialize(), $entries)]);
	}//end changelog()

	/**
	 * A schema's runs, newest-first.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse The runs.
	 */
	public function runs(int $id): JSONResponse {
		$runs = $this->mappers->runMapper->findBySchema(schemaId: $id, query: $this->query());

		return new JSONResponse(['results' => array_map(static fn ($r) => $r->jsonSerialize(), $runs)]);
	}//end runs()

	/**
	 * One run with its entries, optionally narrowed to one outcome.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return JSONResponse The run with its entries, or the refusal.
	 */
	public function run(int $id, int $run): JSONResponse {
		$entity = $this->ofSchema(id: $id, run: $run);
		if ($entity instanceof JSONResponse) {
			return $entity;
		}

		$outcome = $this->request->getParam('outcome');
		if (is_string($outcome) === false) {
			$outcome = null;
		}

		$page    = new QueryPage(limit: $this->ints->read(name: '_limit'), offset: $this->ints->read(name: '_offset'));
		$entries = $this->mappers->runEntryMapper->findByRun(runId: $run, filter: new OutcomeFilter(outcome: $outcome, page: $page));

		$payload = $entity->jsonSerialize();
		$payload['entries'] = array_map(static fn ($e) => $e->jsonSerialize(), $entries);

		return new JSONResponse($payload);
	}//end run()

	/**
	 * The run, once it is known to belong to the schema.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return SchemaRun|JSONResponse The run, or 404 when it does not exist or belongs to another schema.
	 */
	public function ofSchema(int $id, int $run): SchemaRun|JSONResponse {
		try {
			$entity = $this->mappers->runMapper->find($run);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Run not found'], 404);
		}

		if ($entity->getSchemaId() !== $id) {
			return new JSONResponse(['error' => 'Run does not belong to this schema'], 404);
		}

		return $entity;
	}//end ofSchema()

	/**
	 * The `_limit` and `_offset` of the request as a list query.
	 *
	 * @return ListQuery The query, unbounded when no limit was sent.
	 */
	private function query(): ListQuery {
		return new ListQuery(limit: $this->ints->read(name: '_limit') ?? ListQuery::UNBOUNDED, offset: $this->ints->read(name: '_offset'));
	}//end query()
}//end class
