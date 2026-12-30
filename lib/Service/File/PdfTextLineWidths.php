<?php

/**
 * The widths of the text runs on a line of a scanned PDF's text layer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * Measures how wide a text run is, from the runs around it on its line.
 *
 * A run's width is the distance to the next run on its line. The last run of a
 * line has no next run, so it takes the line's widest character width per
 * character, plus a margin. A width errs on the large side: a burn that covers a
 * little white is safe, one that misses a character is not.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 */
class PdfTextLineWidths {

	/**
	 * The margin added to the estimated width of a line's last word.
	 */
	private const LAST_WORD_MARGIN = 1.25;

	/**
	 * The character width, as a share of the font size, when a line has nothing to measure it by.
	 */
	private const FALLBACK_CHAR_WIDTH = 0.7;

	/**
	 * A run's width, or 0.0 when the run has no font size to measure it by.
	 *
	 * @param list<array{text: string, x: float, y: float, size: float}> $runs  The page's runs.
	 * @param int                                                        $index The run.
	 *
	 * @return float The width in points; 0.0 or less when the run cannot be placed.
	 */
	public function measurableWidth(array $runs, int $index): float {
		if ($runs[$index]['size'] <= 0.0) {
			return 0.0;
		}

		return $this->widthOf(runs: $runs, index: $index);
	}//end measurableWidth()

	/**
	 * The widest measured character width on a run's line, at least the fallback share of its font size.
	 *
	 * @param list<array{text: string, x: float, y: float, size: float}> $runs  The page's runs.
	 * @param int                                                        $index The run.
	 *
	 * @return float The character width in points.
	 */
	public function charWidthOf(array $runs, int $index): float {
		$run = $runs[$index];
		$perChar = ($run['size'] * self::FALLBACK_CHAR_WIDTH);
		foreach ($runs as $other => $candidate) {
			$following = ($runs[($other + 1)] ?? null);
			if ($this->sameLine(one: $run, other: $candidate) === false
				|| $this->spacedOnLine(candidate: $candidate, following: $following) === false
			) {
				continue;
			}

			// The measured width covers the word and the space after it.
			$perChar = max($perChar, (($following['x'] - $candidate['x']) / (float) (mb_strlen($candidate['text']) + 1)));
		}

		return $perChar;
	}//end charWidthOf()

	/**
	 * A run's width: to the next run on its line, else estimated from the line.
	 *
	 * @param list<array{text: string, x: float, y: float, size: float}> $runs  The page's runs.
	 * @param int                                                        $index The run.
	 *
	 * @return float The width in points.
	 */
	private function widthOf(array $runs, int $index): float {
		$run = $runs[$index];
		$next = ($runs[($index + 1)] ?? null);
		if ($next !== null && $this->sameLine(one: $run, other: $next) === true && $next['x'] > $run['x']) {
			return ($next['x'] - $run['x']);
		}

		return ((float) mb_strlen($run['text']) * $this->charWidthOf(runs: $runs, index: $index) * self::LAST_WORD_MARGIN);
	}//end widthOf()

	/**
	 * Whether a run is followed, further right on its own line, by another run.
	 *
	 * @param array{text: string, x: float, y: float, size: float}      $candidate The run.
	 * @param array{text: string, x: float, y: float, size: float}|null $following The run after it, if any.
	 *
	 * @return bool True when the gap between them measures the run's width.
	 */
	private function spacedOnLine(array $candidate, ?array $following): bool {
		return ($following !== null && $this->sameLine(one: $candidate, other: $following) === true
			&& $following['x'] > $candidate['x']);
	}//end spacedOnLine()

	/**
	 * Whether two runs sit on one line.
	 *
	 * @param array{y: float, size: float} $one   A run.
	 * @param array{y: float, size: float} $other Another run.
	 *
	 * @return bool True on one baseline.
	 */
	private function sameLine(array $one, array $other): bool {
		return abs($one['y'] - $other['y']) <= (0.25 * max($one['size'], $other['size'], 1.0));
	}//end sameLine()
}//end class
