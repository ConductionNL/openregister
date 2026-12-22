<?php

/**
 * OpenRegister Flow Transfer Controller
 *
 * Exports flows as a portable document and imports one, with a preview first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowPortability;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Administrator-only: there is no `#[NoAdminRequired]` on any action.
 *
 * Flows are moved between instances and organisations here, not through occ:
 * occ runs without a user, and a flow is read and written as a user in an
 * organisation. The reads and writes go through the flow service as the
 * calling administrator, in their active organisation.
 *
 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md
 */
class FlowTransferController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string          $appName     The app id.
	 * @param IRequest        $request     The request.
	 * @param FlowPortability $portability Exports, previews and imports flows.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly FlowPortability $portability,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * GET /api/flows/export: the portable document of the named flows or of one configuration's flows.
	 *
	 * Query: `ids` (a list, or a comma-separated string of flow uuids) and/or `configuration`.
	 *
	 * @return JSONResponse 200 with the document; 400 when nothing is named; 404 when a named flow is not the caller's.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-exports-flows-through-the-api
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function export(): JSONResponse {
		try {
			$document = $this->portability->export(
				uuids: $this->ids(),
				configuration: $this->stringParam(key: 'configuration')
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => 'No such flow.'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($document);
	}//end export()

	/**
	 * POST /api/flows/import/preview: what an import of the document would do, writing nothing.
	 *
	 * Body: `document` (the export document, or a list of flows) and an optional `configuration`.
	 *
	 * @return JSONResponse 200 with `flows` (one report per flow) and `summary`; 400 for a document that is not one.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-administrator-imports-flows-after-a-preview
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function preview(): JSONResponse {
		try {
			$report = $this->portability->preview(
				document: $this->document(),
				configuration: $this->stringParam(key: 'configuration')
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($report);
	}//end preview()

	/**
	 * POST /api/flows/import: import the document.
	 *
	 * New flows arrive as disabled drafts; a changed graph on a published flow
	 * becomes a new draft version, which an administrator publishes. Nothing is
	 * published by the import.
	 *
	 * @return JSONResponse 200 with the per-flow report and summary; 400 for a document that is not one.
	 *
	 * @spec openspec/changes/portable-flows/specs/flow-portability/spec.md#requirement-an-import-onto-a-published-flow-becomes-a-new-draft-version
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function import(): JSONResponse {
		try {
			$report = $this->portability->import(
				document: $this->document(),
				configuration: $this->stringParam(key: 'configuration')
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($report);
	}//end import()

	/**
	 * The import document from the body: `document`, or the body itself when it carries `flows`.
	 *
	 * @return mixed
	 */
	private function document(): mixed {
		$document = $this->request->getParam('document');
		if (is_string($document) === true) {
			$document = json_decode($document, true);
		}

		if ($document !== null) {
			return $document;
		}

		$flows = $this->request->getParam('flows');
		if ($flows === null) {
			return null;
		}

		return ['flows' => $flows];
	}//end document()

	/**
	 * The flow uuids the `ids` parameter names.
	 *
	 * @return list<string>
	 */
	private function ids(): array {
		$ids = $this->request->getParam('ids', []);
		if (is_string($ids) === true) {
			$ids = explode(',', $ids);
		}

		$uuids = [];
		foreach ((array)$ids as $id) {
			$id = trim((string)$id);
			if ($id !== '') {
				$uuids[] = $id;
			}
		}

		return array_values(array_unique($uuids));
	}//end ids()

	/**
	 * A trimmed string parameter, or null when absent or empty.
	 *
	 * @param string $key The parameter name.
	 *
	 * @return string|null
	 */
	private function stringParam(string $key): ?string {
		$value = $this->request->getParam($key);
		if (is_scalar($value) === false || trim((string)$value) === '') {
			return null;
		}

		return trim((string)$value);
	}//end stringParam()
}//end class
