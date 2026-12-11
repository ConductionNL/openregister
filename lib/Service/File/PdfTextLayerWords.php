<?php

/**
 * The words of a scanned PDF's text layer, placed on the page image they describe.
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

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Reads the words of an OCR text layer (Tesseract, OCRmyPDF and the like) with their boxes.
 *
 * Only a page that is a scan is read: it holds exactly one image, drawn over the
 * whole page. There a word's place on the page is its place on the image the
 * burn replaces, so the boxes are fractions of the page, like provided OCR words.
 * Any other page is left out, so a born-digital page never gets a box and is
 * never sent to the burn.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 *
 * A word's width is the distance to the next word on its line. The last word of
 * a line has no next word, so it takes the line's widest character width per
 * character, plus a margin. Every word also starts one character to the left of
 * where the layer puts it. A box errs on the large side: a burn that covers a
 * little white is safe, one that misses a character is not.
 */
class PdfTextLayerWords {

	/**
	 * The share of the font size a box reaches above the baseline.
	 */
	private const ASCENT = 1.0;

	/**
	 * The share of the font size a box reaches below the baseline.
	 */
	private const DESCENT = 0.35;

	/**
	 * The margin added to the estimated width of a line's last word.
	 */
	private const LAST_WORD_MARGIN = 1.25;

	/**
	 * The character width, as a share of the font size, when a line has nothing to measure it by.
	 */
	private const FALLBACK_CHAR_WIDTH = 0.7;

	/**
	 * The words of every scanned page.
	 *
	 * @param string $bytes The PDF.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words, in text order.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
	 */
	public function words(string $bytes): array {
		try {
			$config = new Config();
			$config->setDataTmFontInfoHasToBeIncluded(true);
			$pages = (new Parser([], $config))->parseContent($bytes)->getPages();
		} catch (Throwable) {
			return [];
		}

		$words = [];
		foreach (array_values($pages) as $index => $page) {
			try {
				$size = $this->pageSize(page: $page);
				if ($size === null || (new PdfScanPage())->isScan(page: $page, size: $size) === false) {
					continue;
				}

				$pageWords = $this->pageWords(rows: $page->getDataTm(), page: ($index + 1), size: $size);
			} catch (Throwable) {
				continue;
			}

			array_push($words, ...$pageWords);
		}

		return $words;
	}//end words()

	/**
	 * The page's width and height in points, from its MediaBox.
	 *
	 * @param Page $page The page.
	 *
	 * @return array{0: float, 1: float, 2: float, 3: float}|null Left, bottom, width and height, or null without a usable box.
	 */
	private function pageSize(Page $page): ?array {
		$box = ($page->getDetails()['MediaBox'] ?? null);
		if (is_array($box) === false || count($box) !== 4) {
			return null;
		}

		[$left, $bottom, $right, $top] = array_map('floatval', array_values($box));
		$width = ($right - $left);
		$height = ($top - $bottom);
		if ($width <= 0.0 || $height <= 0.0) {
			return null;
		}

		return [$left, $bottom, $width, $height];
	}//end pageSize()

	/**
	 * The words of one page from its text matrices.
	 *
	 * @param array<int, array<int, mixed>>               $rows The rows of getDataTm(): matrix, text, font id, font size.
	 * @param int                                         $page The 1-based page.
	 * @param array{0: float, 1: float, 2: float, 3: float} $size Left, bottom, width and height.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words.
	 */
	private function pageWords(array $rows, int $page, array $size): array {
		$runs = $this->runs(rows: $rows);
		$words = [];
		foreach ($runs as $index => $run) {
			$width = $this->widthOf(runs: $runs, index: $index);
			if ($run['size'] <= 0.0 || $width <= 0.0) {
				continue;
			}

			// An OCR engine's word box can start at the word's second glyph (Tesseract
			// left a BSN's leading 1 outside its box), so every word also reaches one
			// character to its left.
			$lead = $this->charWidthOf(runs: $runs, index: $index);
			foreach ($this->split(run: $run, width: $width) as [$token, $tokenRun, $tokenWidth]) {
				$tokenRun['x'] -= $lead;
				$box = $this->box(run: $tokenRun, width: ($tokenWidth + $lead), size: $size);
				if ($box['w'] > 0.0 && $box['h'] > 0.0) {
					$words[] = ['text' => $token, 'page' => $page, 'box' => $box];
				}
			}
		}

		return $words;
	}//end pageWords()

