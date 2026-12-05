<?php

/**
 * StemmedHeadline — PostgreSQL's ts_headline marks the words only the stemmer matches.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/search-dutch-language-quality/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks PostgreSQL to mark the words of a text that match a search under the
 * saved text search configuration, so `omgevingsvergunningen` marks
 * `omgevingsvergunning`.
 *
 * The text comes back whole, unescaped, with each match between
 * {@see self::START} and {@see self::STOP}; the caller cuts the window and
 * escapes it. Null when this database does not stem, nothing matched, or the
 * query failed.
 *
 * @spec openspec/changes/search-dutch-language-quality/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
class StemmedHeadline {

	/**
	 * Where a match starts in the answered text.
	 *
	 * @var string
	 */
	public const START = "\x01";

	/**
	 * Where a match stops in the answered text.
	 *
	 * @var string
	 */
	public const STOP = "\x02";

	/**
	 * Constructor.
	 *
	 * @param IDBConnection            $db     The database asked.
	 * @param TextSearchConfiguration  $config The saved text search configuration.
	 * @param LoggerInterface          $logger Where a failed query is noted.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly TextSearchConfiguration $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The text with its stemmed matches between START and STOP, or null when there is none.
	 *
	 * @param string $text   The text to mark.
	 * @param string $search The search term.
	 *
	 * @return string|null The marked text, or null.
	 *
	 * @spec openspec/changes/search-dutch-language-quality/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function marked(string $text, string $search): ?string {
		$configuration = $this->config->active();
		if ($configuration === null || $configuration === 'simple' || trim($text) === '' || trim($search) === '') {
			return null;
		}

		try {
			$result = $this->db->executeQuery(
				'SELECT ts_headline(CAST(? AS regconfig), ?, plainto_tsquery(CAST(? AS regconfig), ?), ?)',
				[$configuration, $text, $configuration, $search, 'StartSel=' . self::START . ', StopSel=' . self::STOP . ', HighlightAll=true']
			);
			$marked = $result->fetchOne();
			$result->closeCursor();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[StemmedHeadline] ts_headline failed; no stemmed passage',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}

		if (is_string($marked) === false || str_contains($marked, self::START) === false) {
			return null;
		}

		return $marked;
	}//end marked()
}//end class
