<?php

/**
 * GeoController: geo-search, GeoJSON and WFS answers over the object listing.
 *
 * Moved from ObjectsController unchanged (search.md S4c). Each endpoint reshapes the
 * rows the object listing (Core, {@see ObjectListingInterface}) lets the caller read,
 * so none of them adds data access. URLs and verbs are those of the object API.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectListingInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SpatialFilterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\Service\Geo\FeatureShape;
use OCA\OpenRegister\Search\Service\Geo\GeoFeatureCollectionBuilderInterface;
use OCA\OpenRegister\Search\Service\Geo\GeoResponseCrsFactory;
use OCA\OpenRegister\Search\Service\Geo\GeoResponseCrsInterface;
use OCA\OpenRegister\Search\Service\Geo\GetFeatureRequest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * The geo endpoints of the object API.
 *
 * @spec openspec/specs/geo-metadata-kaart/spec.md
 */
class GeoController extends Controller {

	/**
	 * The keys of a geo-search body that say where to search, not what to list.
	 *
	 * @var array<int, string>
	 */
	private const GEO_SEARCH_BODY_KEYS = ['geometry', 'property'];

	/**
	 * Constructor.
	 *
	 * @param IRequest                              $request           The request.
	 * @param ObjectListingInterface                $listing           The object listing of the request.
	 * @param SpatialFilterInterface|null           $spatialFilter     Parses geo filters and post-filters rows by them.
	 * @param GeoFeatureCollectionBuilderInterface|null $geoFeatureBuilder The GeoJSON feature builder.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectListingInterface $listing,
		private readonly ?SpatialFilterInterface $spatialFilter=null,
		private readonly ?GeoFeatureCollectionBuilderInterface $geoFeatureBuilder=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Geo-search endpoint — POST /api/objects/{register}/{schema}/geo-search.
	 *
	 * Body shape (per REQ-GEO-004):
	 *   {
	 *     "geometry": {
	 *       "within":     <GeoJSON Polygon | MultiPolygon>,
	 *       "intersects": <GeoJSON Polygon | MultiPolygon>
	 *     },
	 *     "property": "<optional geo property name>"
	 *   }
	 *
	 * Either `within` or `intersects` (or both) MAY appear; both are
	 * AND-composed. Underlying listing query honours the standard
	 * filter / pagination params from the same request.
	 *
	 * @param string                    $register      Register slug or id.
	 * @param string                    $schema        Schema slug or id.
	 * @param ObjectOperationsInterface $objectService Object service via DI.
	 *
	 * @return Response
	 *
	 * @NoAdminRequired
	 * @PublicPage
	 *
	 * @spec openspec/archive/retrofit-annotate-openregister-2026-04-23/tasks.md
	 * @spec openspec/specs/geo-metadata-kaart/spec.md#requirement-req-geomap-002-records-with-a-geometry-can-be-seen-and-searched-on-a-map
	 */
	#[UserRateLimit(limit: 300, period: 60)]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function geoSearch(string $register, string $schema, ObjectOperationsInterface $objectService): Response {
		if ($this->spatialFilter === null) {
			return new JSONResponse(data: ['error' => 'Geo filtering primitives not configured'], statusCode: 501);
		}