	/**
	 * The text runs of a page: text, origin and font size in points.
	 *
	 * @param array<int, array<int, mixed>> $rows The rows of getDataTm(): matrix, text, font id, font size.
	 *
	 * @return list<array{text: string, x: float, y: float, size: float}> The runs.
	 */
	private function runs(array $rows): array {
		$runs = [];
		foreach ($rows as $row) {
			$text = trim((string)($row[1] ?? ''));
			$matrix = ($row[0] ?? null);
			if ($text === '' || is_array($matrix) === false || count($matrix) !== 6) {
				continue;
			}

			$scaleY = abs((float)$matrix[3]);
			if ($scaleY <= 0.0) {
				$scaleY = 1.0;
			}

			$runs[] = [
				'text' => $text,
				'x' => (float)$matrix[4],
				'y' => (float)$matrix[5],
				'size' => (abs((float)($row[3] ?? 0.0)) * $scaleY),
			];
		}

		return $runs;
	}//end runs()

	/**
	 * The words of a run, each with its own start and width.
	 *
	 * An OCR layer usually writes one word per run; one that writes a whole line
	 * is split at its spaces, each word placed by its characters' share of the run
	 * and widened by one character on both sides.
	 *
	 * @param array{text: string, x: float, y: float, size: float} $run   The run.
	 * @param float                                                $width Its width in points.
	 *
	 * @return list<array{0: string, 1: array{text: string, x: float, y: float, size: float}, 2: float}> Word, its run and its width.
	 */
	private function split(array $run, float $width): array {
		$tokens = preg_split('/\s+/u', $run['text'], -1, (PREG_SPLIT_NO_EMPTY | PREG_SPLIT_OFFSET_CAPTURE));
		if ($tokens === false || count($tokens) <= 1) {
			return [[$run['text'], $run, $width]];
		}

		$length = max(1, strlen($run['text']));
		$perChar = ($width / $length);
		$out = [];
		foreach ($tokens as [$token, $offset]) {
			$start = ($run['x'] + ($offset * $perChar) - $perChar);
			$out[] = [$token, (['x' => max($run['x'], $start)] + $run), ((strlen($token) + 2) * $perChar)];
		}

		return $out;
	}//end split()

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

		return (mb_strlen($run['text']) * $this->charWidthOf(runs: $runs, index: $index) * self::LAST_WORD_MARGIN);
	}//end widthOf()

	/**
	 * The widest measured character width on a run's line, at least the fallback share of its font size.
	 *
	 * @param list<array{text: string, x: float, y: float, size: float}> $runs  The page's runs.
	 * @param int                                                        $index The run.
	 *
	 * @return float The character width in points.
	 */
	private function charWidthOf(array $runs, int $index): float {
		$run = $runs[$index];
		$perChar = ($run['size'] * self::FALLBACK_CHAR_WIDTH);
		foreach ($runs as $other => $candidate) {
			$following = ($runs[($other + 1)] ?? null);
			if ($following === null || $this->sameLine(one: $run, other: $candidate) === false
				|| $this->sameLine(one: $candidate, other: $following) === false || $following['x'] <= $candidate['x']
			) {
				continue;
			}

			// The measured width covers the word and the space after it.
			$perChar = max($perChar, (($following['x'] - $candidate['x']) / (mb_strlen($candidate['text']) + 1)));
		}

		return $perChar;
	}//end charWidthOf()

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

	/**
	 * A run's box as fractions of the page, measured from its top-left corner and kept inside it.
	 *
	 * @param array{x: float, y: float, size: float}      $run   The run.
	 * @param float                                       $width Its width in points.
	 * @param array{0: float, 1: float, 2: float, 3: float} $size  Left, bottom, width and height.
	 *
	 * @return array{x: float, y: float, w: float, h: float} The box.
	 */
	private function box(array $run, float $width, array $size): array {
		[$left, $bottom, $pageWidth, $pageHeight] = $size;
		$start = max(0.0, (($run['x'] - $left) / $pageWidth));
		$end = min(1.0, (($run['x'] + $width - $left) / $pageWidth));
		$top = min(1.0, max(0.0, 1.0 - (($run['y'] + ($run['size'] * self::ASCENT) - $bottom) / $pageHeight)));
		$foot = min(1.0, max(0.0, 1.0 - (($run['y'] - ($run['size'] * self::DESCENT) - $bottom) / $pageHeight)));

		return ['x' => $start, 'y' => $top, 'w' => max(0.0, $end - $start), 'h' => max(0.0, $foot - $top)];
	}//end box()
}//end class
