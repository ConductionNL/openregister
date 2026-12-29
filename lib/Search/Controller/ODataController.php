<?php

/**
 * OpenRegister ODataController
 *
 * An OData v4 read endpoint for BI tools (Power BI, Tableau, Qlik, Excel):
 * `GET /api/odata` lists one entity set per register/schema pair the caller
 * may read, `GET /api/odata/$metadata` describes them in CSDL, and
 * `GET /api/odata/{register}/{schema}` serves a page with `$filter`,
 * `$select`, `$orderby`, `$top`, `$skip` and `$count`, 100 rows by default
 * and `@odata.nextLink` to the next page. Basic auth with an app password
 * works as on every Nextcloud API; RBAC, multi-tenancy, property rules and
 * doelbinding apply as on the REST list.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Service\OData\ODataRefusal;
use OCA\OpenRegister\Search\Service\OData\ODataService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IURLGenerator;

/**
 * Serves the OData v4 documents and entity sets.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
class ODataController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest      $request The current request.
	 * @param ODataService  $odata   Builds the documents and pages.
	 * @param IURLGenerator $urls    Gives the service root URL.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function __construct(
		IRequest $request,
		private readonly ODataService $odata,
		private readonly IURLGenerator $urls,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The service document.
	 *
	 * @return JSONResponse `{@odata.context, value: [{name, kind, url}]}`.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function service(): JSONResponse {
		return self::odataJson(data: $this->odata->serviceDocument(serviceRoot: $this->serviceRoot()));
	}//end service()

	/**
	 * The CSDL metadata document.
	 *
	 * @return DataDisplayResponse The XML.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function metadata(): DataDisplayResponse {
		$response = new DataDisplayResponse($this->odata->metadata(), 200, ['Content-Type' => 'application/xml']);
		$response->addHeader('OData-Version', '4.0');

		return $response;
	}//end metadata()

	/**
	 * One page of an entity set.
	 *
	 * @param string $register The register's slug or id.
	 * @param string $schema   The schema's slug or id.
	 *
	 * @return JSONResponse The OData collection; 400 on a bad option, 404 for an unknown or unreadable pair.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 *
	 * @no-admin-idor-exempt Guarded downstream: ODataService reads the page through ObjectService::searchObjectsPaginated (RBAC + multitenancy),
	 *   after the schema-level read check (SchemaPermissionCheck) and with property read rules applied.
	 */
	public function entitySet(string $register, string $schema): JSONResponse {
		try {
			$page = $this->odata->entitySet(
				address: ['root' => $this->serviceRoot(), 'register' => $register, 'schema' => $schema],
				params: $this->request->getParams()
			);
		} catch (ODataRefusal $refusal) {
			return self::odataJson(data: $refusal->body, status: $refusal->status);
		}

		return self::odataJson(data: $page);
	}//end entitySet()

	/**
	 * The service root URL, ending in `/`.
	 *
	 * @return string
	 */
	private function serviceRoot(): string {
		return rtrim($this->urls->linkToRouteAbsolute(AppIdentity::APP_ID.'.oData.service'), '/').'/';
	}//end serviceRoot()

	/**
	 * A JSON response carrying the OData version header.
	 *
	 * @param array<string, mixed> $data   The body.
	 * @param int                  $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function odataJson(array $data, int $status=200): JSONResponse {
		$response = new JSONResponse($data, $status);
		$response->addHeader('OData-Version', '4.0');
		$response->addHeader('Content-Type', 'application/json;odata.metadata=minimal');

		return $response;
	}//end odataJson()
}//end class
