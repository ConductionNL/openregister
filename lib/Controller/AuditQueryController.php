<?php

/**
 * OpenRegister Audit Query Controller
 *
 * Admin-only v2 API surface for querying and exporting audit-entry objects
 * across every app/register/schema in the instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-2.1
 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-2.2
 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-3.1
 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-3.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Service\Export\SpreadsheetCell;
use DateTime;
use OCA\OpenRegister\Controller\Support\AdministratorOnlyGate;
use OCA\OpenRegister\Controller\Support\AuditQueryControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\AuditQueryServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Handles GET /api/v2/audit and GET /api/v2/audit/export.
 *
 * Admin-only: neither action carries `@NoAdminRequired`, so Nextcloud's
 * framework-level default (admin required) applies; `requireAdmin()` is a
 * defence-in-depth body-level check mirroring {@see AuditTrailController},
 * this app's existing admin-gated audit surface.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-2.1
 */
class AuditQueryController extends Controller {
	/**
	 * The CSV export's columns, in order; `data` holds the entry's data as JSON.
	 *
	 * @var list<string>
	 */
	private const CSV_COLUMNS = ['id', 'registerId', 'schemaId', 'objectId', 'data', 'created', 'userId'];

	/**
	 * Cross-schema audit-entry query service.
	 *
	 * @var AuditQueryServiceInterface
	 */
	private readonly AuditQueryServiceInterface $auditQueryService;

	/**
	 * Active user session for the admin gate.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for the admin gate.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object.
	 * @param AuditQueryControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		AuditQueryControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->auditQueryService = $services->auditQueryService;
		$this->userSession = $services->userSession;
		$this->groupManager = $services->groupManager;

	}//end __construct()

	/**
	 * Gate every action on this controller on NC-admin membership.
	 *
	 * @return JSONResponse|null 401 when anonymous, 403 when non-admin, null when allowed.
	 */
	private function requireAdmin(): ?JSONResponse {
		$gate = new AdministratorOnlyGate(userSession: $this->userSession, groupManager: $this->groupManager);

		return $gate->refusal(forbidden: 'Forbidden: this endpoint is admin-only');
	}//end requireAdmin()

	/**
	 * Extract the audit-query filters from the request.
	 *
	 * @return array<string, mixed>
	 */
	private function extractFilters(): array {
		$filters = [];
		foreach (['registerId', 'schemaId', 'objectId', 'app', 'timestampStart', 'timestampEnd', 'sort'] as $key) {
			$value = $this->request->getParam($key);
			if ($value !== null && $value !== '') {
				$filters[$key] = $value;
			}
		}

		return $filters;
	}//end extractFilters()

	/**
	 * `GET /api/v2/audit` — query audit-entry objects across all apps/schemas.
	 *
	 * @return JSONResponse Response shaped `{entries, total, limit, offset}`.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-2.1
	 */
	public function query(): JSONResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		$result = $this->auditQueryService->query(query: $this->listQuery(defaultLimit: '50'));

		return new JSONResponse(data: $result);
	}//end query()

	/**
	 * `GET /api/v2/audit/export` — export the same query as CSV (default) or JSON.
	 *
	 * @return JSONResponse|DataDownloadResponse CSV download, or JSON body when `?format=json`.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-2.1
	 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-3.1
	 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-3.2
	 */
	public function export(): JSONResponse|DataDownloadResponse {
		$denial = $this->requireAdmin();
		if ($denial !== null) {
			return $denial;
		}

		$format = (string)$this->request->getParam('format', 'csv');
		// Export defaults to the maximum page size (still clamped by the
		// service to [1, 200]) so a single call carries as much of the
		// filtered result set as the clamp allows.
		$result = $this->auditQueryService->query(query: $this->listQuery(defaultLimit: '200'));

		if (strtolower($format) === 'json') {
			return new JSONResponse(data: self::exportBody(result: $result));
		}

		$csv = $this->buildCsvFromAuditEntries(entries: $result['entries']);
		$filename = sprintf('audit-export_%s.csv', (new DateTime())->format('Y-m-d_His'));

		return new DataDownloadResponse($csv, $filename, 'text/csv');
	}//end export()

	/**
	 * The page and filters of this request, as the audit query reads them.
	 *
	 * @param string $defaultLimit The page size when the request names none.
	 *
	 * @return ListQuery The query for the audit service.
	 */
	private function listQuery(string $defaultLimit): ListQuery {
		$limit = (int)$this->request->getParam('limit', $defaultLimit);
		$offset = (int)$this->request->getParam('offset', '0');

		return new ListQuery(limit: $limit, offset: $offset, filters: $this->extractFilters());
	}//end listQuery()

	/**
	 * The JSON export body: the entries and the page they came from.
	 *
	 * @param array<string, mixed> $result The audit service's answer.
	 *
	 * @return array{entries: mixed, total: mixed, limit: mixed, offset: mixed}
	 */
	private static function exportBody(array $result): array {
		return [
			'entries' => $result['entries'],
			'total' => $result['total'],
			'limit' => $result['limit'],
			'offset' => $result['offset'],
		];
	}//end exportBody()

	/**
	 * Flatten audit entries into a CSV string.
	 *
	 * Columns: id, registerId, schemaId, objectId, data (JSON), created, userId.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries as returned by AuditQueryServiceInterface::query().
	 *
	 * @return string The CSV document (including header row).
	 *
	 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-3.1
	 */
	private function buildCsvFromAuditEntries(array $entries): string {
		$handle = fopen('php://temp', 'r+');

		fputcsv($handle, self::CSV_COLUMNS);
		foreach ($entries as $entry) {
			fputcsv($handle, self::csvRowFor(entry: $entry));
		}

		rewind($handle);
		$csv = stream_get_contents($handle);
		fclose($handle);

		if ($csv === false) {
			return '';
		}

		return $csv;
	}//end buildCsvFromAuditEntries()

	/**
	 * One CSV row for an entry: a missing column is empty, the data column is JSON.
	 *
	 * @param array<string, mixed> $entry One audit entry.
	 *
	 * @return array<int, mixed> The cells, in CSV_COLUMNS order, made safe for a spreadsheet.
	 *
	 * @spec openspec/changes/public-audit-query-endpoint/tasks.md#task-3.1
	 */
	private static function csvRowFor(array $entry): array {
		$row = [];
		foreach (self::CSV_COLUMNS as $column) {
			$row[] = ($entry[$column] ?? '');
		}

		$row[array_search('data', self::CSV_COLUMNS, true)] = json_encode($entry['data'] ?? []);

		return SpreadsheetCell::csvRow(row: $row);
	}//end csvRowFor()
}//end class
