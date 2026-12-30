<?php

/**
 * PhotoLinkService — Tier-2 photos (NC Photos) integration service.
 *
 * Composes the {@see PhotoLinkMapper} with NC Photos'
 * `OCA\Photos\Album\AlbumMapper` to expose the Tier-2 surface:
 *
 *   - linkAlbum(uuid, registerId, schemaId, albumId)
 *       — link an existing album
 *   - createAndLinkAlbum(uuid, registerId, schemaId, name)
 *       — create a new NC Photos album and link it
 *   - unlinkAlbum(uuid, albumId)
 *       — remove a link (the album itself stays in NC Photos)
 *   - getLinkedAlbums(uuid)
 *       — list linked albums, refreshing cached cover/count/last_edited
 *       when the row is older than 24h
 *   - getAvailableAlbums(?search)
 *       — picker source listing the current user's albums
 *
 * NC Photos exposes its album persistence as `OCA\Photos\Album\AlbumMapper`
 * (NOT `OCA\Photos\Service\AlbumService` — that class does not exist;
 * wave-2.1 correction). The mapper is resolved lazily through the server
 * container behind a `Throwable` guard so this service loads even when the
 * Photos app is not installed (ADR-019 AD-23 graceful degradation): when
 * Photos is missing or a mapper call throws, the stored link row is
 * returned as-is so historical references survive.
 *
 * Albums are user-scoped: NC Photos albums belong to a user, so every
 * mutating + picker call is scoped to the active session's UID.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 * @link    https://OpenRegister.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use OCA\OpenRegister\Db\PhotoLink;
use OCA\OpenRegister\Db\PhotoLinkMapperInterface;
use OCP\IURLGenerator;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * PhotoLinkService.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Composes mapper +
 *     NC Photos AlbumMapper (late-bound) + user session + app manager +
 *     url generator + container + logger. Each dependency is required
 *     for one of the Tier-2 flows (link, create, unlink, list, picker,
 *     cache refresh, graceful degradation).
 */
class PhotoLinkService implements PhotoLinkServiceInterface {
	private const STALE_AFTER = 86400;
	// 24 hours in seconds.

	/**
	 * NC Photos itself: albums, their metadata, the picker and deep links.
	 *
	 * @var PhotoAlbumReader
	 */
	private readonly PhotoAlbumReader $albums;

	/**
	 * Constructor.
	 *
	 * @param PhotoLinkMapperInterface $photoLinkMapper Persistence for link rows.
	 * @param ContainerInterface $container Container for late-bound Photos classes.
	 * @param IURLGenerator $urlGenerator URL generator for deep links / thumbnails.
	 * @param LinkServiceRuntimeInterface $runtime Whether the app is enabled, the current user, and the logger.
	 */
	public function __construct(
		private readonly PhotoLinkMapperInterface $photoLinkMapper,
		ContainerInterface $container,
		IURLGenerator $urlGenerator,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
		$this->albums = new PhotoAlbumReader(container: $container, urlGenerator: $urlGenerator, runtime: $runtime);
	}//end __construct()

	/**
	 * Whether NC Photos is installed + enabled for the current user.
	 *
	 * @return bool
	 */
	#[\Override]
	public function isPhotosAvailable(): bool {
		return $this->albums->isAvailable();
	}//end isPhotosAvailable()

	/**
	 * Link an existing NC Photos album to an OR object.
	 *
	 * Idempotent: a duplicate link raises a 409 Exception. Album
	 * metadata (name/cover/count/last_edited) is cached at link time.
	 *
	 * @param LinkTarget $target The object to link to.
	 * @param int $albumId NC Photos album id.
	 *
	 * @return PhotoLink The persisted link row.
	 *
	 * @throws Exception On missing user (401), missing album (404),
	 *                   duplicate (409), Photos unavailable (503).
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the link-album contract is owned by the integration-photos capability.
	 */
	#[\Override]
	public function linkAlbum(LinkTarget $target, int $albumId): PhotoLink {
		$uid = $this->runtime->requireUid();

		if ($this->isPhotosAvailable() === false) {
			throw new Exception('NC Photos is not available', 503);
		}

		$existing = $this->photoLinkMapper->findByObjectAndAlbum($target->objectUuid, $albumId);
		if ($existing !== null) {
			throw new Exception('Album already linked to this object', 409);
		}

		// Only an album the caller owns, as the picker lists them; another user's album answers the same 404.
		$run       = new AlbumLinkRun(uid: $uid, albumId: $albumId);
		$run->info = $this->albums->albumInfo(run: $run, requiredOwner: $uid) ?? throw new Exception('Photos album not found', 404);

		return $this->persistLink(target: $target, run: $run);
	}//end linkAlbum()

	/**
	 * Build, stamp and insert the link row for an album.
	 *
	 * @param LinkTarget   $target The object to link to.
	 * @param AlbumLinkRun $run    The linking user, the album id and its fetched info.
	 *
	 * @return PhotoLink The persisted link row.
	 */
	private function persistLink(LinkTarget $target, AlbumLinkRun $run): PhotoLink {
		$link = new PhotoLink();
		$link->setAlbumId($run->albumId);
		$this->applyAlbumInfo(link: $link, info: $run->info);
		$target->stamp(link: $link, linkedBy: $run->uid);

		return $this->photoLinkMapper->insert($link);
	}//end persistLink()

