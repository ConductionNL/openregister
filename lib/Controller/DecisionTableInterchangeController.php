<?php

/**
 * Stored decision tables as DMN 1.3: export
 * (`GET /api/decision-tables/{id}/dmn`) and import
 * (`POST /api/decision-tables/import/dmn`).
 *
 * A separate controller because a decision table is an object in the
 * `decision-tables` register, not a flow: who may read one is that register's
 * RBAC, not a flow right.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use JsonException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Dmn\DecisionTableStore;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnImport;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use UnexpectedValueException;

/**
 * The DMN interchange endpoints of the decision-table register.
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md
 */
class DecisionTableInterchangeController extends Controller {
	/**
	 * Writes a table as DMN 1.3 XML; it holds no state, so the controller builds its own.
	 *
	 * @var DmnExport
	 */
	private readonly DmnExport $export;

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request The request.
	 * @param DecisionTableStore $tables  Finds the table with the caller's own read rights.
	 * @param DmnImport          $import  Reads DMN 1.3 XML into a table, or a report of what it refused.
	 */
	public function __construct(
		IRequest $request,
		private readonly DecisionTableStore $tables,
		private readonly DmnImport $import,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->export = new DmnExport();
	}//end __construct()

	/**
	 * One decision table as a DMN 1.3 file.
	 *
	 * The table is found by its key or uuid with the caller's RBAC and
	 * multitenancy, so a table the caller may not read answers 404, the same
	 * as one that does not exist. Two readable tables with one key answer 409:
	 * exporting either would hand over a table nobody chose.
	 *
	 * @param string $id The table's key or uuid.
	 *
	 * @return DataDownloadResponse|JSONResponse The `.dmn` download, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Guarded in the store: the table is read with the
	 * caller's own RBAC and multitenancy (`DecisionTableStore::findReadable()`),
	 * so a table out of the caller's reach answers 404.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	#[NoAdminRequired]
	public function exportDmn(string $id): DataDownloadResponse|JSONResponse {
		$table = $this->readableTable(id: $id);
		if ($table instanceof JSONResponse) {
			return $table;
		}

		try {
			$xml = $this->export->export(table: $table);
		} catch (JsonException $broken) {
			return new JSONResponse(['error' => 'The table could not be written as DMN: ' . $broken->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new DataDownloadResponse($xml, self::downloadName(table: $table), 'application/xml');
	}//end exportDmn()

	/**
	 * The table the caller may read under this key or uuid, or the refusal: 409 when two
	 * readable tables share the key, 404 when none is readable.
	 *
	 * @param string $id The table's key or uuid.
	 *
	 * @return array<string, mixed>|JSONResponse The table, or the refusal.
	 */
	private function readableTable(string $id): array|JSONResponse {
		try {
			$table = $this->tables->findReadable(reference: $id);
		} catch (UnexpectedValueException $ambiguous) {
			return new JSONResponse(['error' => $ambiguous->getMessage()], Http::STATUS_CONFLICT);
		}

		if ($table === null) {
			return new JSONResponse(['error' => 'No decision table: ' . $id], Http::STATUS_NOT_FOUND);
		}

		return $table;
	}//end readableTable()

	/**
	 * The download's file name: the table's key made safe for a file name, `decision-table` when nothing is left.
	 *
	 * @param array<string, mixed> $table The table.
	 *
	 * @return string The file name, with `.dmn`.
	 */
	private static function downloadName(array $table): string {
		$name = (string)preg_replace('/[^A-Za-z0-9._-]+/', '-', trim((string)($table['key'] ?? '')));
		if (trim($name, '-.') === '') {
			$name = 'decision-table';
		}

		return $name . '.dmn';
	}//end downloadName()