		try {
			$filters = $this->spatialFilter->fromGeoSearchBody(body: $this->request->getParams());
		} catch (\InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: 422);
		}

		// Reuse the standard listing path, then post-filter. The body's own
		// keys are not filters on the listing: a filter on a property the
		// schema does not declare matches nothing, so `geometry` reaching the
		// listing emptied every geo-search before the post-filter ran.
		$withheld = self::GEO_SEARCH_BODY_KEYS;
		$listing  = $this->listing->renderScopedListing(register: $register, schema: $schema, objectService: $objectService, withheldParams: $withheld);

		return $this->geoFilteredListing(listing: $listing, filters: $filters);
	}//end geoSearch()

	/**
	 * Export a register/schema's objects as a GeoJSON FeatureCollection.
	 *
	 * Reuses the standard listing path, so the result is already scoped
	 * to the objects the caller may read — this endpoint adds no new data
	 * access and therefore no IDOR surface (the listing applies per-object
	 * RBAC). Objects without a geometry are omitted.
	 *
	 * Supports `?_fields=title,status` to restrict Feature properties
	 * (geometry is always retained), `?geo.property=` to pick the geo
	 * property, and the standard geo filter params (REQ-GEO-008).
	 *
	 * @param string                    $register      Register slug or id.
	 * @param string                    $schema        Schema slug or id.
	 * @param ObjectOperationsInterface $objectService Object service via DI.
	 *
	 * @return JSONResponse A GeoJSON FeatureCollection (application/geo+json).
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Read access is enforced by the delegated object
	 *   listing (per-object RBAC via scopedGeoRows()); this method only
	 *   reshapes the already-scoped rows and accesses no object by id.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GeoResponseCrsFactory is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function geoJson(string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$crs = $this->negotiatedCrs();
		if ($crs instanceof JSONResponse) {
			return $crs;
		}

		$params = $this->request->getParams();
		$rows   = $this->scopedGeoRows(register: $register, schema: $schema, objectService: $objectService);

		$collection = $this->geoFeatureBuilder->buildFeatureCollection(
			rows: $rows,
			shape: new FeatureShape(geoProperty: $this->geoPropertyParam(params: $params), fields: $this->parseFieldsParam(params: $params), includeArea: true)
		);

		// Body is a valid GeoJSON FeatureCollection. The default
		// application/json content type is kept (NC's Content-Type
		// override requires the full container); the @self envelope is
		// omitted so the body is consumable directly by GIS clients.
		return $this->geoCollectionResponse(collection: $crs->applyTo(collection: $collection), contentCrs: $crs->contentCrs());
	}//end geoJson()

	/**
	 * WFS GetFeature-compatible endpoint (REQ-GEO-008).
	 *
	 * Returns a GeoJSON FeatureCollection compatible with WFS 2.0
	 * `outputFormat=application/json`. Supports `count`/`maxFeatures`
	 * caps. Reuses the RBAC-scoped listing path (no new IDOR surface).
	 *
	 * @param string                    $register      Register slug or id.
	 * @param string                    $schema        Schema slug or id.
	 * @param ObjectOperationsInterface $objectService Object service via DI.
	 *
	 * @return JSONResponse A WFS-compatible GeoJSON FeatureCollection.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @no-admin-idor-exempt Read access is enforced by the delegated object
	 *   listing (per-object RBAC via scopedGeoRows()); this method only
	 *   reshapes the already-scoped rows and accesses no object by id.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GeoResponseCrsFactory is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function wfs(string $register, string $schema, ObjectOperationsInterface $objectService): JSONResponse {
		$crs = $this->negotiatedCrs();
		if ($crs instanceof JSONResponse) {
			return $crs;
		}

		$params = $this->request->getParams();
		$rows   = $this->scopedGeoRows(register: $register, schema: $schema, objectService: $objectService);

		$response = $this->geoFeatureBuilder->buildWfsResponse(
			rows: $rows,
			request: new GetFeatureRequest(geoProperty: $this->geoPropertyParam(params: $params), maxFeatures: $this->wfsMaxFeatures(params: $params))
		);

		return $this->geoCollectionResponse(collection: $crs->applyTo(collection: $response), contentCrs: $crs->contentCrs());
	}//end wfs()

	/**
	 * The response CRS the client negotiated, or the refusal: 501 without a feature builder, 406 for a CRS this server cannot serve.
	 *
	 * @return GeoResponseCrsInterface|JSONResponse The servable CRS, or the refusal to answer.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) GeoResponseCrsFactory is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function negotiatedCrs(): GeoResponseCrsInterface|JSONResponse {
		if ($this->geoFeatureBuilder === null) {
			return new JSONResponse(data: ['error' => 'Geo feature builder not configured'], statusCode: 501);
		}

		$crs = GeoResponseCrsFactory::fromAccept(accept: $this->request->getHeader('Accept-Crs'));
		if ($crs->isServable() === false) {
			return new JSONResponse(data: $crs->refusal(), statusCode: 406);
		}

		return $crs;
	}//end negotiatedCrs()

	/**
	 * A FeatureCollection already in the requested CRS, naming that CRS when one was asked for.
	 *
	 * @param array<string, mixed> $collection The collection, in the negotiated CRS.
	 * @param string|null          $contentCrs The CRS to name in Content-Crs, or null for none.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-015
	 */
	private function geoCollectionResponse(array $collection, ?string $contentCrs): JSONResponse {
		$response = new JSONResponse(data: $collection);
		if ($contentCrs !== null) {
			$response->addHeader('Content-Crs', $contentCrs);
		}

		return $response;
	}//end geoCollectionResponse()

	/**
	 * A listing response with its rows run through geo filters.
	 *
	 * @param Response $listing The listing.
	 * @param array    $filters The parsed filters.
	 *
	 * @return Response The filtered listing, or the listing when it is not JSON or its results are not an array.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function geoFilteredListing(Response $listing, array $filters): Response {
		if (($listing instanceof JSONResponse) === false) {
			return $listing;
		}

		$payload = (array)$listing->getData();
		$payload['results'] = ($payload['results'] ?? []);
		if (is_array($payload['results']) === false) {
			return $listing;
		}

		$payload['results'] = $this->spatialFilter->applyAll(rows: $payload['results'], filters: $filters);
		if (isset($payload['total']) === true) {
			$payload['total'] = count($payload['results']);
		}

		return new JSONResponse(data: $payload);
	}//end geoFilteredListing()

	/**
	 * The `geo.property` request param.
	 *
	 * @param array $params The request params.
	 *
	 * @return string|null The property, or null when not given.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function geoPropertyParam(array $params): ?string {
		if (isset($params['geo.property']) === false) {
			return null;
		}

		return (string)$params['geo.property'];
	}//end geoPropertyParam()

	/**
	 * The feature cap of a WFS request: `count`, or else `maxFeatures`.
	 *
	 * @param array $params The request params.
	 *
	 * @return int|null The cap, or null when none is given or it is not numeric.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function wfsMaxFeatures(array $params): ?int {
		$rawMax = ($params['count'] ?? ($params['maxFeatures'] ?? null));
		if (is_numeric($rawMax) === true) {
			return (int)$rawMax;
		}

		return null;
	}//end wfsMaxFeatures()

	/**
	 * The RBAC-scoped listing rows of a register/schema.
	 *
	 * Delegates to the object listing — which enforces per-object read
	 * access — then returns just the `results`. Geo endpoints build on
	 * this so they can never widen access.
	 *
	 * @param string                    $register      Register slug or id.
	 * @param string                    $schema        Schema slug or id.
	 * @param ObjectOperationsInterface $objectService Object service via DI.
	 *
	 * @return array The RBAC-scoped result rows.
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function scopedGeoRows(string $register, string $schema, ObjectOperationsInterface $objectService): array {
		$listing = $this->listing->renderScopedListing(register: $register, schema: $schema, objectService: $objectService);
		if (($listing instanceof JSONResponse) === false) {
			return [];
		}

		$payload = (array)$listing->getData();
		$rows    = ($payload['results'] ?? []);
		if (is_array($rows) === true) {
			return $rows;
		}

		return [];
	}//end scopedGeoRows()

	/**
	 * Parse a `?_fields=a,b,c` allow-list into an array (null = all).
	 *
	 * @param array $params The request params.
	 *
	 * @return string[]|null
	 *
	 * @spec openspec/specs/geo-metadata-kaart/spec.md REQ-GEO-008
	 */
	private function parseFieldsParam(array $params): ?array {
		$raw = ($params['_fields'] ?? null);
		if ($raw === null || $raw === '') {
			return null;
		}

		if (is_array($raw) === true) {
			return array_values(array_map('strval', $raw));
		}

		return array_values(array_filter(array_map('trim', explode(',', (string)$raw)), fn ($v) => $v !== ''));
	}//end parseFieldsParam()
}//end class
