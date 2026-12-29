<?php

/**
 * BookmarkLinksController — Tier-2 REST controller for Bookmarks links.
 *
 * Adds explicit link/create endpoints and an available-bookmarks picker
 * source so the picker UX can drive its modal without leaking NC
 * Bookmarks internals.
 *
 * Endpoints:
 *   - GET    /api/objects/{register}/{schema}/{id}/bookmarks              — list
 *   - POST   /api/objects/{register}/{schema}/{id}/bookmarks              — link existing
 *   - POST   /api/objects/{register}/{schema}/{id}/bookmarks/new          — create + link
 *   - DELETE /api/objects/{register}/{schema}/{id}/bookmarks/{bookmarkId} — unlink
 *   - GET    /api/integrations/bookmarks/available                        — picker source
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
use OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait;
use OCA\OpenRegister\Controller\Support\BookmarkLinksControllerServices;
use OCA\OpenRegister\Controller\Support\LinkedSourceResponses;
use OCA\OpenRegister\Controller\Support\ObjectLinkRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\BookmarkDraft;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Tier-2 Bookmark links controller.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class BookmarkLinksController extends Controller {
	use ObjectLinkActionsTrait;

	/**
	 * The controller's collaborators.
	 *
	 * @var BookmarkLinksControllerServices
	 */
	private readonly BookmarkLinksControllerServices $services;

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
	 * @param BookmarkLinksControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		BookmarkLinksControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->objectService = $services->objectService;
	}//end __construct()

	/**
	 * List linked bookmarks for an object.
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
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject resolves the object through ObjectService under read RBAC +
	 *   multitenancy and answers 404 when the caller cannot read it; the listing is that readable object's own link rows.
	 */
	public function index(string $register, string $schema, string $id): JSONResponse {
		return $this->indexFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end index()

	/**
	 * List linked bookmarks for an object: the body of index() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function indexFor(ObjectRef $ref): JSONResponse {
		if ($this->services->bookmarkLinkService->isBookmarksAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Bookmarks');
		}

		return $this->listLinkedObject(
			route: $this->routeOf(ref: $ref),
			action: $this->resultsOf(fetch: fn (ObjectEntity $object): array => $this->services->bookmarkLinkService->getLinkedBookmarks($object->getUuid()))
		);
	}//end indexFor()

	/**
	 * Link an existing bookmark.
	 *
	 * Body: `{ bookmarkId: int }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); BookmarkLinkService::ownedBookmark refuses a bookmark whose user id is not the caller's.
	 */
	public function link(string $register, string $schema, string $id): JSONResponse {
		return $this->linkFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end link()

	/**
	 * Link an existing bookmark: the body of link() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function linkFor(ObjectRef $ref): JSONResponse {
		if ($this->services->bookmarkLinkService->isBookmarksAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Bookmarks');
		}

		return $this->onLinkedObject(
			route: $this->routeOf(ref: $ref),
			action: fn (ObjectEntity $object): JSONResponse => $this->linkBookmarkTo(object: $object)
		);
	}//end linkFor()

	/**
	 * Link the bookmark the request names to an object: 201 with the link, or 400 without a bookmarkId.
	 *
	 * @param ObjectEntity $object The object, already read under the caller's access.
	 *
	 * @return JSONResponse
	 */
	private function linkBookmarkTo(ObjectEntity $object): JSONResponse {
		$bookmarkId = (int)$this->request->getParam('bookmarkId', 0);
		if ($bookmarkId === 0) {
			return new JSONResponse(['error' => 'bookmarkId is required'], 400);
		}

		$link = $this->services->bookmarkLinkService->linkBookmark($this->linkTargetOf(object: $object), $bookmarkId);
		return new JSONResponse($link->jsonSerialize(), 201);
	}//end linkBookmarkTo()

	/**
	 * Create a new bookmark and link it.
	 *
	 * Body: `{ title, url, description?, tags?: [string] }`.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Existing suppression, kept.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the new bookmark is created as the session user.
	 */
	public function createNew(string $register, string $schema, string $id): JSONResponse {
		return $this->createNewFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end createNew()

	/**
	 * Create a new bookmark and link it: the body of createNew() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return JSONResponse
	 */
	private function createNewFor(ObjectRef $ref): JSONResponse {
		if ($this->services->bookmarkLinkService->isBookmarksAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Bookmarks');
		}

		return $this->onLinkedObject(
			route: $this->routeOf(ref: $ref),
			action: fn (ObjectEntity $object): JSONResponse => $this->createBookmarkFor(object: $object)
		);
	}//end createNewFor()

	/**
	 * Create the requested bookmark and link it to the object.
	 *
	 * @param ObjectEntity $object The object the bookmark is linked to.
	 *
	 * @return JSONResponse 201 with the link, or 400 when the title or url is missing.
	 */
	private function createBookmarkFor(ObjectEntity $object): JSONResponse {
		$title = (string)$this->request->getParam('title', '');
		$url = (string)$this->request->getParam('url', '');
		$description = (string)$this->request->getParam('description', '');
		$tags = $this->textTags(rawTags: $this->request->getParam('tags', []));
		$missing = self::missingBookmarkField(title: $title, url: $url);
		if ($missing !== null) {
			return $missing;
		}

		$link = $this->services->bookmarkLinkService->createAndLinkBookmark(
			$this->linkTargetOf(object: $object),
			(new BookmarkDraft(title: $title, url: $url))->withDetails(description: $description, tags: $tags)
		);

		return LinkedSourceResponses::created(link: $link);
	}//end createBookmarkFor()

	/**
	 * The 400 naming the first required bookmark field that is blank, title before url, or null.
	 *
	 * @param string $title The bookmark title.
	 * @param string $url   The bookmark url.
	 *
	 * @return JSONResponse|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) LinkedSourceResponses is a stateless helper over its arguments.
	 */
	private static function missingBookmarkField(string $title, string $url): ?JSONResponse {
		if (trim($title) === '') {
			return LinkedSourceResponses::required(param: 'title');
		}

		if (trim($url) === '') {
			return LinkedSourceResponses::required(param: 'url');
		}

		return null;
	}//end missingBookmarkField()

	/**
	 * The text entries of the requested tags; anything that is not a list is no tags.
	 *
	 * @param mixed $rawTags The `tags` of the request.
	 *
	 * @return array<int, string> The tags.
	 */
	private function textTags(mixed $rawTags): array {
		$tags = [];
		if (is_array($rawTags) === true) {
			foreach ($rawTags as $tag) {
				if (is_string($tag) === true) {
					$tags[] = $tag;
				}
			}
		}

		return $tags;
	}//end textTags()

	/**
	 * Unlink a bookmark.
	 *
	 * @param string $register Register slug or id.
	 * @param string $schema Schema slug or id.
	 * @param string $id Object id.
	 * @param string $bookmarkId NC Bookmarks bookmark id (numeric).
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 *
	 * @no-admin-idor-exempt ObjectLinkActionsTrait::runOnLinkedObject answers 404 unless the caller can read the object (ObjectService, read
	 *   RBAC + multitenancy); the delete is scoped to that object's uuid (ObjectKeyLinkTrait::deleteObjectLinks).
	 */
	public function destroy(string $register, string $schema, string $id, string $bookmarkId): JSONResponse {
		return $this->destroyFor(ref: new ObjectRef(register: $register, schema: $schema, id: $id), bookmarkId: $bookmarkId);
	}//end destroy()

	/**
	 * Unlink a bookmark: the body of destroy() for the object its route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 * @param string $bookmarkId NC Bookmarks bookmark id (numeric).
	 *
	 * @return JSONResponse
	 */
	private function destroyFor(ObjectRef $ref, string $bookmarkId): JSONResponse {
		if ($this->services->bookmarkLinkService->isBookmarksAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Bookmarks');
		}

		return $this->onLinkedObject(
			route: $this->routeOf(ref: $ref),
			action: function (ObjectEntity $object) use ($bookmarkId): JSONResponse {
				$this->services->bookmarkLinkService->unlinkBookmark($object->getUuid(), (int)$bookmarkId);

				return new JSONResponse(['success' => true]);
			}
		);
	}//end destroyFor()

	/**
	 * List bookmarks visible to the current user (picker source).
	 *
	 * Query params: `search` — optional title/url substring;
	 * `tags` — optional comma-separated tag filter.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Session-scoped list: returns bookmarks visible to the current user via the Bookmarks app; no caller-supplied object id.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md#requirement-tier-2-integration-leaf-link-controller-contract
	 */
	public function available(): JSONResponse {
		if ($this->services->bookmarkLinkService->isBookmarksAvailable() === false) {
			return $this->appNotInstalled(appName: 'Nextcloud Bookmarks');
		}

		$search = $this->request->getParam('search');
		if ($search !== null) {
			$search = (string)$search;
		}

		$bookmarks = $this->services->bookmarkLinkService->getAvailableBookmarks($search, $this->requestedTags());

		return LinkedSourceResponses::listed(items: $bookmarks);
	}//end available()

	/**
	 * The tags the picker narrows to: a comma list or a list of text, or null for no narrowing.
	 *
	 * @return array<int, string>|null The tags
	 */
	private function requestedTags(): ?array {
		$rawTags = $this->request->getParam('tags');
		if (is_string($rawTags) === true && $rawTags !== '') {
			return self::commaTags(rawTags: $rawTags);
		}

		if (is_array($rawTags) === true) {
			return array_values(array_filter($rawTags, 'is_string'));
		}

		return null;
	}//end requestedTags()

	/**
	 * The tags of a comma-separated list, trimmed, without empty ones.
	 *
	 * @param string $rawTags The list, for example `work, read later`.
	 *
	 * @return list<string>
	 */
	private static function commaTags(string $rawTags): array {
		return array_values(array_filter(array_map('trim', explode(',', $rawTags)), static fn (string $tag): bool => $tag !== ''));
	}//end commaTags()

	/**
	 * Map a service-layer Exception to a JSONResponse.
	 *
	 * Exception codes carry HTTP intent:
	 *   - 409 → conflict
	 *   - 404 → not found
	 *   - 503 → service unavailable
	 *   - 400 → bad request
	 *   - everything else → 400 bad request
	 *
	 * @param Exception $exception Source exception.
	 *
	 * @return JSONResponse
	 */
	protected function mapException(Exception $exception): JSONResponse {
		return LinkedSourceResponses::failure(exception: $exception, passThrough: [400, 404, 409, 503]);
	}//end mapException()

	/**
	 * The link route of the object a route names.
	 *
	 * @param ObjectRef $ref The object the route names.
	 *
	 * @return ObjectLinkRoute The route the link traits resolve.
	 */
	private function routeOf(ObjectRef $ref): ObjectLinkRoute {
		return new ObjectLinkRoute(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id);
	}//end routeOf()
}//end class
