<?php

/**
 * ActivityLinksController — Tier-2 read-only REST controller for the
 * `activity` integration leaf.
 *
 * NC Activity entries are core-generated and read-only; there is NO
 * link, create, or delete verb. The Tier-2 surface is narrow:
 *
 *   - GET /api/objects/{r}/{s}/{id}/activity?type=&actor=&after=&limit=&cursor=
 *         — filtered + cursor-paginated entry feed.
 *   - GET /api/integrations/activity/types?object={r}/{s}/{id}
 *         — distinct type values (filter dropdown source).
 *   - GET /api/integrations/activity/actors?object={r}/{s}/{id}
 *         — distinct actor values (filter dropdown source).
 *
 * Entries are linked to an OR object via the `[or:{objectUuid}]` marker
 * in the `activity.subject` column (wave-5.3 MarkerLookupTrait carve-out,
 * preserved). The backing ActivityFilterService wraps that marker query
 * with type/actor/date filters and cursor pagination.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\ActivityEntriesQuery;
use OCA\OpenRegister\Controller\Support\ActivityLinksControllerServices;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Controller\Trait\ResolvesLinkedObjectTrait;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Tier-2 Activity links controller (read-only).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class ActivityLinksController extends Controller {
	use HandlesExceptionsTrait;
	use ResolvesLinkedObjectTrait;

	/**
	 * Logger, read by HandlesExceptionsTrait to log the detail of a failure.
	 *
	 * @var LoggerInterface|null
	 */
	protected readonly ?LoggerInterface $logger;

	/**
	 * The controller's collaborators: the activity filter service and the internal/public feed filter.
	 *
	 * @var ActivityLinksControllerServices
	 */
	private readonly ActivityLinksControllerServices $services;

	/**
	 * OR object resolver.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param ActivityLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		ActivityLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->objectService = $services->objectService;
		$this->logger = $services->logger;
	}//end __construct()

	/**
	 * List filtered + paginated activity entries for an object.
	 *
	 * Query params: `type`, `actor`, `after` (Unix ts), `limit`, `cursor`,
	 * `visibility`.
	 *
	 * A caller without `update` on the object is served the public view
	 * whatever it asks for, so the flag cannot be stepped around by leaving
	 * the parameter off.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/timeline-entry-visibility/specs/integration-activity/spec.md
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->indexFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * List filtered + paginated activity entries for an object: the body of index() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function indexFor(ObjectRef $ref): JSONResponse {
		if ($this->services->filterService->isActivityAvailable() === false) {
			return $this->unavailable();
		}

		try {
			$object = $this->resolveLinkedObject(ref: new ObjectRef(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id));
			if ($object === null) {
				return new JSONResponse(['error' => 'Object not found'], 404);
			}

			return $this->entriesOf(object: $object);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to list the activity of an object');
		}//end try
	}//end indexFor()

	/**
	 * The filtered page of one resolved object's activity entries, in the visibility the caller may see.
	 *
	 * @param ObjectEntity $object The resolved object.
	 *
	 * @return JSONResponse The entries, the cursor, and the visibility served.
	 */
	private function entriesOf(ObjectEntity $object): JSONResponse {
		$query = new ActivityEntriesQuery(request: $this->request);
		$mayManage = $this->services->visibility->mayManage(object: $object);
		$filter = $this->services->visibility->effectiveFilter(object: $object, requested: $query->visibility());
		$result = $query->entries(service: $this->services->filterService, object: ['uuid' => $object->getUuid(), 'visibility' => $filter]);

		return new JSONResponse(
			[
				'results' => $result['results'],
				'total' => $result['total'],
				'nextCursor' => $result['nextCursor'],
				'visibility' => $filter,
				'canSetVisibility' => $mayManage,
			]
		);
	}//end entriesOf()

	/**
	 * Distinct activity types for the filter dropdown.
	 *
	 * Query param: `object` in the form `{register}/{schema}/{id}`.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function types(): JSONResponse {
		return $this->dropdown(fetch: fn (string $uuid): array => $this->services->filterService->getActivityTypes(objectUuid: $uuid));
	}//end types()

	/**
	 * Distinct activity actors for the filter dropdown.
	 *
	 * Query param: `object` in the form `{register}/{schema}/{id}`.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function actors(): JSONResponse {
		return $this->dropdown(fetch: fn (string $uuid): array => $this->services->filterService->getActivityActors(objectUuid: $uuid));
	}//end actors()

	/**
	 * Shared dropdown-source handler: resolve `object` param then run the
	 * supplied distinct-column fetcher.
	 *
	 * @param callable(string):array<int,string> $fetch Distinct-value fetcher keyed by object UUID.
	 *
	 * @return JSONResponse
	 */
	private function dropdown(callable $fetch): JSONResponse {
		if ($this->services->filterService->isActivityAvailable() === false) {
			return $this->unavailable();
		}

		$ref = (new ActivityEntriesQuery(request: $this->request))->objectParam();
		if ($ref === null) {
			return new JSONResponse(
				['error' => 'object query param must be in the form {register}/{schema}/{id}'],
				400
			);
		}

		return $this->dropdownFor(ref: $ref, fetch: $fetch);
	}//end dropdown()

	/**
	 * The distinct values the fetcher returns for one named object.
	 *
	 * @param ObjectRef                          $ref   The object the `object` param names.
	 * @param callable(string):array<int,string> $fetch Distinct-value fetcher keyed by object UUID.
	 *
	 * @return JSONResponse The values, or 404 for an unknown object.
	 */
	private function dropdownFor(ObjectRef $ref, callable $fetch): JSONResponse {
		try {
			$resolved = $this->resolveLinkedObject(ref: $ref);
			if ($resolved === null) {
				return new JSONResponse(['error' => 'Object not found'], 404);
			}

			$values = $fetch($resolved->getUuid());
			return new JSONResponse(['results' => $values, 'total' => count($values)]);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to list the activity filter values');
		}//end try
	}//end dropdownFor()

	/**
	 * Standard "app not installed" 501 response.
	 *
	 * @return JSONResponse
	 */
	private function unavailable(): JSONResponse {
		return new JSONResponse(
			['error' => 'NC Activity app is not installed', 'code' => 'APP_NOT_AVAILABLE'],
			501
		);
	}//end unavailable()
}//end class
