<?php

/**
 * OpenRegister BookmarkRows
 *
 * NC Bookmarks entities read into the picker row and link-cache shapes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use Throwable;

/**
 * Normalises NC Bookmarks entities into picker rows and the details a link
 * row caches; tags come from the entity, else from the Bookmarks TagMapper,
 * with `or:*` marker tags stripped.
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */
final class BookmarkRows {

	/**
	 * Marker tag prefix kept off the bookmark's user-visible tag set.
	 *
	 * @var string
	 */
	private const TAG_PREFIX = 'or:';

	/**
	 * Constructor.
	 *
	 * @param BookmarkPeerMappers $mappers Resolves the Bookmarks TagMapper.
	 */
	public function __construct(
		private readonly BookmarkPeerMappers $mappers,
	) {
	}//end __construct()

	/**
	 * Normalise each listed bookmark into a picker row.
	 *
	 * @param iterable<object> $bookmarks NC Bookmarks entities.
	 *
	 * @return array<int,array{id:int,title:string,url:string,description:string,tags:array<int,string>,added:?int}>
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function normaliseAll(iterable $bookmarks): array {
		$out = [];
		foreach ($bookmarks as $bookmark) {
			$out[] = $this->normaliseBookmark(bookmark: $bookmark);
		}

		return $out;
	}//end normaliseAll()

	/**
	 * The details a link row caches of a bookmark.
	 *
	 * @param object $bookmark NC Bookmarks Bookmark entity.
	 *
	 * @return array{title:string,url:string,description:string,tags:array<int,string>,addedAt:?DateTime}
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function cachedDetails(object $bookmark): array {
		$normalised = $this->normaliseBookmark(bookmark: $bookmark);
		$addedAt = $this->addedAt(added: $normalised['added'] ?? 0);

		return [
			'title' => $normalised['title'],
			'url' => $normalised['url'],
			'description' => $normalised['description'],
			'tags' => $normalised['tags'],
			'addedAt' => $addedAt,
		];
	}//end cachedDetails()

	/**
	 * Normalise a NC Bookmarks bookmark entity into the picker/leaf row
	 * shape. Tags are read via TagMapper when not already joined on the
	 * entity, and `or:*` markers are stripped.
	 *
	 * @param object $bookmark NC Bookmarks Bookmark entity.
	 *
	 * @return array{id:int,title:string,url:string,description:string,tags:array<int,string>,added:?int}
	 */
	private function normaliseBookmark(object $bookmark): array {
		$arr = $this->bookmarkFields(bookmark: $bookmark);
		$id = $this->bookmarkIdOf(bookmark: $bookmark, fields: $arr);
		$url = (string)($arr['url'] ?? '');

		$tags = $this->bookmarkTags(bookmark: $bookmark, id: $id);

		return [
			'id' => $id,
			'title' => (string)($arr['title'] ?? $url),
			'url' => $url,
			'description' => (string)($arr['description'] ?? ''),
			'tags' => $this->cleanTags(tags: $tags),
			'added' => $this->addedEpoch(fields: $arr),
		];
	}//end normaliseBookmark()

	/**
	 * The fields of a bookmark entity: its toArray() when it has one, else its public properties.
	 *
	 * @param object $bookmark NC Bookmarks Bookmark entity.
	 *
	 * @return array<string,mixed>
	 */
	private function bookmarkFields(object $bookmark): array {
		$arr = (array)$bookmark;
		if (method_exists($bookmark, 'toArray') === true) {
			$arr = $bookmark->toArray();
		}

		return $arr;
	}//end bookmarkFields()

	/**
	 * The id of a bookmark: its `id` field, else its getId().
	 *
	 * @param object              $bookmark NC Bookmarks Bookmark entity.
	 * @param array<string,mixed> $fields   The bookmark's fields.
	 *
	 * @return int
	 */
	private function bookmarkIdOf(object $bookmark, array $fields): int {
		$idFallback = 0;
		if (method_exists($bookmark, 'getId') === true) {
			$idFallback = $bookmark->getId();
		}

		return (int)($fields['id'] ?? $idFallback);
	}//end bookmarkIdOf()

	/**
	 * When a bookmark was added, as an epoch.
	 *
	 * @param array<string,mixed> $fields The bookmark's fields.
	 *
	 * @return int|null Null when the bookmark has no `added` field.
	 */
	private function addedEpoch(array $fields): ?int {
		$added = null;
		if (isset($fields['added']) === true) {
			$added = (int)$fields['added'];
		}

		return $added;
	}//end addedEpoch()

	/**
	 * The added-at time of a bookmark, or null when it has none.
	 *
	 * @param int $added Unix timestamp from Bookmarks; 0 when unknown.
	 *
	 * @return DateTime|null
	 */
	private function addedAt(int $added): ?DateTime {
		if ($added <= 0) {
			return null;
		}

		try {
			return new DateTime('@' . $added);
		} catch (Throwable $e) {
			return null;
		}
	}//end addedAt()

	/**
	 * The tags of a bookmark: its own, else (with a positive id) those the tag mapper finds.
	 *
	 * @param object $bookmark The NC Bookmarks entity.
	 * @param int    $id       The bookmark id.
	 *
	 * @return mixed
	 */
	private function bookmarkTags(object $bookmark, int $id): mixed {
		$tags = [];
		if (method_exists($bookmark, 'getTags') === true) {
			$rawTags = $bookmark->getTags();
			if (is_array($rawTags) === true) {
				$tags = $rawTags;
			}
		}

		if (count($tags) > 0 || $id <= 0) {
			return $tags;
		}

		return $this->lookupTags(id: $id);
	}//end bookmarkTags()

	/**
	 * The tags the NC Bookmarks tag mapper holds for a bookmark; none when it cannot be read.
	 *
	 * @param int $id The bookmark id.
	 *
	 * @return mixed
	 */
	private function lookupTags(int $id): mixed {
		$tagMapper = $this->mappers->tagMapper();
		if ($tagMapper === null) {
			return [];
		}

		try {
			return $tagMapper->findByBookmark($id);
		} catch (Throwable $e) {
			return [];
		}
	}//end lookupTags()

	/**
	 * Strip empty + `or:*` marker tags and re-index.
	 *
	 * @param array<int,mixed> $tags Raw tags.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function cleanTags(array $tags): array {
		$out = [];
		foreach ($tags as $tag) {
			if (is_string($tag) === false) {
				continue;
			}

			$trimmed = trim($tag);
			if ($trimmed === '' || str_starts_with($trimmed, self::TAG_PREFIX) === true) {
				continue;
			}

			$out[] = $trimmed;
		}

		return array_values(array_unique($out));
	}//end cleanTags()
}//end class
