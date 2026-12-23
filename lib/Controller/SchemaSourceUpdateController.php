<?php

/**
 * OpenRegister SchemaSourceUpdateController.
 *
 * Update from source, the check: GET /api/schemas/{id}/source-update for a schema imported from a schema provider.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\LastCheck;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateCheck;
use OCA\OpenRegister\Service\SchemaImport\Check\SourceUpdateFailure;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Answers what an update from the provider would change: the upstream version, the three-way
 * diff and whether it is breaking. Writes only importSource.lastCheck; applying stays with reimport.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SchemaSourceUpdateController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request The request.
	 * @param SourceUpdateCheck $check   The update check.
	 */
	public function __construct(
		IRequest $request,
		private readonly SourceUpdateCheck $check,
	) {
		parent::__construct(appName: 'openregister', request: $request);
	}//end __construct()

	/**
	 * Check a provider-imported schema against its source.
	 *
	 * @param int $id The schema id.
	 *
	 * @return JSONResponse {upstream, diff, classification, breaking}, or the error model.
	 *
	 * @auth admin-only Nextcloud's default posture, like reimport: no NoAdminRequired attribute.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $id matches the {id} URL route parameter.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function show(int $id): JSONResponse {
		$lastCheck = new LastCheck(at: (new DateTimeImmutable())->format(DateTimeInterface::ATOM));
		try {
			return new JSONResponse(data: $this->check->checkById(schemaId: $id, lastCheck: $lastCheck));
		} catch (DoesNotExistException) {
			$body = ['error' => 'schema_not_found', 'message' => 'There is no schema with this id.', 'detail' => []];
			return new JSONResponse(data: $body, statusCode: Http::STATUS_NOT_FOUND);
		} catch (SchemaFetchException $e) {
			return new JSONResponse(data: $e->toArray(), statusCode: $e->httpStatus);
		} catch (SchemaImportException $e) {
			return new JSONResponse(data: (new SourceUpdateFailure())->body(exception: $e), statusCode: $e->getHttpStatus());
		}
	}//end show()
}//end class
