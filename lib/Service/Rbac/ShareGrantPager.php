<?php

/**
 * Pages through a caller's principal shares of one type.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads one share type of a run page by page into the run's candidates.
 *
 * Built and used by ObjectGrantResolver only. A failed read skips the type and
 * hitting the paging bound is logged, so a truncated read never passes as
 * "no access" silently.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ShareGrantPager {

	/**
	 * Page size for share-manager reads.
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
	 * @param LoggerInterface      $logger     Logger.
	 * @param ShareGrantAttributes $attributes Reads the object a share is on.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ShareGrantAttributes $attributes,
	) {
	}//end __construct()

	/**
	 * Page through the run's share type, adding each share on an object to the run's candidates.
	 *
	 * @param ShareGrantRun $run The manager, the caller, the share type, and the candidates it fills.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function collectForType(ShareGrantRun $run): void {
		$page = 0;
		while ($page < self::MAX_PAGES) {
			if ($this->absorbPage(run: $run, shares: $this->readPage(run: $run, page: $page)) === false) {
				return;
			}

			$page++;
		}

		$this->warnPagingBound(run: $run);
	}//end collectForType()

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
	 * @param ShareGrantRun $run    The run whose candidates take the shares.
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
			return $this->fetchPage(run: $run, offset: ($page * self::PAGE_SIZE));
		} catch (Throwable $e) {
			$this->warnUnreadableType(run: $run, error: $e);
			return [];
		}
	}//end readPage()

	/**
	 * Read one page of one share type from the share manager.
	 *
	 * @param ShareGrantRun $run    The manager, the caller and the share type.
	 * @param integer       $offset The first share to read.
	 *
	 * @return IShare[] The shares.
	 */
	private function fetchPage(ShareGrantRun $run, int $offset): array {
		if ($run->issued === true) {
			// Only shares this caller initiated: not reshares of their
			// objects by others, which are those others' grants.
			return $run->manager->getSharesBy($run->userId, $run->shareType, null, false, self::PAGE_SIZE, $offset);
		}

		return $run->manager->getSharedWith($run->userId, $run->shareType, null, self::PAGE_SIZE, $offset);
	}//end fetchPage()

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