	/**
	 * Copy album info onto a link row.
	 *
	 * @param PhotoLink           $link The link row.
	 * @param array<string,mixed> $info Album info `{ name, coverPhotoUrl, photoCount, lastEdited }`.
	 *
	 * @return void
	 */
	private function applyAlbumInfo(PhotoLink $link, array $info): void {
		$link->setAlbumName($info['name']);
		$link->setCoverPhotoUrl($info['coverPhotoUrl']);
		$link->setPhotoCount($info['photoCount']);
		$link->setLastEdited($info['lastEdited']);
	}//end applyAlbumInfo()

	/**
	 * Create a new NC Photos album and link it to an OR object.
	 *
	 * @param LinkTarget $target The object to link to.
	 * @param string $name New album name.
	 *
	 * @return PhotoLink The persisted link row.
	 *
	 * @throws Exception On missing user (401), empty name (400),
	 *                   Photos unavailable (503).
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the create-and-link-album contract is owned by the integration-photos capability.
	 */
	#[\Override]
	public function createAndLinkAlbum(LinkTarget $target, string $name): PhotoLink {
		$uid = $this->runtime->requireUid();

		$name = trim($name);
		if ($name === '') {
			throw new Exception('Album name is required', 400);
		}

		$run       = new AlbumLinkRun(uid: $uid, albumId: $this->albums->createAlbum(uid: $uid, name: $name));
		$run->info = ['name' => $name, 'coverPhotoUrl' => null, 'photoCount' => 0, 'lastEdited' => new DateTime()];

		return $this->persistLink(target: $target, run: $run);
	}//end createAndLinkAlbum()

	/**
	 * Unlink an album from an object.
	 *
	 * Does NOT delete the album itself — it stays in NC Photos for the
	 * user and for any other linked objects.
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 * @param int $albumId NC Photos album id.
	 *
	 * @return void
	 *
	 * @throws Exception On missing user (401) or no matching link (404).
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the unlink-album contract is owned by the integration-photos capability.
	 */
	#[\Override]
	public function unlinkAlbum(string $objectUuid, int $albumId): void {
		$this->runtime->requireUid();

		$deleted = $this->photoLinkMapper->deleteByObjectAndAlbum($objectUuid, $albumId);
		if ($deleted === 0) {
			throw new Exception('Photo link not found', 404);
		}
	}//end unlinkAlbum()

	/**
	 * Return the linked albums for an object, refreshing the cached
	 * cover/count/last_edited columns when a row is older than 24h.
	 *
	 * @param string $objectUuid Parent OR object uuid.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the linked-albums listing contract is owned by the integration-photos capability.
	 */
	#[\Override]
	public function getLinkedAlbums(string $objectUuid): array {
		$links = $this->photoLinkMapper->findByObjectUuid($objectUuid);
		$refreshAs = null;
		if ($this->isPhotosAvailable() === true) {
			$refreshAs = $this->runtime->userSession()->getUser()?->getUID();
		}

		$results = [];
		foreach ($links as $link) {
			$results[] = $this->linkedRow(link: $this->currentLink(link: $link, refreshAs: $refreshAs));
		}

		return $results;
	}//end getLinkedAlbums()

	/**
	 * The link, refreshed from NC Photos first when Photos and a user are there and its cache is stale.
	 *
	 * @param PhotoLink   $link      The link row.
	 * @param string|null $refreshAs The current user when NC Photos is available, else null.
	 *
	 * @return PhotoLink
	 */
	private function currentLink(PhotoLink $link, ?string $refreshAs): PhotoLink {
		if ($refreshAs !== null && $this->isStale(link: $link) === true) {
			return $this->refreshLink(link: $link, uid: $refreshAs);
		}

		return $link;
	}//end currentLink()

	/**
	 * Serialise a link row with its Photos deep link.
	 *
	 * @param PhotoLink $link The link row.
	 *
	 * @return array<string,mixed>
	 */
	private function linkedRow(PhotoLink $link): array {
		$row        = $link->jsonSerialize();
		$row['url'] = $this->albums->deepLink(albumName: (string)($row['albumName'] ?? ''));

		return $row;
	}//end linkedRow()

	/**
	 * Return the current user's NC Photos albums (picker source).
	 *
	 * Optional substring search against the album name. Returns an empty
	 * array when Photos is unavailable.
	 *
	 * @param string|null $search Optional name-substring filter.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the picker-source contract is owned by the integration-photos capability.
	 */
	#[\Override]
	public function getAvailableAlbums(?string $search = null): array {
		return $this->albums->pickerAlbums(search: $search);
	}//end getAvailableAlbums()

	/**
	 * Whether a link row's cache is older than the stale window.
	 *
	 * @param PhotoLink $link The link row.
	 *
	 * @return bool
	 */
	private function isStale(PhotoLink $link): bool {
		$linkedAt = $link->getLinkedAt();

		return $linkedAt === null || (time() - $linkedAt->getTimestamp()) > self::STALE_AFTER;
	}//end isStale()

	/**
	 * Refresh a link row's cached album metadata in place.
	 *
	 * Best-effort: when the album can't be resolved the link is left
	 * untouched (the album may have been deleted in NC Photos).
	 *
	 * @param PhotoLink $link The link row.
	 * @param string $uid The owning user id.
	 *
	 * @return PhotoLink The (possibly updated) link row.
	 */
	private function refreshLink(PhotoLink $link, string $uid): PhotoLink {
		$info = $this->albums->albumInfo(run: new AlbumLinkRun(uid: $uid, albumId: (int)$link->getAlbumId()));
		if ($info === null) {
			return $link;
		}

		$this->applyAlbumInfo(link: $link, info: $info);
		$link->setLinkedAt(new DateTime());

		try {
			return $this->photoLinkMapper->update($link);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('PhotoLinkService::refreshLink update failed: ' . $e->getMessage());
			return $link;
		}
	}//end refreshLink()
}//end class
