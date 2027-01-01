<?php

/**
 * The admin query console's HTTP surface.
 *
 * Two endpoints over one read-only, bounded GraphQL runner: run a query and
 * read the result, or run it and download the first list as CSV or JSON.
 *
 * ADMINISTRATORS ONLY, AND BY THE MIDDLEWARE. No method here carries
 * `#[NoAdminRequired]`, so Nextcloud rejects a non-administrator with 403
 * before the controller is constructed, the posture every other
 * `/api/operations/*` route takes. An in-body check behind `#[NoAdminRequired]`
 * would put the only barrier in a line a refactor can delete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/admin-query-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Exception\NoTabularResultException;
use OCA\OpenRegister\Exception\ReadOnlyQueryException;
use OCA\OpenRegister\Kernel\Contracts\BoundedQueryRunInterface;
use OCA\OpenRegister\Service\GraphQL\AdminQueryAudit;
use OCA\OpenRegister\Service\GraphQL\AdminQueryRequest;
use OCA\OpenRegister\Service\GraphQL\AdminQueryExport;
use OCA\OpenRegister\Kernel\Contracts\AdminQueryRunnerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * OperationsQueryController.
 *
 * @spec openspec/specs/admin-query-console/spec.md
 */
class OperationsQueryController extends Controller {

	/**
	 * The first-list flattener and CSV/JSON writer. It holds no state, so the controller builds it itself.
	 *
	 * @var AdminQueryExport
	 */
	private readonly AdminQueryExport $export;

	/**
	 * Constructor.
	 *
	 * @param IRequest         $request The HTTP request.
	 * @param AdminQueryRunnerInterface $runner  The read-only, bounded GraphQL runner.
	 * @param AdminQueryAudit  $audit   The run and download audit writer.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly AdminQueryRunnerInterface $runner,
		private readonly AdminQueryAudit $audit,
	) {
		$this->export = new AdminQueryExport();
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `POST /api/operations/query` — run a read-only query and answer the result.
	 *
	 * @return JSONResponse The GraphQL result, or 400 `READ_ONLY` when the query writes.
	 *
	 * @spec openspec/specs/admin-query-console/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function run(): JSONResponse {
		$request = $this->queryRequest();

		try {
			$result = $this->runQuery(request: $request);
		} catch (ReadOnlyQueryException $refusal) {
			$this->auditRun(
				request: $request,
				outcome: ['rows' => 0, 'truncated' => false, 'durationMs' => 0, 'outcome' => 'read-only-refused']
			);

			return $this->readOnlyResponse(refusal: $refusal);
		}

		$this->auditRun(request: $request, outcome: $this->outcomeOf(result: $result));

		return new JSONResponse($result);
	}//end run()

	/**
	 * `POST /api/operations/query/export` — run a query and download the first list.
	 *
	 * @return JSONResponse|DataDownloadResponse The file, 400 `READ_ONLY` when the query writes, or 422 when there is nothing to download.
	 *
	 * @spec openspec/specs/admin-query-console/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function export(): JSONResponse|DataDownloadResponse {
		$request = $this->queryRequest();
		$format = $this->exportFormat();

		try {
			$result = $this->runQuery(request: $request);
			$table = $this->export->tableOf(result: $result);
		} catch (ReadOnlyQueryException | NoTabularResultException $refusal) {
			return $this->refuseExport(request: $request, refusal: $refusal);
		}

		$this->auditExport(request: $request, outcome: [...$this->outcomeOf(result: $result), 'format' => $format]);

		return $this->download(table: $table, format: $format);
	}//end export()

	/**
	 * The query, variables and operation name the request carries.
	 *
	 * @return array{query: string, variables: array<string, mixed>, operation: string|null} The query request.
	 */
	private function queryRequest(): array {
		return [
			'query' => (string) $this->request->getParam('query', ''),
			'variables' => $this->variables(),
			'operation' => $this->operationName(),
		];
	}//end queryRequest()

	/**
	 * Run a query request through the bounded runner.
	 *
	 * @param array{query: string, variables: array<string, mixed>, operation: string|null} $request The query request.
	 *
	 * @return array<string, mixed> The GraphQL result.
	 *
	 * @throws ReadOnlyQueryException When the query writes.
	 */
	private function runQuery(array $request): array {
		return $this->runner->run(
			query: $request['query'],
			variables: $request['variables'],
			operationName: $request['operation']
		);
	}//end runQuery()

	/**
	 * The requested download format: `json` when asked for, `csv` otherwise.
	 *
	 * @return string `csv` or `json`.
	 */
	private function exportFormat(): string {
		if (strtolower((string) $this->request->getParam('format', 'csv')) === 'json') {
			return 'json';
		}

		return 'csv';
	}//end exportFormat()

