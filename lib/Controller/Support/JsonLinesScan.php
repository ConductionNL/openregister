<?php

/**
 * JsonLinesScan — the cursor pages a JSON Lines listing reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

/**
 * One JSON Lines listing read as cursor pages: the listing without its own
 * order and paging, the line cap (`_limit`, 0 for none) and the cursor the
 * first page starts after. Each page reads at most PAGE_SIZE rows, ordered
 * by UUID and starting after the previous page's last one.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
 */
final class JsonLinesScan {

	/**
	 * The most rows one page reads.
	 */
	public const PAGE_SIZE = 500;

	/**
	 * Constructor.
	 *
	 * @param array  $listing The listing scope, its params without order, paging and cursor.
	 * @param int    $cap     The most lines written; 0 for no cap.
	 * @param string $start   The cursor the first page starts after; '' for the start.
	 *
	 * @psalm-param array<string, mixed> $listing
	 */
	public function __construct(
		public readonly array $listing,
		public readonly int $cap,
		public readonly string $start
	) {
	}//end __construct()

	/**
	 * The scan of a listing scope, starting after a cursor.
	 *
	 * @param array  $listing The listing scope as requested.
	 * @param string $start   The cursor the first page starts after; '' for the start.
	 *
	 * @psalm-param array<string, mixed> $listing
	 *
	 * @return self
	 */
	public static function of(array $listing, string $start): self {
		$base = array_diff_key($listing['params'], ['_order' => true, '_limit' => true, '_page' => true, '_offset' => true]);
		unset($base['@self']['uuid']['gt']);
		if (($base['@self']['uuid'] ?? null) === []) {
			unset($base['@self']['uuid']);
		}

		$cap = (int)($listing['params']['_limit'] ?? 0);
		$listing['params'] = $base;
		return new self(listing: $listing, cap: $cap, start: $start);
	}//end of()

	/**
	 * The rows the next page reads, once $written lines are out.
	 *
	 * @param int $written The lines written so far.
	 *
	 * @return int The page size
	 */
	public function pageSize(int $written): int {
		if ($this->cap === 0) {
			return self::PAGE_SIZE;
		}

		return min(self::PAGE_SIZE, ($this->cap - $written));
	}//end pageSize()

	/**
	 * The listing scope of one page: ordered by UUID, after the cursor, at most $size rows.
	 *
	 * @param string $cursor The cursor the page starts after; '' for the start.
	 * @param int    $size   The page size.
	 *
	 * @return array The page's listing scope
	 *
	 * @psalm-return array<string, mixed>
	 */
	public function page(string $cursor, int $size): array {
		$page = $this->listing;
		$page['params']['_order'] = ['@self.uuid' => 'ASC'];
		$page['params']['_limit'] = $size;
		if ($cursor !== '') {
			$page['params']['@self']['uuid']['gt'] = $cursor;
		}

		return $page;
	}//end page()

	/**
	 * Whether another page follows: there is a next cursor and the cap is not reached.
	 *
	 * @param string $cursor  The next cursor; '' when the last page was not full.
	 * @param int    $written The lines written so far.
	 *
	 * @return bool
	 */
	public function continues(string $cursor, int $written): bool {
		if ($cursor === '') {
			return false;
		}

		return $this->cap === 0 || $written < $this->cap;
	}//end continues()
}//end class