	/**
	 * A DMN 1.3 file as a new decision table, with the report of what it did.
	 *
	 * Body: `xml` (or a `file` upload, or the raw body) and, for a file with
	 * more than one decision, `decision` (its id or name). Answers 201 with
	 * the uuid, the table and the report; 422 with the report when anything
	 * was refused (nothing is stored); 409 when a table the caller can read
	 * already has the key; 403 when the register refuses the caller the write.
	 * The report is returned in every case, so a refusal names what to fix.
	 *
	 * @return JSONResponse The created table and report, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Creates, reads nothing by id: the write goes
	 * through the register's RBAC and multitenancy
	 * (`DecisionTableStore::createAsCaller()`), and the duplicate check reads
	 * only tables the caller can see.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	#[NoAdminRequired]
	public function importDmn(): JSONResponse {
		$result = $this->import->import(xml: $this->requestedXml(), decision: $this->decisionParam());
		$report = $result['report'];
		$table  = $result['table'];
		if ($table === null) {
			return new JSONResponse(['error' => 'The DMN file was not imported.', 'report' => $report], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$clash = $this->clash(key: (string)($table['key'] ?? ''));
		if ($clash !== null) {
			return new JSONResponse(['error' => $clash, 'report' => $report], Http::STATUS_CONFLICT);
		}

		return $this->store(result: $result);
	}//end importDmn()

	/**
	 * Store an imported table as the caller: 201 with its uuid, 403 when the register
	 * refuses the caller the write, 422 when the save refuses the table. The report goes along every time.
	 *
	 * @param array $result The import's result: the table (not null here) and its report.
	 *
	 * @return JSONResponse The created table and report, or the refusal.
	 */
	private function store(array $result): JSONResponse {
		['table' => $table, 'report' => $report] = $result;

		try {
			$uuid = $this->tables->createAsCaller(table: $table);
		} catch (NotAuthorizedException $denied) {
			return new JSONResponse(['error' => $denied->getMessage(), 'report' => $report], Http::STATUS_FORBIDDEN);
		} catch (Exception $refused) {
			return new JSONResponse(['error' => $refused->getMessage(), 'report' => $report], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse(['uuid' => $uuid, 'table' => $table, 'report' => $report], Http::STATUS_CREATED);
	}//end store()

	/**
	 * Why the key is taken, when a table the caller can read already carries it.
	 *
	 * @param string $key The imported table's key.
	 *
	 * @return string|null The refusal, or null when the key is free.
	 */
	private function clash(string $key): ?string {
		try {
			$existing = $this->tables->findReadable(reference: $key);
		} catch (UnexpectedValueException $ambiguous) {
			$existing = [$ambiguous->getMessage()];
		}

		if ($existing === null) {
			return null;
		}

		return sprintf('A decision table with the key "%s" already exists; change the decision id or update that table.', $key);
	}//end clash()

	/**
	 * The DMN document: the `xml` parameter, else an uploaded `file`, else the raw body.
	 *
	 * @return string The XML, empty when there is none.
	 */
	private function requestedXml(): string {
		$xml = $this->request->getParam('xml', '');
		if (is_string($xml) === true && trim($xml) !== '') {
			return $xml;
		}

		$uploaded = self::uploadedPath(upload: $this->request->getUploadedFile('file'));
		if ($uploaded !== null) {
			return (string)file_get_contents($uploaded);
		}

		return (string)file_get_contents('php://input');
	}//end requestedXml()

	/**
	 * The temporary path of an uploaded `file`, or null when the request carries no real upload.
	 *
	 * @param mixed $upload What the request gives for `file`.
	 *
	 * @return string|null The path PHP stored the upload at.
	 */
	private static function uploadedPath($upload): ?string {
		if (is_array($upload) === true && is_string($upload['tmp_name'] ?? null) === true && is_uploaded_file($upload['tmp_name']) === true) {
			return $upload['tmp_name'];
		}

		return null;
	}//end uploadedPath()

	/**
	 * The decision asked for, null when none was named.
	 *
	 * @return string|null The id or name.
	 */
	private function decisionParam(): ?string {
		$decision = $this->request->getParam('decision');
		if (is_string($decision) === false || trim($decision) === '') {
			return null;
		}

		return $decision;
	}//end decisionParam()
}//end class