	/**
	 * Audit a refused export and answer 400 `READ_ONLY` for a writing query or 422 `NO_LIST` when there is nothing to download.
	 *
	 * The audit row names the requested format, read from the request as export() does.
	 *
	 * @param array{query: string, variables: array<string, mixed>, operation: string|null} $request The query request.
	 * @param ReadOnlyQueryException|NoTabularResultException                               $refusal Why it was refused.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function refuseExport(array $request, ReadOnlyQueryException|NoTabularResultException $refusal): JSONResponse {
		$format = $this->exportFormat();
		if ($refusal instanceof ReadOnlyQueryException) {
			$this->auditExport(request: $request, outcome: $this->refusedOutcome(format: $format, outcome: 'read-only-refused'));

			return $this->readOnlyResponse(refusal: $refusal);
		}

		$this->auditExport(request: $request, outcome: $this->refusedOutcome(format: $format, outcome: 'no-list'));

		return new JSONResponse(['error' => 'NO_LIST', 'message' => $refusal->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
	}//end refuseExport()

	/**
	 * The 400 `READ_ONLY` answer to a query that writes.
	 *
	 * @param ReadOnlyQueryException $refusal The runner's refusal.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function readOnlyResponse(ReadOnlyQueryException $refusal): JSONResponse {
		return new JSONResponse(['error' => 'READ_ONLY', 'message' => $refusal->getMessage()], Http::STATUS_BAD_REQUEST);
	}//end readOnlyResponse()

	/**
	 * The table as a timestamped CSV or JSON download.
	 *
	 * @param array{columns: list<string>, rows: list<array<string, mixed>>} $table  The flattened first list.
	 * @param string                                                         $format `csv` or `json`.
	 *
	 * @return DataDownloadResponse The download.
	 */
	private function download(array $table, string $format): DataDownloadResponse {
		if ($format === 'json') {
			return new DataDownloadResponse($this->export->toJson(table: $table), $this->export->fileName(format: 'json'), 'application/json');
		}

		return new DataDownloadResponse($this->export->toCsv(table: $table), $this->export->fileName(format: 'csv'), 'text/csv');
	}//end download()

	/**
	 * The request's variables, an object or none.
	 *
	 * @return array<string, mixed> The variables.
	 */
	private function variables(): array {
		$variables = $this->request->getParam('variables');
		if (is_array($variables) === true) {
			return $variables;
		}

		return [];
	}//end variables()

	/**
	 * The request's operation name, or null.
	 *
	 * @return string|null The operation name.
	 */
	private function operationName(): ?string {
		$operationName = $this->request->getParam('operationName');
		if (is_string($operationName) === true && $operationName !== '') {
			return $operationName;
		}

		return null;
	}//end operationName()

	/**
	 * The audit outcome of a completed run, read from its extensions and errors.
	 *
	 * @param array<string, mixed> $result The GraphQL result.
	 *
	 * @return array{rows: int, truncated: bool, durationMs: int, outcome: string} The outcome.
	 */
	private function outcomeOf(array $result): array {
		$extensions = ($result['extensions'] ?? []);

		return [
			'rows' => (int) ($extensions['rows'] ?? 0),
			'truncated' => (bool) ($extensions['truncated'] ?? false),
			'durationMs' => (int) ($extensions['durationMs'] ?? 0),
			'outcome' => $this->classify(result: $result),
		];
	}//end outcomeOf()

	/**
	 * Whether a completed run was clean, timed out, or errored.
	 *
	 * @param array<string, mixed> $result The GraphQL result.
	 *
	 * @return string `ok`, `timeout` or `error`.
	 */
	private function classify(array $result): string {
		$errors = ($result['errors'] ?? []);
		if (is_array($errors) === false || $errors === []) {
			return 'ok';
		}

		foreach ($errors as $error) {
			if (($error['extensions']['code'] ?? null) === BoundedQueryRunInterface::TIMEOUT_CODE) {
				return 'timeout';
			}
		}

		return 'error';
	}//end classify()

	/**
	 * The outcome shape of a refused export.
	 *
	 * @param string $format  The requested format.
	 * @param string $outcome The outcome word.
	 *
	 * @return array{rows: int, truncated: bool, durationMs: int, outcome: string, format: string} The outcome.
	 */
	private function refusedOutcome(string $format, string $outcome): array {
		return ['rows' => 0, 'truncated' => false, 'durationMs' => 0, 'outcome' => $outcome, 'format' => $format];
	}//end refusedOutcome()

	/**
	 * Write a `query.run` audit row.
	 *
	 * @param array{query: string, variables: array<string, mixed>, operation: string|null} $request The query request.
	 * @param array<string, mixed>                                                          $outcome The run outcome.
	 *
	 * @return void
	 */
	private function auditRun(array $request, array $outcome): void {
		$this->audit->record(
			action: AdminQueryAudit::ACTION_RUN,
			request: AdminQueryRequest::fromArray(request: $request),
			outcome: $outcome
		);
	}//end auditRun()

	/**
	 * Write a `query.export` audit row.
	 *
	 * @param array{query: string, variables: array<string, mixed>, operation: string|null} $request The query request.
	 * @param array<string, mixed>                                                          $outcome The run outcome, including the requested format.
	 *
	 * @return void
	 */
	private function auditExport(array $request, array $outcome): void {
		$this->audit->record(
			action: AdminQueryAudit::ACTION_EXPORT,
			request: AdminQueryRequest::fromArray(request: $request),
			outcome: $outcome
		);
	}//end auditExport()
}//end class
