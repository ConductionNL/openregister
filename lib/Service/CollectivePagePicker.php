<?php

/**
 * CollectivePagePicker
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service;

use DateTime;
use OCP\IURLGenerator;
use Throwable;

/**
 * Turns NC Collectives pages into picker rows and deep links.
 *
 * Split out of CollectiveLinkService, which finds the user's collectives; this class
 * reads each collective's pages, applies the title filter and builds the rows, and
 * normalises a single page for a link row.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
 */
final class CollectivePagePicker {
	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator Builds the Collectives deep link.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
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
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	public function pagesOf(iterable $collectives, PageSearch $search): array {
		$out = [];
		foreach ($collectives as $collective) {
			array_push($out, ...$this->collectPages(search: $search, collective: $collective));
		}

		return $out;
	}//end pagesOf()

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
		foreach ($this->matchingRows(pages: $pages, search: $search) as $row) {
			$rows[] = ['pageId' => $row['pageId']] + $owner + $row;
		}

		return $rows;
	}//end collectPages()

	/**
	 * The picker rows, without their collective, of the pages that pass the title filter.
	 *
	 * @param iterable<object> $pages  Collectives PageInfo instances.
	 * @param PageSearch       $search The title filter.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function matchingRows(iterable $pages, PageSearch $search): array {
		$rows = [];
		foreach ($pages as $page) {
			$row = $this->pickerRowFromPage(page: $page, search: $search);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end matchingRows()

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
			'emoji' => $this->pageEmoji(page: $page),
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
	 */
	private function pageEmoji(object $page): mixed {
		try {
			return $page->getEmoji();
		} catch (Throwable $e) {
			return null;
		}
	}//end pageEmoji()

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
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	public function deepLink(int $pageId): string {
		return $this->urlGenerator->linkToRoute('collectives.start.index') . '?fileId=' . $pageId;
	}//end deepLink()

	/**
	 * Normalise a Collectives PageInfo + Collective into the info shape.
	 *
	 * @param object $page A Collectives PageInfo instance.
	 * @param object $collective The owning Collective entity.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-svc-flat-2/tasks.md#task-2
	 */
	public function normalisePage(object $page, object $collective): array {
		$lastModified = $this->pageModifiedTime(page: $page);
		$emoji = $this->pageEmoji(page: $page);
		$slug = $this->pageSlug(page: $page);

		return [
			'title' => (string)$page->getTitle(),
			'collectiveId' => (int)$collective->getId(),
			'collectiveName' => (string)$collective->getName(),
			'slug' => $slug,
			'emoji' => $emoji,
			'lastModified' => $lastModified,
			'url' => $this->deepLink(pageId: (int)$page->getId()),
		];
	}//end normalisePage()

	/**
	 * When a Collectives page was last modified.
	 *
	 * @param object $page Collectives page entity.
	 *
	 * @return DateTime|null Null when the page has no timestamp or its getter throws.
	 */
	private function pageModifiedTime(object $page): ?DateTime {
		$lastModified = null;
		try {
			$timestamp = (int)$page->getTimestamp();
			if ($timestamp > 0) {
				$lastModified = (new DateTime())->setTimestamp($timestamp);
			}
		} catch (Throwable $e) {
			$lastModified = null;
		}

		return $lastModified;
	}//end pageModifiedTime()

	/**
	 * The slug of a page; null when unset or unreadable.
	 *
	 * @param object $page Collectives page entity.
	 *
	 * @return mixed The slug.
	 */
	private function pageSlug(object $page): mixed {
		try {
			return $page->getSlug();
		} catch (Throwable $e) {
			return null;
		}
	}//end pageSlug()
}//end class
