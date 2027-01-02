<?php

/**
 * BookmarkLinkService — Tier-2 bookmarks integration service.
 *
 * Composes the {@see BookmarkLinkMapper} with NC Bookmarks' own
 * `BookmarkMapper` + `TagMapper` (lazy-resolved via `\OCP\Server::get()`
 * behind a `class_exists` guard so OR boots cleanly when Bookmarks is not
 * installed) to provide the picker + inline-create UX surface area:
 *
 *   - linkBookmark(uuid, registerId, schemaId, bookmarkId)     — link existing
 *   - createAndLinkBookmark(uuid, ..., title, url,
 *                           description?, tags)                — create + link
 *   - unlinkBookmark(uuid, bookmarkId)
 *   - getLinkedBookmarks(uuid)                                 — list, cache-refresh
 *   - getAvailableBookmarks(search?, tags?)                    — picker source
 *
 * Replaces the original BookmarksProvider's `or:{uuid}` tag-marker
 * convention with a proper persistence layer so links survive Bookmarks
 * tag edits + don't pollute Bookmarks' UX. The cached title/url/
 * description/tags on each link row are refreshed from NC Bookmarks when
 * the row is older than 24h; when Bookmarks is unavailable, the cached
 * link-row values are returned unchanged so historical references survive
 * even after Bookmarks is uninstalled.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\BookmarkLink;
use OCA\OpenRegister\Db\BookmarkLinkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BookmarkLinkServiceInterface;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * BookmarkLinkService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Composes mapper +
 *     IAppManager + IUserSession + logger + lazily-resolved Bookmarks
 *     mappers. Each dependency is required.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The create+link path
 *     and cache-refresh hydration inflate the count; the alternative
 *     (re-implementing NC Bookmarks' write path) would be worse.
 * @SuppressWarnings(PHPMD.StaticAccess)             `\OCP\Server::get()`
 *     is the documented way to late-resolve an optional peer app's
 *     services behind a class_exists guard (ADR-019).
 * @SuppressWarnings(PHPMD.MissingImport)            NC Bookmarks classes
 *     are referenced FQN-only on purpose — importing them would break
 *     autoloading when Bookmarks is not installed.
 */
class BookmarkLinkService implements BookmarkLinkServiceInterface {
	/**
	 * NC Bookmarks app id.
	 *
	 * @var string
	 */
	private const REQUIRED_APP = 'bookmarks';

	/**
	 * Cache-refresh staleness threshold in seconds (24h).
	 *
	 * @var int
	 */
	private const CACHE_TTL = 86400;

	/**
	 * Bookmarks' own mappers, resolved lazily.
	 *
	 * @var BookmarkPeerMappers|null
	 */
	private ?BookmarkPeerMappers $mappers = null;

	/**
	 * Picker rows and link-cache details read from Bookmarks entities.
	 *
	 * @var BookmarkRows|null
	 */
	private ?BookmarkRows $rows = null;

