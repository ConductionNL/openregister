<?php

/**
 * A stored decision table as a DMN 1.3 download
 * (`GET /api/decision-tables/{id}/dmn`).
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
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use JsonException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Dmn\DecisionTableStore;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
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
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md
 */
class DecisionTableInterchangeController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest           $request The request.
	 * @param DecisionTableStore $tables  Finds the table with the caller's own read rights.
	 * @param DmnExport          $export  Writes a table as DMN 1.3 XML.
	 */
	public function __construct(
		IRequest $request,
		private readonly DecisionTableStore $tables,
		private readonly DmnExport $export,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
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
	 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
	 */
	#[NoAdminRequired]
	public function exportDmn(string $id): DataDownloadResponse|JSONResponse {
		try {
			$table = $this->tables->findReadable(reference: $id);
		} catch (UnexpectedValueException $ambiguous) {
			return new JSONResponse(['error' => $ambiguous->getMessage()], Http::STATUS_CONFLICT);
		}

		if ($table === null) {
			return new JSONResponse(['error' => 'No decision table: ' . $id], Http::STATUS_NOT_FOUND);
		}

		try {
			$xml = $this->export->export(table: $table);
		} catch (JsonException $broken) {
			return new JSONResponse(['error' => 'The table could not be written as DMN: ' . $broken->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$name = (string)preg_replace('/[^A-Za-z0-9._-]+/', '-', trim((string)($table['key'] ?? '')));
		if (trim($name, '-.') === '') {
			$name = 'decision-table';
		}

		return new DataDownloadResponse($xml, $name . '.dmn', 'application/xml');
	}//end exportDmn()
}//end class
