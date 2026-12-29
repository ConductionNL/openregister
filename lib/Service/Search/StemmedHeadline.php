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
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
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
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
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
	 * The query that marks stemmed matches: configuration, text, configuration, search, options.
	 *
	 * @var string
	 */
	private const HEADLINE_QUERY = 'SELECT ts_headline(CAST(? AS regconfig), ?, plainto_tsquery(CAST(? AS regconfig), ?), ?)';

	/**
	 * The ts_headline options: every match marked between START and STOP.
	 *
	 * @var string
	 */
	private const HEADLINE_OPTIONS = 'StartSel=' . self::START . ', StopSel=' . self::STOP . ', HighlightAll=true';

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
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function marked(string $text, string $search): ?string {
		$configuration = $this->stemmingConfiguration(text: $text, search: $search);
		if ($configuration === null) {
			return null;
		}

		return self::withMatch(
			answer: $this->headline(params: [$configuration, $text, $configuration, $search, self::HEADLINE_OPTIONS])
		);
	}//end marked()

	/**
	 * The ts_headline answer for the given query parameters, or null when the query fails.
	 *
	 * @param array<int, string> $params The configuration, text, configuration, search and options.
	 *
	 * @return mixed The fetched value, or null.
	 */
	private function headline(array $params): mixed {
		try {
			$result = $this->db->executeQuery(self::HEADLINE_QUERY, $params);
			$answer = $result->fetchOne();
			$result->closeCursor();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[StemmedHeadline] ts_headline failed; no stemmed passage',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}

		return $answer;
	}//end headline()

	/**
	 * The saved configuration when it stems and there is a text and a search to mark; null otherwise.
	 *
	 * @param string $text   The text to mark.
	 * @param string $search The search term.
	 *
	 * @return string|null The configuration, or null.
	 */
	private function stemmingConfiguration(string $text, string $search): ?string {
		$configuration = $this->config->active();
		if (in_array($configuration, [null, 'simple'], true) === true) {
			return null;
		}

		if (trim($text) === '' || trim($search) === '') {
			return null;
		}

		return $configuration;
	}//end stemmingConfiguration()

	/**
	 * The ts_headline answer when it marks at least one match; null otherwise.
	 *
	 * @param mixed $answer The fetched value.
	 *
	 * @return string|null The marked text, or null.
	 */
	private static function withMatch(mixed $answer): ?string {
		if (is_string($answer) === false || str_contains($answer, self::START) === false) {
			return null;
		}

		return $answer;
	}//end withMatch()

	/**
	 * The escaped window, at most $maxLength characters, around the first stemmed match; null without one.
	 *
	 * @param string $text      The text, whitespace already collapsed.
	 * @param string $search    The search term.
	 * @param int    $maxLength The longest passage before escaping and marking.
	 *
	 * @return string|null The passage with `<mark>` around each match, or null.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function passage(string $text, string $search, int $maxLength): ?string {
		$marked = $this->marked(text: $text, search: $search);
		if ($marked === null) {
			return null;
		}

		$first = mb_strpos($marked, self::START);
		if ($first === false) {
			return null;
		}

		if (mb_strlen($marked) <= $maxLength) {
			return self::escapeMarked(marked: $marked);
		}

		return self::window(marked: $marked, maxLength: $maxLength);
	}//end passage()

	/**
	 * The escaped window of a marked text longer than $maxLength, around its first match.
	 *
	 * @param string $marked    The marked text, with at least one START.
	 * @param int    $maxLength The longest passage before escaping and marking.
	 *
	 * @return string The window with `<mark>` around each match and an ellipsis where it was cut.
	 */
	private static function window(string $marked, int $maxLength): string {
		$first  = (int) mb_strpos($marked, self::START);
		$length = mb_strlen($marked);

		// Room for an ellipsis on both sides keeps the quoted text within the bound.
		$size  = ($maxLength - 2);
		$start = max(0, min($first - intdiv($size, 3), $length - $size));
		$cut   = self::escapeMarked(marked: self::balanced(window: mb_substr($marked, $start, $size)));

		return self::ellipsisIf(cut: $start > 0) . $cut . self::ellipsisIf(cut: $start + $size < $length);
	}//end window()

	/**
	 * An ellipsis where the window cut the text, nothing where it did not.
	 *
	 * @param bool $cut Whether text was cut off on this side.
	 *
	 * @return string The ellipsis, or ''.
	 */
	private static function ellipsisIf(bool $cut): string {
		if ($cut === true) {
			return '…';
		}

		return '';
	}//end ellipsisIf()

	/**
	 * A window whose cut ends keep every mark closed: an orphan stop gets its start, an open start its stop.
	 *
	 * @param string $window The cut window.
	 *
	 * @return string The window with balanced marks.
	 */
	private static function balanced(string $window): string {
		$stop  = strpos($window, self::STOP);
		$start = strpos($window, self::START);
		if ($stop !== false && ($start === false || $stop < $start)) {
			$window = self::START . $window;
		}

		if (substr_count($window, self::START) > substr_count($window, self::STOP)) {
			$window .= self::STOP;
		}

		return $window;
	}//end balanced()

	/**
	 * Escape a ts_headline answer and turn its match delimiters into `<mark>`.
	 *
	 * @param string $marked The text with START and STOP around each match.
	 *
	 * @return string The escaped passage.
	 */
	private static function escapeMarked(string $marked): string {
		return str_replace(
			[self::START, self::STOP],
			['<mark>', '</mark>'],
			htmlspecialchars($marked, (ENT_QUOTES | ENT_HTML5), 'UTF-8')
		);
	}//end escapeMarked()
}//end class
