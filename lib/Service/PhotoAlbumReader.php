<?php

/**
 * Photo Album Reader
 *
 * The NC Photos side of PhotoLinkService: resolves Photos' AlbumMapper
 * lazily, creates albums, reads one album's metadata, lists the user's
 * albums for the picker and builds the Photos deep link. Every Photos call
 * sits behind a `Throwable` guard so OpenRegister keeps working when Photos
 * is missing or fails (ADR-019 AD-23 graceful degradation).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec exclude ADR-011 helper private to PhotoLinkService; the album contracts are owned by the integration-photos capability.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Exception;
use OCP\IURLGenerator;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads and creates NC Photos albums for PhotoLinkService.
 *
 * @spec exclude ADR-011 helper private to PhotoLinkService.
 */
final class PhotoAlbumReader {
	private const REQUIRED_APP = 'photos';

	private const ALBUM_MAPPER = 'OCA\\Photos\\Album\\AlbumMapper';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface            $container    Container for late-bound Photos classes.
	 * @param IURLGenerator                 $urlGenerator URL generator for deep links.
	 * @param LinkServiceRuntimeInterface   $runtime      Whether the app is enabled, the current user, and the logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IURLGenerator $urlGenerator,
		private readonly LinkServiceRuntimeInterface $runtime,
	) {
	}//end __construct()

	/**
	 * Whether NC Photos is installed + enabled for the current user.
	 *
	 * @return bool
	 *
	 * @spec exclude ADR-011 helper private to PhotoLinkService; the album contracts are owned by the integration-photos capability.
	 */
	public function isAvailable(): bool {
		return $this->runtime->appManager()->isEnabledForUser(self::REQUIRED_APP);
	}//end isAvailable()

	/**
	 * Resolve NC Photos' AlbumMapper lazily.
	 *
	 * Returns null when Photos is absent or the class can't be
	 * resolved, so callers degrade gracefully (ADR-019 AD-23).
	 *
	 * @return object|null The AlbumMapper instance or null.
	 */
	private function albumMapper(): ?object {
		if ($this->isAvailable() === false) {
			return null;
		}

		try {
			return $this->container->get(self::ALBUM_MAPPER);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('PhotoLinkService: AlbumMapper unavailable: ' . $e->getMessage());
			return null;
		}
	}//end albumMapper()

	/**
	 * Create an album in NC Photos and return its id.
	 *
	 * @param string $uid  The owning user.
	 * @param string $name The album name (trimmed, non-empty).
	 *
	 * @return int The new album id.
	 *
	 * @throws Exception When Photos is unavailable (503) or the create fails (500).
	 *
	 * @spec exclude ADR-011 helper private to PhotoLinkService; the album contracts are owned by the integration-photos capability.
	 */
	public function createAlbum(string $uid, string $name): int {
		$mapper = $this->albumMapper() ?? throw new Exception('NC Photos is not available', 503);
		try {
			return (int)$mapper->create($uid, $name)->getId();
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('PhotoLinkService::createAndLinkAlbum failed: ' . $e->getMessage());
			throw new Exception('Failed to create Photos album', 500);
		}
	}//end createAlbum()

	/**
	 * Fetch normalised album metadata from NC Photos.
	 *
	 * @param AlbumLinkRun $run           The owning user and the album id.
	 * @param string|null  $requiredOwner When set, an album this user does not own answers null.
	 *
	 * @return array{name:string,coverPhotoUrl:?string,photoCount:?int,lastEdited:?DateTime}|null
	 *
	 * @spec exclude ADR-011 helper private to PhotoLinkService; the album contracts are owned by the integration-photos capability.
	 */
	public function albumInfo(AlbumLinkRun $run, string|null $requiredOwner = null): array|null {
		$mapper = $this->albumMapper();
		$album  = $this->findAlbum(mapper: $mapper, albumId: $run->albumId);
		if ($album === null || $this->ownedBy(album: $album, requiredOwner: $requiredOwner) === false) {
			return null;
		}

		return [
			'name' => (string)$album->getTitle(),
			'coverPhotoUrl' => $this->deepLink(albumName: (string)$album->getTitle()),
			'photoCount' => $this->countPhotos(mapper: $mapper, run: $run),
			'lastEdited' => $this->lastEdited(album: $album),
		];
	}//end albumInfo()

	/**
	 * The current user's NC Photos albums as picker rows, optionally filtered by name.
	 *
	 * Returns an empty array when Photos is unavailable or no user is signed in.
	 *
	 * @param string|null $search Optional name-substring filter.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec exclude ADR-011 helper private to PhotoLinkService; the album contracts are owned by the integration-photos capability.
	 */
	public function pickerAlbums(?string $search): array {
		$mapper = $this->albumMapper();
		$uid    = $this->runtime->userSession()->getUser()?->getUID();
		if ($mapper === null || $uid === null) {
			return [];
		}

		return $this->pickerRows(
			albums: $this->albumsForUser(mapper: $mapper, uid: $uid),
			needle: $this->searchNeedle(search: $search)
		);
	}//end pickerAlbums()

	/**
	 * Picker rows for the albums that are readable and pass the name filter.
	 *
	 * @param iterable<object> $albums NC Photos `AlbumInfo` instances.
	 * @param string|null      $needle Lower-cased name-substring filter, or null.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function pickerRows(iterable $albums, ?string $needle): array {
		$out = [];
		foreach ($albums as $album) {
			$row = $this->pickerRow(album: $album, needle: $needle);
			if ($row !== null) {
				$out[] = $row;
			}
		}

		return $out;
	}//end pickerRows()

	/**
	 * Build the NC Photos deep link for an album.
	 *
	 * NC Photos routes albums by NAME (`/apps/photos/albums/{name}`), not by the
	 * numeric id — verified live: `/albums/6` opens an empty "Album 6", while
	 * `/albums/{name}` opens the real album. The name is URL-encoded so spaces
	 * survive as a single path segment.
	 *
	 * @param string $albumName The album name.
	 *
	 * @return string
	 *
	 * @spec exclude ADR-011 helper private to PhotoLinkService; the album contracts are owned by the integration-photos capability.
	 */
	public function deepLink(string $albumName): string {
		return $this->urlGenerator->linkToRoute('photos.page.index') . 'albums/' . rawurlencode($albumName);
	}//end deepLink()

	/**
	 * The user's albums, or none when Photos fails to list them.
	 *
	 * @param object $mapper NC Photos AlbumMapper.
	 * @param string $uid    The user id.
	 *
	 * @return iterable<object>
	 */
	private function albumsForUser(object $mapper, string $uid): iterable {
		try {
			return $mapper->getForUser($uid);
		} catch (Throwable $e) {
			$this->runtime->logger()->warning('PhotoLinkService::getAvailableAlbums failed: ' . $e->getMessage());
			return [];
		}
	}//end albumsForUser()

	/**
	 * Map a single NC Photos album into a picker row, applying the
	 * optional name filter.
	 *
	 * @param object      $album  An NC Photos `AlbumInfo` instance.
	 * @param string|null $needle Lower-cased name-substring filter, or null.
	 *
	 * @return array<string,mixed>|null The picker row, or null when the
	 *                                  album is unreadable or filtered out.
	 */
	private function pickerRow(object $album, ?string $needle): ?array {
		$identity = $this->albumIdentity(album: $album);
		if ($identity === null || $this->matchesNeedle(name: $identity['name'], needle: $needle) === false) {
			return null;
		}

		$link = $this->deepLink(albumName: $identity['name']);
		return [
			'id' => $identity['id'],
			'name' => $identity['name'],
			'coverPhotoUrl' => $link,
			'photoCount' => null,
			'url' => $link,
		];
	}//end pickerRow()

	/**
	 * The lower-cased name filter for a picker search, or null when there is none.
	 *
	 * @param string|null $search The search text as typed.
	 *
	 * @return string|null
	 */
	private function searchNeedle(?string $search): ?string {
		if ($search === null || $search === '') {
			return null;
		}

		return mb_strtolower($search);
	}//end searchNeedle()

	/**
	 * An album's id and name, or null when Photos cannot read them.
	 *
	 * @param object $album An NC Photos `AlbumInfo` instance.
	 *
	 * @return array{id:int,name:string}|null
	 */
	private function albumIdentity(object $album): ?array {
		try {
			return [
				'id' => (int)$album->getId(),
				'name' => (string)$album->getTitle(),
			];
		} catch (Throwable $e) {
			return null;
		}
	}//end albumIdentity()

	/**
	 * Whether an album name passes the picker's name filter.
	 *
	 * @param string      $name   The album name.
	 * @param string|null $needle Lower-cased name-substring filter, or null for no filter.
	 *
	 * @return bool
	 */
	private function matchesNeedle(string $name, ?string $needle): bool {
		return $needle === null || str_contains(mb_strtolower($name), $needle) === true;
	}//end matchesNeedle()

	/**
	 * The uid of the album's owner, or null when Photos does not say.
	 *
	 * @param object $album The Photos AlbumInfo.
	 *
	 * @return string|null The owner's uid.
	 */
	private function albumOwner(object $album): ?string {
		try {
			return (string)$album->getUserId();
		} catch (Throwable $e) {
			return null;
		}
	}//end albumOwner()

	/**
	 * Whether the album belongs to the required owner; any album passes when no owner is required.
	 *
	 * @param object      $album         The Photos AlbumInfo.
	 * @param string|null $requiredOwner The uid that must own the album, or null for any owner.
	 *
	 * @return bool
	 */
	private function ownedBy(object $album, ?string $requiredOwner): bool {
		return $requiredOwner === null || $this->albumOwner(album: $album) === $requiredOwner;
	}//end ownedBy()

	/**
	 * Look an album up in NC Photos, or null when it is missing or the lookup fails.
	 *
	 * @param object|null $mapper  NC Photos AlbumMapper, null when Photos is unavailable.
	 * @param int         $albumId The album id.
	 *
	 * @return object|null
	 */
	private function findAlbum(?object $mapper, int $albumId): ?object {
		if ($mapper === null) {
			return null;
		}

		try {
			return $mapper->get($albumId);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('PhotoLinkService::fetchAlbumInfo get failed: ' . $e->getMessage());
			return null;
		}
	}//end findAlbum()

	/**
	 * When a photo was last added to the album, or null when unknown.
	 *
	 * @param object $album An NC Photos `AlbumInfo` instance.
	 *
	 * @return DateTime|null
	 */
	private function lastEdited(object $album): ?DateTime {
		try {
			$lastAdded = (int)$album->getLastAddedPhoto();
			if ($lastAdded > 0) {
				return (new DateTime())->setTimestamp($lastAdded);
			}
		} catch (Throwable $e) {
			return null;
		}

		return null;
	}//end lastEdited()

	/**
	 * Best-effort photo count for an album.
	 *
	 * @param object       $mapper The AlbumMapper instance.
	 * @param AlbumLinkRun $run    The owning user and the album id.
	 *
	 * @return int|null The count, or null when it can't be resolved.
	 */
	private function countPhotos(object $mapper, AlbumLinkRun $run): ?int {
		try {
			$withFiles = $mapper->getForAlbumIdAndUserWithFiles($run->albumId, $run->uid, []);
			return count($withFiles);
		} catch (Throwable $e) {
			$this->runtime->logger()->debug('PhotoLinkService::countPhotos failed: ' . $e->getMessage());
			return null;
		}
	}//end countPhotos()
}//end class
