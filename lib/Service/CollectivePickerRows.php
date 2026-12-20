<?php

/**
 * OpenRegister CollectivePickerRows
 *
 * The rows of the NC Collectives page picker, and a page's deep link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use OCP\IURLGenerator;
use Throwable;

/**
 * Turns NC Collectives pages into page-picker rows.
 *
 * Split out of {@see CollectiveLinkService}, which owns linking, creating and
 * refreshing pages; this class only reads pages (duck-typed: Collectives may
 * be absent) and shapes them for the picker, matching the search.
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */
final class CollectivePickerRows {

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator URL generator for deep links.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The picker rows of the matching pages of every Collective, in Collective order.
	 *
	 * @param iterable<object> $collectives Collective entities.
	 * @param PageSearch       $search      The page service, user and title filter.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function rows(iterable $collectives, PageSearch $search): array {
		$out = [];
		foreach ($collectives as $collective) {
			array_push($out, ...$this->collectPages(search: $search, collective: $collective));
		}

		return $out;
	}//end rows()

	/**
	 * The picker rows of a collective's pages.
	 *
	 * @param PageSearch $search     The page service, user and title filter.
	 * @param object     $collective A Collective entity.
	 *
	 * @return array<int,array<string,mixed>> The rows; empty when the pages cannot be read.
	 */
	private function collectPages(PageSearch $search, object $collective): array {
		try {
			$owner = ['collectiveId' => (int)$collective->getId(), 'collectiveName' => (string)$collective->getName()];
			$pages = $search->pageService->findAll($owner['collectiveId'], $search->uid);
		} catch (Throwable $e) {
			return [];
		}

		$rows = [];
		foreach ($pages as $page) {
			$rows[] = $this->ownedRow(row: $this->pickerRowFromPage(page: $page, search: $search), owner: $owner);
		}

		return array_values(array_filter($rows));
	}//end collectPages()

	/**
	 * A picker row with its collective in front of it, or null for no row.
	 *
	 * @param array<string,mixed>|null $row   The page's picker row, or null when the page is skipped.
	 * @param array<string,mixed>      $owner The collective's id and name.
	 *
	 * @return array<string,mixed>|null The row, starting with pageId then the collective.
	 */
	private function ownedRow(?array $row, array $owner): ?array {
		if ($row === null) {
			return null;
		}

		return ['pageId' => $row['pageId']] + $owner + $row;
	}//end ownedRow()

	/**
	 * Map a single NC Collectives page into a picker row without its
	 * collective, applying the title filter.
	 *
	 * @param object     $page   A Collectives PageInfo instance.
	 * @param PageSearch $search The title filter.
	 *
	 * @return array<string,mixed>|null The row, or null when the page is
	 *                                  unreadable or filtered out.
	 */
	private function pickerRowFromPage(object $page, PageSearch $search): ?array {
		$identity = self::pageIdentity(page: $page);
		if ($identity === null) {
			return null;
		}

		if ($search->matches(title: $identity['title']) === false) {
			return null;
		}

		return $this->pickerRow(page: $page, identity: $identity);
	}//end pickerRowFromPage()

	/**
	 * A page's title and id.
	 *
	 * @param object $page A Collectives PageInfo instance.
	 *
	 * @return array{title: string, pageId: int}|null Null when either cannot be read.
	 */
	private static function pageIdentity(object $page): ?array {
		try {
			return ['title' => (string)$page->getTitle(), 'pageId' => (int)$page->getId()];
		} catch (Throwable $e) {
			return null;
		}
	}//end pageIdentity()

	/**
	 * The picker row of a matching page.
	 *
	 * @param object                               $page     A Collectives PageInfo instance.
	 * @param array{title: string, pageId: int}    $identity Its title and id.
	 *
	 * @return array{pageId: int, title: string, emoji: mixed, lastModified: string|null, url: string}
	 */
	private function pickerRow(object $page, array $identity): array {
		$lastModified = $this->pageLastModified(page: $page);
		return [
			'pageId' => $identity['pageId'],
			'title' => $identity['title'],
			'emoji' => $this->emoji(page: $page),
			'lastModified' => $lastModified,
			'url' => $this->deepLink(pageId: $identity['pageId']),
		];
	}//end pickerRow()

	/**
	 * The modification time of a page as ATOM; null when unknown or unreadable.
	 *
	 * @param object $page A Collectives PageInfo instance.
	 *
	 * @return string|null The time.
	 */
	private function pageLastModified(object $page): ?string {
		try {
			$timestamp = (int)$page->getTimestamp();
		} catch (Throwable $e) {
			return null;
		}

		if ($timestamp <= 0) {
			return null;
		}

		return (new DateTime())->setTimestamp($timestamp)->format(DateTime::ATOM);
	}//end pageLastModified()

	/**
	 * The emoji of a page; null when unset or unreadable.
	 *
	 * @param object $page A Collectives PageInfo instance.
	 *
	 * @return mixed The emoji.
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function emoji(object $page): mixed {
		try {
			return $page->getEmoji();
		} catch (Throwable $e) {
			return null;
		}
	}//end emoji()

	/**
	 * Build the NC Collectives deep link for a page.
	 *
	 * Uses the stable `?fileId=` query form which Collectives resolves to
	 * the correct page regardless of slug/path, so the link survives
	 * renames + moves.
	 *
	 * @param int $pageId The page id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/generic-integrations/spec.md
	 */
	public function deepLink(int $pageId): string {
		return $this->urlGenerator->linkToRoute('collectives.start.index') . '?fileId=' . $pageId;
	}//end deepLink()
}//end class
