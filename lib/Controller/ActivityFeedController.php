<?php

/**
 * ActivityFeedController: the merged activity feed of one object over HTTP.
 *
 *   - GET  /api/objects/{r}/{s}/{id}/activity-feed?limit=&kinds=&from=&until=&reads=&actor=&visibility=&cursor=
 *          one page of the merged feed (audit trail and Activity rows), newest first,
 *          with a count per kind and the time cursor of the next page.
 *   - POST /api/objects/{r}/{s}/{id}/activity-feed/export   body {rows, filters}
 *          the rows the caller has on screen as CSV. Nothing is re-queried.
 *
 * The wire names are the ones nextcloud-vue's CnActivityTab sends
 * (`activityFeedWire.js`); the tab falls back to the single-source Activity
 * endpoint when this route answers 404. Access is decided by
 * {@see ActivityFeedReader}: the object is read with the caller's rights and
 * the rows are filtered to the visibility the caller may see.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-blended-feed
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Integration\ActivityFeedObject;
use OCA\OpenRegister\Service\Integration\ActivityFeedReader;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Serves the merged activity feed of one object and its CSV export.
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-blended-feed
 */
class ActivityFeedController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * The query parameters the feed reads.
	 */
	private const QUERY = ['limit', 'kinds', 'reads', 'actor', 'from', 'until', 'cursor', 'visibility'];

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request The request.
	 * @param ActivityFeedReader $reader  The feed and its export, scoped to the caller.
	 * @param LoggerInterface    $logger  Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly ActivityFeedReader $reader,
		protected readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * One page of the object's merged feed.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema   Schema slug or id.
	 * @param string $id       Object uuid.
	 *
	 * @return JSONResponse {results, nextCursor, cursor, counts, degraded, visibility, canSetVisibility}, or 404.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-every-merged-feed-row-carries-a-visibility-and-the-feed-filters-on-it
	 *
	 * @no-admin-idor-exempt Guarded downstream: ActivityFeedReader::page reads the object through ObjectService (read RBAC + multitenancy), 404
	 *   otherwise, and filters the feed to the visibility the caller may see (visibility->effectiveFilter).
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		try {
			$page = $this->reader->page(
				address: new ActivityFeedObject(register: $register, schema: $schema, id: $id),
				query: $this->requestedQuery()
			);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to read the activity feed of an object');
		}

		if ($page === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		return new JSONResponse($page);
	}//end index()

	/**
	 * The feed's query parameters the request carries, by name.
	 *
	 * @return array<string, mixed> The parameters that are set.
	 */
	private function requestedQuery(): array {
		$query = [];
		foreach (self::QUERY as $name) {
			$value = $this->request->getParam($name);
			if ($value !== null) {
				$query[$name] = $value;
			}
		}

		return $query;
	}//end requestedQuery()

	/**
	 * The rows the caller has on screen, as CSV.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema   Schema slug or id.
	 * @param string $id       Object uuid.
	 *
	 * @return DataDownloadResponse|JSONResponse The CSV, or an error.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/integration-activity/spec.md#requirement-the-feed-filters-by-kind-and-period-and-exports
	 *
	 * @no-admin-idor-exempt Guarded downstream: ActivityFeedReader::csv answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the CSV only formats the rows the caller sent, so it carries nothing the caller did not already hold.
	 */
	public function export(string $register, string $schema, string $id): DataDownloadResponse|JSONResponse {
		$rows = $this->request->getParam('rows', []);
		if (is_array($rows) === false) {
			return new JSONResponse(['error' => 'rows must be a list'], 400);
		}

		try {
			$file = $this->reader->csv(address: new ActivityFeedObject(register: $register, schema: $schema, id: $id), rows: $rows);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to export the activity feed of an object');
		}

		if ($file === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		return new DataDownloadResponse($file['csv'], $file['name'], 'text/csv; charset=utf-8');
	}//end export()
}//end class
