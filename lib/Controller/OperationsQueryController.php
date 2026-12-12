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

use DateTime;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Exception\NoTabularResultException;
use OCA\OpenRegister\Exception\ReadOnlyQueryException;
use OCA\OpenRegister\Kernel\Contracts\BoundedQueryRunInterface;
use OCA\OpenRegister\Service\GraphQL\AdminQueryAudit;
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
	 * Constructor.
	 *
	 * @param IRequest         $request The HTTP request.
	 * @param AdminQueryRunnerInterface $runner  The read-only, bounded GraphQL runner.
	 * @param AdminQueryExport $export  The first-list flattener and CSV/JSON writer.
	 * @param AdminQueryAudit  $audit   The run and download audit writer.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly AdminQueryRunnerInterface $runner,
		private readonly AdminQueryExport $export,
		private readonly AdminQueryAudit $audit,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `POST /api/operations/query` — run a read-only query and answer the result.
	 *
	 * @return JSONResponse The GraphQL result, or 400 `READ_ONLY` when the query writes.
	 *
	 * @spec openspec/specs/admin-query-console/spec.md
	 */
	public function run(): JSONResponse {
		$input = $this->queryInput(action: AdminQueryAudit::ACTION_RUN);

		try {
			$result = $this->runQuery(input: $input);
		} catch (ReadOnlyQueryException $refusal) {
			$this->auditOf(input: $input, outcome: $this->refusedOutcome(outcome: 'read-only-refused'));

			return $this->refusal(error: 'READ_ONLY', refusal: $refusal);
		}

		$this->auditOf(input: $input, outcome: $this->outcomeOf(result: $result));

		return new JSONResponse($result);
	}//end run()

	/**
	 * `POST /api/operations/query/export` — run a query and download the first list.
	 *
	 * @return JSONResponse|DataDownloadResponse The file, 400 `READ_ONLY` when the query writes, or 422 when there is nothing to download.
	 *
	 * @spec openspec/specs/admin-query-console/spec.md
	 */
	public function export(): JSONResponse|DataDownloadResponse {
		$input = $this->queryInput(action: AdminQueryAudit::ACTION_EXPORT);
		$format = $this->exportFormat();

		try {
			$result = $this->runQuery(input: $input);
			$table = $this->export->tableOf(result: $result);
		} catch (ReadOnlyQueryException | NoTabularResultException $refusal) {
			[$outcome, $error] = $this->exportRefusal(refusal: $refusal);
			$this->auditOf(input: $input, outcome: [...$this->refusedOutcome(outcome: $outcome), 'format' => $format]);

			return $this->refusal(error: $error, refusal: $refusal);
		}

		$this->auditOf(input: $input, outcome: [...$this->outcomeOf(result: $result), 'format' => $format]);

		return $this->download(table: $table, format: $format);
	}//end export()

	/**
	 * The query, variables and operation name of the request, with the audit action they are recorded under.
	 *
	 * @param string $action The audit action (`query.run` or `query.export`).
	 *
	 * @return array{action: string, query: string, variables: array<string, mixed>, operation: string|null} The input.
	 */
	private function queryInput(string $action): array {
		return [
			'action' => $action,
			'query' => (string) $this->request->getParam('query', ''),
			'variables' => $this->variables(),
			'operation' => $this->operationName(),
		];
	}//end queryInput()

	/**
	 * Run the request's query through the read-only, bounded runner.
	 *
	 * @param array{action: string, query: string, variables: array<string, mixed>, operation: string|null} $input The input.
	 *
	 * @return array<string, mixed> The GraphQL result.
	 *
	 * @throws ReadOnlyQueryException When the query writes.
	 */
	private function runQuery(array $input): array {
		return $this->runner->run(query: $input['query'], variables: $input['variables'], operationName: $input['operation']);
	}//end runQuery()

	/**
	 * The requested download format: `json` when asked for (in any case), `csv` otherwise.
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
	 * The download of a flattened first list, named after the current minute.
	 *
	 * @param array<mixed> $table  The flattened first list.
	 * @param string       $format `csv` or `json`.
	 *
	 * @return DataDownloadResponse The file.
	 */
	private function download(array $table, string $format): DataDownloadResponse {
		$name = 'query-' . (new DateTime())->format('Ymd-Hi') . '.' . $format;
		if ($format === 'json') {
			return new DataDownloadResponse($this->export->toJson(table: $table), $name, 'application/json');
		}

		return new DataDownloadResponse($this->export->toCsv(table: $table), $name, 'text/csv');
	}//end download()

	/**
	 * The audit outcome word and error code of a refused download.
	 *
	 * @param Exception $refusal The refusal: a writing query or a result with no list.
	 *
	 * @return array{0: string, 1: string} The outcome word and the error code.
	 */
	private function exportRefusal(Exception $refusal): array {
		if ($refusal instanceof NoTabularResultException) {
			return ['no-list', 'NO_LIST'];
		}

		return ['read-only-refused', 'READ_ONLY'];
	}//end exportRefusal()

	/**
	 * The error answer of a refused query.
	 *
	 * @param string    $error   The error code (`READ_ONLY` or `NO_LIST`).
	 * @param Exception $refusal The refusal.
	 *
	 * @return JSONResponse 400 for `READ_ONLY`, 422 for `NO_LIST`.
	 */
	private function refusal(string $error, Exception $refusal): JSONResponse {
		$status = Http::STATUS_BAD_REQUEST;
		if ($error === 'NO_LIST') {
			$status = Http::STATUS_UNPROCESSABLE_ENTITY;
		}

		return new JSONResponse(['error' => $error, 'message' => $refusal->getMessage()], $status);
	}//end refusal()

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
	 * The outcome shape of a refused query.
	 *
	 * @param string $outcome The outcome word.
	 *
	 * @return array{rows: int, truncated: bool, durationMs: int, outcome: string} The outcome.
	 */
	private function refusedOutcome(string $outcome): array {
		return ['rows' => 0, 'truncated' => false, 'durationMs' => 0, 'outcome' => $outcome];
	}//end refusedOutcome()

	/**
	 * Write the audit row of a run or a download.
	 *
	 * @param array{action: string, query: string, variables: array<string, mixed>, operation: string|null} $input   The input.
	 * @param array<string, mixed>                                                                         $outcome The outcome.
	 *
	 * @return void
	 */
	private function auditOf(array $input, array $outcome): void {
		$this->audit->record(...$input, outcome: $outcome);
	}//end auditOf()
}//end class
