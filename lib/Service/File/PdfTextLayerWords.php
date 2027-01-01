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
 * A word's width comes from PdfTextLineWidths. Every word also starts one
 * character to the left of where the layer puts it. A box errs on the large side: a burn that covers a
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
	 * Measures the runs of a line.
	 *
	 * @var PdfTextLineWidths
	 */
	private readonly PdfTextLineWidths $lineWidths;

	/**
	 * Sets up the line measuring.
	 */
	public function __construct() {
		$this->lineWidths = new PdfTextLineWidths();
	}//end __construct()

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
			array_push($words, ...$this->scanPageWords(page: $page, number: ($index + 1)));
		}

		return $words;
	}//end words()

	/**
	 * The words of one page when it is a scan; none for any other page or one that cannot be read.
	 *
	 * @param Page $page   The page.
	 * @param int  $number The 1-based page.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words.
	 */
	private function scanPageWords(Page $page, int $number): array {
		try {
			$size = $this->pageSize(page: $page);
			if ($size === null || (new PdfScanPage())->isScan(page: $page, size: $size) === false) {
				return [];
			}

			return $this->pageWords(rows: $page->getDataTm(), page: ['number' => $number, 'size' => $size]);
		} catch (Throwable) {
			return [];
		}
	}//end scanPageWords()

	/**
	 * The page's width and height in points, from its MediaBox.
	 *
	 * @param Page $page The page.
	 *
	 * @return array{0: float, 1: float, 2: float, 3: float}|null Left, bottom, width and height, or null without a usable box.
	 */
	private function pageSize(Page $page): ?array {
		$box = $this->mediaBox(page: $page);
		if ($box === null) {
			return null;
		}

		[$left, $bottom, $right, $top] = $box;
		$width = ($right - $left);
		$height = ($top - $bottom);
		if ($width <= 0.0 || $height <= 0.0) {
			return null;
		}

		return [$left, $bottom, $width, $height];
	}//end pageSize()

	/**
	 * The page's MediaBox as four floats: left, bottom, right and top.
	 *
	 * @param Page $page The page.
	 *
	 * @return list<float>|null The box, or null when the page has no four-number MediaBox.
	 */
	private function mediaBox(Page $page): ?array {
		$box = ($page->getDetails()['MediaBox'] ?? null);
		if (is_array($box) === false || count($box) !== 4) {
			return null;
		}

		return array_map('floatval', array_values($box));
	}//end mediaBox()

	/**
	 * The words of one page from its text matrices.
	 *
	 * The page carries its 1-based number and its left, bottom, width and height.
	 *
	 * @param array<int, array<int, mixed>>                                           $rows The rows of getDataTm(): matrix, text, font id, font size.
	 * @param array{number: int, size: array{0: float, 1: float, 2: float, 3: float}} $page The page.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words.
	 */
	private function pageWords(array $rows, array $page): array {
		$runs  = $this->runs(rows: $rows);
		$words = [];
		foreach (array_keys($runs) as $index) {
			$words = array_merge($words, $this->runWords(runs: $runs, index: $index, page: $page));
		}

		return $words;
	}//end pageWords()

	/**
	 * The words of one run, each with its box on the page.
	 *
	 * @param list<array{text: string, x: float, y: float, size: float}>              $runs  The page's runs.
	 * @param int                                                                     $index The run.
	 * @param array{number: int, size: array{0: float, 1: float, 2: float, 3: float}} $page  The page.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words, none when the run cannot be placed.
	 */
	private function runWords(array $runs, int $index, array $page): array {
		$width = $this->lineWidths->measurableWidth(runs: $runs, index: $index);
		if ($width <= 0.0) {
			return [];
		}

		// An OCR engine's word box can start at the word's second glyph (Tesseract
		// left a BSN's leading 1 outside its box), so every word also reaches one
		// character to its left.
		$lead  = $this->lineWidths->charWidthOf(runs: $runs, index: $index);
		$parts = $this->split(run: $runs[$index], width: $width);
		$words = array_map(fn (array $part): ?array => $this->boxedWord(part: $part, lead: $lead, page: $page), $parts);

		return array_values(array_filter($words));
	}//end runWords()

	/**
	 * One word of a run with its box widened to the left by the lead, or null when the box has no area.
	 *
	 * @param array{0: string, 1: array<string, float>, 2: float}                     $part The token, its run and its width.
	 * @param float                                                                   $lead The width of one character to reach to the left.
	 * @param array{number: int, size: array{0: float, 1: float, 2: float, 3: float}} $page The page.
	 *
	 * @return array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}|null The word.
	 */
	private function boxedWord(array $part, float $lead, array $page): ?array {
		[$token, $tokenRun, $tokenWidth] = $part;
		$tokenRun['x']    -= $lead;
		$tokenRun['width'] = ($tokenWidth + $lead);
		$box = $this->box(run: $tokenRun, size: $page['size']);
		if ($this->hasArea(box: $box) === false) {
			return null;
		}

		return ['text' => $token, 'page' => $page['number'], 'box' => $box];
	}//end boxedWord()

	/**
	 * Whether a box covers any of the page.
	 *
	 * @param array{x: float, y: float, w: float, h: float} $box The box.
	 *
	 * @return bool True when it has a width and a height.
	 */
	private function hasArea(array $box): bool {
		return ($box['w'] > 0.0 && $box['h'] > 0.0);
	}//end hasArea()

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
			$run = $this->runOf(row: $row);
			if ($run !== null) {
				$runs[] = $run;
			}
		}

		return $runs;
	}//end runs()

	/**
	 * One text run from a getDataTm() row, or null when it has no text or no six-number matrix.
	 *
	 * @param array<int, mixed> $row The row: matrix, text, font id, font size.
	 *
	 * @return array{text: string, x: float, y: float, size: float}|null The run.
	 */
	private function runOf(array $row): ?array {
		$text = trim((string)($row[1] ?? ''));
		$matrix = ($row[0] ?? null);
		if ($text === '' || is_array($matrix) === false || count($matrix) !== 6) {
			return null;
		}

		return [
			'text' => $text,
			'x' => (float)$matrix[4],
			'y' => (float)$matrix[5],
			'size' => (abs((float)($row[3] ?? 0.0)) * $this->verticalScale(matrix: $matrix)),
		];
	}//end runOf()

	/**
	 * The vertical scale of a text matrix, 1.0 when it is zero.
	 *
	 * @param array<int, mixed> $matrix The six-number text matrix.
	 *
	 * @return float The scale.
	 */
	private function verticalScale(array $matrix): float {
		$scaleY = abs((float)$matrix[3]);
		if ($scaleY <= 0.0) {
			return 1.0;
		}

		return $scaleY;
	}//end verticalScale()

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
		$perChar = ($width / (float) $length);
		$out = [];
		foreach ($tokens as [$token, $offset]) {
			$start = ($run['x'] + ((float) $offset * $perChar) - $perChar);
			$out[] = [$token, (['x' => max($run['x'], $start)] + $run), ((float) (strlen($token) + 2) * $perChar)];
		}

		return $out;
	}//end split()

	/**
	 * A run's box as fractions of the page, measured from its top-left corner and kept inside it.
	 *
	 * @param array{x: float, y: float, size: float, width: float} $run  The run, its width in points.
	 * @param array{0: float, 1: float, 2: float, 3: float}         $size Left, bottom, width and height.
	 *
	 * @return array{x: float, y: float, w: float, h: float} The box.
	 */
	private function box(array $run, array $size): array {
		[$left, $bottom, $pageWidth, $pageHeight] = $size;
		$width = $run['width'];
		$start = max(0.0, (($run['x'] - $left) / $pageWidth));
		$end = min(1.0, (($run['x'] + $width - $left) / $pageWidth));
		$top = min(1.0, max(0.0, 1.0 - (($run['y'] + ($run['size'] * self::ASCENT) - $bottom) / $pageHeight)));
		$foot = min(1.0, max(0.0, 1.0 - (($run['y'] - ($run['size'] * self::DESCENT) - $bottom) / $pageHeight)));

		return ['x' => $start, 'y' => $top, 'w' => max(0.0, $end - $start), 'h' => max(0.0, $foot - $top)];
	}//end box()
}//end class
