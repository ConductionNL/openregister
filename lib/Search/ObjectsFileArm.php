<?php

/**
 * OpenRegister ObjectsFileArm
 *
 * The file arm of the unified search provider: on the first page of a search
 * with a term, the file-content search lists matching files beside the object
 * hits, each titled by its file name and linked to the owning app's file
 * route or the owning object. A failing file arm answers no hits. The log
 * line keeps the provider's prefix.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\Search\SearchResultEntry;

/**
 * Lists a search page's file hits.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class ObjectsFileArm {
	/**
	 * Bundle the collaborators.
	 *
	 * @param FileHitSearch|null    $fileHits The file-content search; null when none is wired.
	 * @param ObjectsProviderOutput $output   The logger and the result formatter.
	 */
	public function __construct(
		private readonly ?FileHitSearch $fileHits,
		private readonly ObjectsProviderOutput $output,
	) {
	}//end __construct()

	/**
	 * The file hits of the first page: the file name as title, the excerpt and a link.
	 *
	 * The link is the owning app's own file route when it registered one
	 * (`fileUrlTemplate`), else the owning object's link.
	 *
	 * File hits ride on the first page only, after the object hits and bounded
	 * by the page size, so paging through the object hits never repeats them.
	 *
	 * @param ListQuery                                                                                      $page   The requested page.
	 * @param array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool} $target The schemas searched.
	 *
	 * @return array<int, SearchResultEntry> The file entries; the provider marks their kind.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-same-contract-holds-with-and-without-a-search-backend
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	public function entries(ListQuery $page, array $target): array {
		$term = trim((string)($page->search ?? ''));
		if ($this->searchesFiles(page: $page, term: $term) === false) {
			return [];
		}

		$entries = [];
		foreach ($this->fileHitsOrNone(page: $page, target: $target) as $hit) {
			if ($this->inRegister(object: $hit['object'], register: $target['register']) === false) {
				continue;
			}

			$entries[] = $this->fileEntry(hit: $hit, term: $term);
		}

		return $entries;
	}//end entries()

	/**
	 * Whether the file arm answers this page: a file search exists, the term is not empty and
	 * the page is the first one (file hits are only listed on it).
	 *
	 * @param ListQuery $page The requested page, for its offset.
	 * @param string    $term The trimmed search term.
	 *
	 * @return bool True when the file arm is searched.
	 */
	private function searchesFiles(ListQuery $page, string $term): bool {
		return $this->fileHits !== null && $term !== '' && ($page->offset ?? 0) <= 0;
	}//end searchesFiles()

	/**
	 * The file arm's hits for the page's term, or none when the file arm fails.
	 *
	 * @param ListQuery $page   The requested page, for its term and limit.
	 * @param array     $target The schemas searched.
	 *
	 * @psalm-param array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool} $target
	 *
	 * @return array The file hits.
	 */
	private function fileHitsOrNone(ListQuery $page, array $target): array {
		try {
			return $this->fileHits->search(
				query: new FileHitQuery(term: (string)($page->search ?? ''), schemaIds: $target['schemaIds']),
				limit: $page->limit
			);
		} catch (\Throwable $e) {
			$this->output->logger->error(
				'[ObjectsProvider] The file arm of the search failed; the object hits still answer: {error}',
				['error' => $e->getMessage(), 'exception' => $e]
			);
			return [];
		}
	}//end fileHitsOrNone()

	/**
	 * One file hit as a search entry: titled by the file (or its owner), the archive member appended.
	 *
	 * Its attributes carry the excerpt on its own and the owning object's uuid,
	 * register and schema, beside the file id and name.
	 *
	 * @param array{fileId: int, fileName: string, member?: string|null, excerpt: string, object: ObjectEntity} $hit  The file hit.
	 * @param string                                                                                            $term The search term.
	 *
	 * @return SearchResultEntry The entry.
	 */
	private function fileEntry(array $hit, string $term): SearchResultEntry {
		$owner = $this->output->resultFormatter->format(result: $hit['object'], term: $term)->jsonSerialize();

		$entry = new SearchResultEntry(
			(string)($owner['thumbnailUrl'] ?? ''),
			self::fileTitle(hit: $hit, owner: $owner),
			trim($hit['excerpt'].' · '.(string)($owner['title'] ?? ''), ' ·'),
			$this->fileLink(hit: $hit, ownerUrl: (string)($owner['resourceUrl'] ?? '')),
			(string)($owner['icon'] ?? ''),
			(bool)($owner['rounded'] ?? false)
		);

		return self::withFileAttributes(entry: $entry, hit: $hit);
	}//end fileEntry()

	/**
	 * A file hit's title: the file name (or its owner's title), the archive member appended.
	 *
	 * @param array $hit   The file hit.
	 * @param array $owner The owning object's formatted entry.
	 *
	 * @psalm-param array{fileId: int, fileName: string, member?: string|null, excerpt: string, object: ObjectEntity} $hit
	 *
	 * @return string The title.
	 */
	private static function fileTitle(array $hit, array $owner): string {
		$title = $hit['fileName'];
		if ($title === '') {
			$title = (string)($owner['title'] ?? '');
		}

		$member = ($hit['member'] ?? null);
		if ($member !== null) {
			$title .= ' › '.$member;
		}

		return $title;
	}//end fileTitle()

	/**
	 * A file entry with the file hit's attributes.
	 *
	 * @param SearchResultEntry $entry The entry.
	 * @param array             $hit   The file hit.
	 *
	 * @psalm-param array{fileId: int, fileName: string, member?: string|null, excerpt: string, object: ObjectEntity} $hit
	 *
	 * @return SearchResultEntry The entry.
	 */
	private static function withFileAttributes(SearchResultEntry $entry, array $hit): SearchResultEntry {
		$member = ($hit['member'] ?? null);
		$entry->addAttribute('fileId', (string)$hit['fileId']);
		$entry->addAttribute('fileName', $hit['fileName']);
		// The passage alone and the owning object, so a client that lists its own
		// records (a search page per schema) can put the passage on that record's row.
		$entry->addAttribute('excerpt', $hit['excerpt']);
		$entry->addAttribute('object', (string)$hit['object']->getUuid());
		$entry->addAttribute('register', (string)$hit['object']->getRegister());
		$entry->addAttribute('schema', (string)$hit['object']->getSchema());
		if ($member !== null) {
			$entry->addAttribute('member', $member);
		}

		return $entry;
	}//end withFileAttributes()

	/**
	 * Where a file hit opens: the owning app's file route, else the object's link.
	 *
	 * @param array{fileId: int, fileName: string, member?: string|null, excerpt: string, object: ObjectEntity} $hit      The file hit.
	 * @param string                                                                     $ownerUrl The owning object's link.
	 *
	 * @return string The link.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	private function fileLink(array $hit, string $ownerUrl): string {
		return ($this->output->resultFormatter->fileUrl(owner: $hit['object'], fileId: $hit['fileId']) ?? $ownerUrl);
	}//end fileLink()

	/**
	 * Whether an object lies in the register the request names by id; any register when none or a slug is named.
	 *
	 * A register named by slug has already narrowed the schema ids the file arm searched.
	 *
	 * @param ObjectEntity $object   The object.
	 * @param mixed        $register The `register` filter.
	 *
	 * @return bool
	 */
	private function inRegister(ObjectEntity $object, mixed $register): bool {
		if (is_int($register) === false) {
			return true;
		}

		return (string)$object->getRegister() === (string)$register;
	}//end inRegister()
}//end class
