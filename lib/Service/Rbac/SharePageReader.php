<?php

/**
 * Reads a caller's shares from core's share manager, one type and direction at a time.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Pages through one share type in one direction and keeps the shares that name an object.
 *
 * ObjectGrantResolver builds the grant map from every page; its any-grant probe stops at
 * the first page with an admitted share.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class SharePageReader {
	/**
	 * Shares to read per type before giving up.
	 *
	 * Core's own default is 50. A caller with more granted objects than this
	 * would silently stop seeing the rest, so the bound is paged through and a
	 * WARNING is logged when it is actually hit — a silent truncation here reads
	 * as "you have no access", which is indistinguishable from a revoked share.
	 *
	 * @var integer
	 */
	private const PAGE_SIZE = 100;

	/**
	 * Maximum pages per share type.
	 *
	 * @var integer
	 */
	private const MAX_PAGES = 20;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface      $logger     Logs an unreadable type and the paging bound.
	 * @param ShareGrantAttributes $attributes Reads the object a share names.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ShareGrantAttributes $attributes,
	) {
	}//end __construct()

	/**
	 * Whether one share type in one direction holds an admitted grant, page by page.
	 *
	 * @param ShareGrantRun      $run     The caller, the direction and the share type.
	 * @param StoredFolderShares $folders The folder check a candidate share passes.
	 *
	 * @return bool
	 */
	public function admitsAny(ShareGrantRun $run, StoredFolderShares $folders): bool {
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$run->candidates = [];
			$more = $this->absorbPage(run: $run, shares: $this->readPage(run: $run, page: $page));
			if ($folders->admitted(candidates: $run->candidates) !== []) {
				return true;
			}

			if ($more === false) {
				return false;
			}
		}

		return false;
	}//end admitsAny()
	/**
	 * Page through one share type, adding folder shares to the grant map.
	 *
	 * @param ShareGrantRun $run The manager, the caller, the share type, and the grant map it fills.
	 *
	 * @return void
	 */
	public function collect(ShareGrantRun $run): void {
		$page = 0;
		while ($page < self::MAX_PAGES) {
			if ($this->absorbPage(run: $run, shares: $this->readPage(run: $run, page: $page)) === false) {
				return;
			}

			$page++;
		}

		$this->warnPagingBound(run: $run);
	}//end collect()
	/**
	 * Say that the paging bound was hit, so some grants of this type were not read.
	 *
	 * @param ShareGrantRun $run The run: its share type.
	 *
	 * @return void
	 */
	private function warnPagingBound(ShareGrantRun $run): void {
		$this->logger->warning(
			message: '[ObjectGrantResolver] Hit the share paging bound; some grants were NOT read',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'shareType' => $run->shareType,
				'bound' => (self::PAGE_SIZE * self::MAX_PAGES),
			]
		);
	}//end warnPagingBound()
	/**
	 * Add one page of shares to the run's candidates, and say whether another page may follow.
	 *
	 * @param ShareGrantRun $run    The run whose grant map takes the shares.
	 * @param IShare[]      $shares The page.
	 *
	 * @return bool True when the page was full, so the next one must be read.
	 */
	private function absorbPage(ShareGrantRun $run, array $shares): bool {
		if (empty($shares) === true) {
			return false;
		}

		foreach ($shares as $share) {
			$uuid = $this->attributes->objectUuidOf(share: $share);
			if ($uuid !== null) {
				$run->candidates[] = [$uuid, $share];
			}
		}

		return count($shares) >= self::PAGE_SIZE;
	}//end absorbPage()
	/**
	 * Read one page of one share type, or nothing when the read failed.
	 *
	 * @param ShareGrantRun $run  The manager, the caller and the share type.
	 * @param integer       $page Zero-based page number.
	 *
	 * @return IShare[] The shares, empty when the type must be skipped.
	 */
	private function readPage(ShareGrantRun $run, int $page): array {
		try {
			if ($run->issued === true) {
				// Only shares this caller initiated: not reshares of their
				// objects by others, which are those others' grants.
				return $run->manager->getSharesBy(
					$run->userId,
					$run->shareType,
					null,
					false,
					self::PAGE_SIZE,
					($page * self::PAGE_SIZE)
				);
			}

			return $run->manager->getSharedWith(
				$run->userId,
				$run->shareType,
				null,
				self::PAGE_SIZE,
				($page * self::PAGE_SIZE)
			);
		} catch (Throwable $e) {
			$this->warnUnreadableType(run: $run, error: $e);
			return [];
		}
	}//end readPage()
	/**
	 * Say that the shares of one type could not be read, so the type is skipped.
	 *
	 * @param ShareGrantRun $run   The run: its share type.
	 * @param Throwable     $error Why the read failed.
	 *
	 * @return void
	 */
	private function warnUnreadableType(ShareGrantRun $run, Throwable $error): void {
		$this->logger->warning(
			message: '[ObjectGrantResolver] Could not read shares for a type; skipping it',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'shareType' => $run->shareType,
				'exception' => $error->getMessage(),
			]
		);
	}//end warnUnreadableType()
}//end class