	/**
	 * Constructor.
	 *
	 * @param BookmarkLinkMapperInterface $bookmarkLinkMapper Persistence for link rows.
	 * @param LinkServiceRuntimeInterface $runtime Whether the app is enabled, the current user, and the logger.
	 * @param ContainerInterface $container App container the Bookmarks mappers are resolved from.
	 */
	public function __construct(
		private readonly BookmarkLinkMapperInterface $bookmarkLinkMapper,
		private readonly LinkServiceRuntimeInterface $runtime,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Whether NC Bookmarks is installed + enabled for the current user.
	 *
	 * @return bool
	 */
	#[\Override]
	public function isBookmarksAvailable(): bool {
		return $this->runtime->appManager()->isEnabledForUser(self::REQUIRED_APP);
	}//end isBookmarksAvailable()

	/**
	 * Link an existing NC Bookmarks bookmark to an OR object.
	 *
	 * Idempotent: a duplicate link raises a 409 Exception (callers should
	 * surface as HTTP 409 to the UI).
	 *
	 * @param LinkTarget $target The object to link to.
	 * @param int $bookmarkId NC Bookmarks bookmark id.
	 *
	 * @return BookmarkLink The persisted link row.
	 *
	 * @throws Exception On missing user, missing bookmark (404), duplicate (409).
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	#[\Override]
	public function linkBookmark(LinkTarget $target, int $bookmarkId): BookmarkLink {
		$user = $this->requireUser();
		$this->assertBookmarkLinkable(target: $target, bookmarkId: $bookmarkId);

		$details = $this->fetchBookmarkDetails(bookmarkId: $bookmarkId, userId: $user->getUID());
		if ($details === null) {
			throw new Exception('Bookmark not found', 404);
		}

		$link = new BookmarkLink();
		$link->setBookmarkId($bookmarkId);
		$this->applyDetails(link: $link, details: $details);
		$target->stamp(link: $link, linkedBy: $user->getUID());

		return $this->bookmarkLinkMapper->insert($link);
	}//end linkBookmark()

	/**
	 * The logged-in user.
	 *
	 * @return IUser
	 *
	 * @throws Exception When no user is logged in.
	 */
	private function requireUser(): IUser {
		$user = $this->runtime->userSession()->getUser();
		if ($user === null) {
			throw new Exception('No user logged in');
		}

		return $user;
	}//end requireUser()

	/**
	 * Refuse linking a bookmark the object already links, or while Bookmarks is unavailable.
	 *
	 * @param LinkTarget $target     The object to link to.
	 * @param int        $bookmarkId NC Bookmarks bookmark id.
	 *
	 * @return void
	 *
	 * @throws Exception 409 on a duplicate, 503 when Bookmarks is unavailable.
	 */
	private function assertBookmarkLinkable(LinkTarget $target, int $bookmarkId): void {
		$existing = $this->bookmarkLinkMapper->findByObjectAndBookmark($target->objectUuid, $bookmarkId);
		if ($existing !== null) {
			throw new Exception('Bookmark already linked to this object', 409);
		}

		if ($this->isBookmarksAvailable() === false) {
			throw new Exception('Bookmarks is not available', 503);
		}
	}//end assertBookmarkLinkable()

	/**
	 * Unlink a bookmark from an object.
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 * @param int $bookmarkId NC Bookmarks bookmark id.
	 *
	 * @return void
	 *
	 * @throws Exception When no matching link is found (404).
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	#[\Override]
	public function unlinkBookmark(string $objectUuid, int $bookmarkId): void {
		$deleted = $this->bookmarkLinkMapper->deleteByObjectAndBookmark($objectUuid, $bookmarkId);
		if ($deleted === 0) {
			throw new Exception('Bookmark link not found', 404);
		}
	}//end unlinkBookmark()

	/**
	 * Return the linked bookmarks for an object, refreshing each cached
	 * row from NC Bookmarks when the link row is older than 24h.
	 *
	 * When Bookmarks is unavailable the cached link-row values are
	 * returned unchanged.
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	#[\Override]
	public function getLinkedBookmarks(string $objectUuid): array {
		$links = $this->bookmarkLinkMapper->findByObjectUuid($objectUuid);
		if ($links === []) {
			return [];
		}

		return $this->serialisedLinks(links: $links, userId: $this->refreshingUserId());
	}//end getLinkedBookmarks()

	/**
	 * Link rows as arrays, each stale row refreshed first when a refreshing user is known.
	 *
	 * @param array<int,BookmarkLink> $links  The link rows.
	 * @param string|null             $userId The refreshing user, or null to return the cached rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function serialisedLinks(array $links, ?string $userId): array {
		$now = time();

		$results = [];
		foreach ($links as $link) {
			if ($userId !== null && $this->isStale(link: $link, now: $now) === true) {
				$this->refreshLink(link: $link, userId: $userId);
			}

			$results[] = $link->jsonSerialize();
		}

		return $results;
	}//end serialisedLinks()

	/**
	 * Return bookmarks visible to the current user (picker source).
	 *
	 * Optional substring search against title/url and optional tag
	 * filter. Returns an empty list when Bookmarks is unavailable.
	 *
	 * @param string|null $search Optional title/url substring filter.
	 * @param array<int,string>|null $tags Optional tag filter.
	 *
	 * @return array<int,array{id:int,title:string,url:string,description:string,tags:array<int,string>,added:?int}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	#[\Override]
	public function getAvailableBookmarks(?string $search = null, ?array $tags = null): array {
		$user = $this->pickerUser();
		if ($user === null) {
			return [];
		}

		$mapper = $this->getMappers()->bookmarkMapper();
		if ($mapper === null) {
			return [];
		}

		$query = new BookmarkSearch(userId: $user->getUID(), text: $search ?? '', tags: $tags ?? []);

		return $this->pickerRows(mapper: $mapper, query: $query);
	}//end getAvailableBookmarks()

	/**
	 * The picker rows of the bookmarks a search finds.
	 *
	 * @param object         $mapper The NC Bookmarks BookmarkMapper.
	 * @param BookmarkSearch $query  The owner, text and tags to search by.
	 *
	 * @return array<int,array{id:int,title:string,url:string,description:string,tags:array<int,string>,added:?int}>
	 */
	private function pickerRows(object $mapper, BookmarkSearch $query): array {
		return $this->getRows()->normaliseAll(
			bookmarks: $this->findBookmarks(mapper: $mapper, search: $query)
		);
	}//end pickerRows()

	/**
	 * Create a new NC Bookmarks bookmark and link it to an OR object in
	 * one operation.
	 *
	 * The new bookmark is owned by the current user. Tags supplied here
	 * are applied to the bookmark via NC Bookmarks' TagMapper.
	 *
	 * @param LinkTarget    $target The object to link to.
	 * @param BookmarkDraft $draft  Title and URL (required), description and tags.
	 *
	 * @return BookmarkLink The persisted link row.
	 *
	 * @throws Exception On missing user, Bookmarks unavailable, or create failure.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	#[\Override]
	public function createAndLinkBookmark(LinkTarget $target, BookmarkDraft $draft): BookmarkLink {
		$user = $this->requireUser();
		$mapper = $this->requireCreatableMapper(draft: $draft);

		$cleaned = $draft->withDetails(description: $draft->description(), tags: $this->getRows()->cleanTags(tags: $draft->tags()));
		$bookmarkId = $this->createBookmark(mapper: $mapper, draft: $cleaned->ownedBy(ownerId: $user->getUID()));

		$existing = $this->bookmarkLinkMapper->findByObjectAndBookmark($target->objectUuid, $bookmarkId);
		if ($existing !== null) {
			return $existing;
		}

		$link = $this->createdBookmarkLink(draft: $cleaned, bookmarkId: $bookmarkId);
		$target->stamp(link: $link, linkedBy: $user->getUID());

		return $this->bookmarkLinkMapper->insert($link);
	}//end createAndLinkBookmark()

	/**
	 * The link row for a bookmark just created from a draft.
	 *
	 * @param BookmarkDraft $draft      The bookmark as created: tags cleaned.
	 * @param int           $bookmarkId The created bookmark id.
	 *
	 * @return BookmarkLink The unsaved, unstamped link.
	 */
	private function createdBookmarkLink(BookmarkDraft $draft, int $bookmarkId): BookmarkLink {
		$link = new BookmarkLink();
		$link->setBookmarkId($bookmarkId);
		$link->setTitle(mb_substr(trim($draft->title), 0, 512));
		$link->setUrl(trim($draft->url));
		$link->setDescription((string)($draft->description() ?? ''));
		$link->setTags($draft->tags());
		$link->setAddedAt(new DateTime());

		return $link;
	}//end createdBookmarkLink()

	/**
	 * The user whose stale link rows may be refreshed: none when Bookmarks is unavailable.
	 *
	 * @return string|null
	 */
	private function refreshingUserId(): ?string {
		$available = $this->isBookmarksAvailable();
		$user = $this->runtime->userSession()->getUser();
		if ($available === false) {
			return null;
		}

		return $user?->getUID();
	}//end refreshingUserId()

	/**
	 * The user the picker lists bookmarks for: none when Bookmarks is unavailable or nobody is logged in.
	 *
	 * @return IUser|null
	 */
	private function pickerUser(): ?IUser {
		if ($this->isBookmarksAvailable() === false) {
			return null;
		}

		return $this->runtime->userSession()->getUser();
	}//end pickerUser()

	/**
	 * Copy the Bookmarks-side details onto a link row.
	 *
	 * @param BookmarkLink $link The link row.
	 * @param array{title:string,url:string,description:string,tags:array<int,string>,addedAt:?DateTime} $details Bookmark details.
	 *
	 * @return void
	 */
	private function applyDetails(BookmarkLink $link, array $details): void {
		$link->setTitle($details['title']);
		$link->setUrl($details['url']);
		$link->setDescription($details['description']);
		$link->setTags($details['tags']);
		$link->setAddedAt($details['addedAt']);
	}//end applyDetails()

	/**
	 * Refresh a stale cached link row from NC Bookmarks; a failed save is logged and ignored.
	 *
	 * @param BookmarkLink $link   The cached link row.
	 * @param string       $userId The current user's id.
	 *
	 * @return void
	 */
	private function refreshLink(BookmarkLink $link, string $userId): void {
		$details = $this->fetchBookmarkDetails(bookmarkId: (int)$link->getBookmarkId(), userId: $userId);
		if ($details === null) {
			return;
		}

		$this->applyDetails(link: $link, details: $details);
		$link->setLinkedAt(new DateTime());

		try {
			$this->bookmarkLinkMapper->update($link);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('BookmarkLinkService cache refresh failed: ' . $e->getMessage());
		}
	}//end refreshLink()

	/**
	 * List the user's bookmarks matching the optional search and tags; a failure is logged and yields none.
	 *
	 * @param object         $mapper The NC Bookmarks BookmarkMapper.
	 * @param BookmarkSearch $search Whose bookmarks, and the text and tag filters.
	 *
	 * @return iterable<object>
	 */
	private function findBookmarks(object $mapper, BookmarkSearch $search): iterable {
		try {
			return $mapper->findAll($search->userId, $this->queryParameters(search: $search));
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('BookmarkLinkService::getAvailableBookmarks failed: ' . $e->getMessage());
			return [];
		}
	}//end findBookmarks()

	/**
	 * Build the NC Bookmarks query parameters for a picker listing.
	 *
	 * @param BookmarkSearch $search The text and tag filters.
	 *
	 * @return object
	 */
	private function queryParameters(BookmarkSearch $search): object {
		$queryParameters = new \OCA\Bookmarks\QueryParameters();
		if ($search->text !== '') {
			$queryParameters->setSearch([$search->text]);
		}

		if (count($search->tags) > 0) {
			$queryParameters->setTags(array_values($search->tags));
		}

		return $queryParameters;
	}//end queryParameters()

	/**
	 * Check that a bookmark can be created from the draft and resolve the Bookmarks mapper.
	 *
	 * @param BookmarkDraft $draft The bookmark to create.
	 *
	 * @return object The NC Bookmarks BookmarkMapper.
	 *
	 * @throws Exception When Bookmarks is unavailable (503) or the title or URL is empty (400).
	 */
	private function requireCreatableMapper(BookmarkDraft $draft): object {
		if ($this->isBookmarksAvailable() === false) {
			throw new Exception('Bookmarks is not available', 503);
		}

		$this->assertDraftComplete(draft: $draft);

		$mapper = $this->getMappers()->bookmarkMapper();
		if ($mapper === null) {
			throw new Exception('Bookmarks is not available', 503);
		}

		return $mapper;
	}//end requireCreatableMapper()

	/**
	 * Refuse a draft without a title or URL.
	 *
	 * @param BookmarkDraft $draft The bookmark to create.
	 *
	 * @return void
	 *
	 * @throws Exception When the title or URL is empty (400).
	 */
	private function assertDraftComplete(BookmarkDraft $draft): void {
		if (trim($draft->title) === '') {
			throw new Exception('Title is required', 400);
		}

		if (trim($draft->url) === '') {
			throw new Exception('URL is required', 400);
		}
	}//end assertDraftComplete()

	/**
	 * Create the bookmark in NC Bookmarks and tag it.
	 *
	 * @param object        $mapper The NC Bookmarks BookmarkMapper.
	 * @param BookmarkDraft $draft  The bookmark to create: owner set, tags cleaned.
	 *
	 * @return int The created bookmark id.
	 *
	 * @throws Exception When the bookmark cannot be created (500).
	 */
	private function createBookmark(object $mapper, BookmarkDraft $draft): int {
		try {
			$bookmarkId = $this->insertBookmark(mapper: $mapper, draft: $draft);
			$this->addTags(cleanTags: $draft->tags(), bookmarkId: $bookmarkId);
		} catch (Exception $e) {
			throw $e;
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('Failed to create bookmark: ' . $e->getMessage());
			throw new Exception('Failed to create bookmark: ' . $e->getMessage(), 500);
		}//end try

		return $bookmarkId;
	}//end createBookmark()

	/**
	 * Insert the bookmark in NC Bookmarks.
	 *
	 * @param object        $mapper The NC Bookmarks BookmarkMapper.
	 * @param BookmarkDraft $draft  The bookmark to create: owner set.
	 *
	 * @return int The created bookmark id.
	 *
	 * @throws Exception When the created bookmark has no id (500).
	 */
	private function insertBookmark(object $mapper, BookmarkDraft $draft): int {
		$bookmark = new \OCA\Bookmarks\Db\Bookmark();
		$bookmark->setUserId($draft->ownerId());
		$bookmark->setUrl(trim($draft->url));
		$bookmark->setTitle(mb_substr(trim($draft->title), 0, 512));
		$bookmark->setDescription((string)($draft->description() ?? ''));

		$saved = $mapper->insertOrUpdate($bookmark);
		$bookmarkId = (int)$saved->getId();

		if ($bookmarkId === 0) {
			throw new Exception('Failed to retrieve created bookmark id', 500);
		}

		return $bookmarkId;
	}//end insertBookmark()

	/**
	 * Attach tags to a bookmark when there are any and the tag mapper resolves.
	 *
	 * @param array<int,string> $cleanTags  The cleaned tags.
	 * @param int               $bookmarkId The bookmark id.
	 *
	 * @return void
	 */
	private function addTags(array $cleanTags, int $bookmarkId): void {
		if (count($cleanTags) === 0) {
			return;
		}

		$tagMapper = $this->getMappers()->tagMapper();
		if ($tagMapper !== null) {
			$tagMapper->addTo($cleanTags, $bookmarkId);
		}
	}//end addTags()

	/**
	 * Whether a link row is stale enough to warrant a cache refresh.
	 *
	 * @param BookmarkLink $link The link row.
	 * @param int $now Current epoch seconds.
	 *
	 * @return bool
	 */
	private function isStale(BookmarkLink $link, int $now): bool {
		$linkedAt = $link->getLinkedAt();
		if ($linkedAt === null) {
			return true;
		}

		return ($now - $linkedAt->getTimestamp()) > self::CACHE_TTL;
	}//end isStale()

	/**
	 * Fetch a single bookmark's normalised details for caching at link
	 * time / cache-refresh.
	 *
	 * @param int $bookmarkId NC Bookmarks bookmark id.
	 * @param string $userId Owning user id (for tag scoping).
	 *
	 * @return array{title:string,url:string,description:string,tags:array<int,string>,addedAt:?DateTime}|null
	 */
	private function fetchBookmarkDetails(int $bookmarkId, string $userId): ?array {
		$bookmark = $this->ownedBookmark(bookmarkId: $bookmarkId, userId: $userId);
		if ($bookmark === null) {
			return null;
		}

		return $this->getRows()->cachedDetails(bookmark: $bookmark);
	}//end fetchBookmarkDetails()

	/**
	 * A bookmark of the given user.
	 *
	 * @param int    $bookmarkId NC Bookmarks bookmark id.
	 * @param string $userId     The user who must own it.
	 *
	 * @return object|null The NC Bookmarks entity, or null when Bookmarks is unavailable, it cannot be found, or another user owns it.
	 */
	private function ownedBookmark(int $bookmarkId, string $userId): ?object {
		$mapper = $this->getMappers()->bookmarkMapper();
		if ($mapper === null) {
			return null;
		}

		$bookmark = $this->findBookmark(mapper: $mapper, bookmarkId: $bookmarkId);
		if ($bookmark === null || (string)$bookmark->getUserId() !== $userId) {
			return null;
		}

		return $bookmark;
	}//end ownedBookmark()

	/**
	 * A bookmark by id.
	 *
	 * @param object $mapper     The NC Bookmarks BookmarkMapper.
	 * @param int    $bookmarkId NC Bookmarks bookmark id.
	 *
	 * @return object|null The NC Bookmarks entity, or null when it cannot be found (logged at debug).
	 */
	private function findBookmark(object $mapper, int $bookmarkId): ?object {
		try {
			return $mapper->find($bookmarkId);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('fetchBookmarkDetails find failed: ' . $e->getMessage());
			return null;
		}
	}//end findBookmark()

	/**
	 * Bookmarks' own mappers, built on first use.
	 *
	 * @return BookmarkPeerMappers
	 */
	private function getMappers(): BookmarkPeerMappers {
		return $this->mappers ??= new BookmarkPeerMappers(container: $this->container, runtime: $this->runtime);
	}//end getMappers()

	/**
	 * The Bookmarks row reader, built on first use.
	 *
	 * @return BookmarkRows
	 */
	private function getRows(): BookmarkRows {
		return $this->rows ??= new BookmarkRows(mappers: $this->getMappers());
	}//end getRows()
}//end class
