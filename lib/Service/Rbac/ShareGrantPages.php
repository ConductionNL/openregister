<?php

/**
 * Reads a caller's principal shares of one type, page by page, into a run's candidates.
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

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The paged share read of ObjectGrantResolver: the shares made with the caller,
 * or by the caller when the run reads issued grants, of the run's share type.
 *
 * Split out of ObjectGrantResolver so the resolver keeps the grant map and this
 * class keeps the paging. It writes only `candidates` on the run.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
final class ShareGrantPages {

	/**
	 * Shares read per page.
	 */
	public const PAGE_SIZE = 100;

	/**
	 * Pages read per share type before the read stops with a warning.
	 */
	public const MAX_PAGES = 20;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface      $logger     Warnings about unread shares.
	 * @param ShareGrantAttributes $attributes Reads the object a share names.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ShareGrantAttributes $attributes,
	) {
	}//end __construct()

	/**
	 * Read every page of the run's share type and add the shares that name an object to its candidates.
	 *
	 * @param ShareGrantRun $run The run; its share type and issued flag say what to read.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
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
