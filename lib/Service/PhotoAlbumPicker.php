<?php

/**
 * PhotoAlbumPicker: the NC Photos album picker rows and album deep links.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IURLGenerator;
use Throwable;

/**
 * Lists the current user's NC Photos albums as picker rows and builds album deep links.
 *
 * Split off PhotoLinkService, which builds one in its constructor; Photos
 * failures degrade to no rows (ADR-019 AD-23), as they did there.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @spec openspec/specs/integration-photos/spec.md
 */
final class PhotoAlbumPicker {

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator      $urlGenerator URL generator for album deep links.
	 * @param LinkServiceRuntime $runtime      Supplies the logger.
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		private readonly LinkServiceRuntime $runtime,
	) {
	}//end __construct()

	/**
	 * Picker rows for a user's albums, filtered by an optional name substring.
	 *
	 * @param object      $mapper NC Photos AlbumMapper.
	 * @param string      $uid    The user id.
	 * @param string|null $search Optional name-substring filter.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the picker-source contract is owned by the integration-photos capability.
	 */
	public function rows(object $mapper, string $uid, ?string $search): array {
		$albums = $this->albumsForUser(mapper: $mapper, uid: $uid);

		return $this->pickerRows(albums: $albums, needle: $this->searchNeedle(search: $search));
	}//end rows()

	/**
	 * The lower-cased search filter, or null for no filter.
	 *
	 * @param string|null $search Optional name-substring filter.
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
	 * Picker rows for the readable albums that pass the filter.
	 *
	 * @param iterable<object> $albums NC Photos albums.
	 * @param string|null      $needle Lower-cased name filter, or null.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function pickerRows(iterable $albums, ?string $needle): array {
		$out = [];
		foreach ($albums as $album) {
			$row = $this->pickerRowFromAlbum(album: $album, needle: $needle);
			if ($row !== null) {
				$out[] = $row;
			}
		}

		return $out;
	}//end pickerRows()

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
	 * @param object $album An NC Photos `AlbumInfo` instance.
	 * @param string|null $needle Lower-cased name-substring filter, or null.
	 *
	 * @return array<string,mixed>|null The picker row, or null when the
	 *                                  album is unreadable or filtered out.
	 */
	private function pickerRowFromAlbum(object $album, ?string $needle): ?array {
		$identity = $this->albumIdentity(album: $album);
		if ($identity === null || $this->matchesNeedle(name: $identity['name'], needle: $needle) === false) {
			return null;
		}

		return [
			'id' => $identity['id'],
			'name' => $identity['name'],
			'coverPhotoUrl' => $this->deepLink(albumName: $identity['name']),
			'photoCount' => null,
			'url' => $this->deepLink(albumName: $identity['name']),
		];
	}//end pickerRowFromAlbum()

	/**
	 * Read an album's name and id, or null when the album is unreadable.
	 *
	 * @param object $album An NC Photos `AlbumInfo` instance.
	 *
	 * @return array{name:string,id:int}|null
	 */
	private function albumIdentity(object $album): ?array {
		try {
			return ['name' => (string)$album->getTitle(), 'id' => (int)$album->getId()];
		} catch (Throwable $e) {
			return null;
		}
	}//end albumIdentity()

	/**
	 * Whether an album name passes the lower-cased substring filter (always, without one).
	 *
	 * @param string      $name   Album name.
	 * @param string|null $needle Lower-cased filter, or null.
	 *
	 * @return bool
	 */
	private function matchesNeedle(string $name, ?string $needle): bool {
		return $needle === null || str_contains(mb_strtolower($name), $needle) === true;
	}//end matchesNeedle()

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
	 * @spec exclude ADR-019 Tier-2 integration link-service facade; the deep-link shape is owned by the integration-photos capability.
	 */
	public function deepLink(string $albumName): string {
		return $this->urlGenerator->linkToRoute('photos.page.index') . 'albums/' . rawurlencode($albumName);
	}//end deepLink()
}//end class
