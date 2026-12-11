<?php

/**
 * OdtTableBuilderTailTest: text between the terms of a definition list is not a row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Service\Export\Odt\HtmlToOdt;
use OCA\OpenRegister\Service\Export\Odt\OdtTableBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * OdtTableBuilder::definitionTable() with text nodes between the entries.
 */
#[CoversClass(OdtTableBuilder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\Odt\VisibleText::class)]
class OdtTableBuilderTailTest extends TestCase {

	/**
	 * Loose text and comments between dt and dd are skipped; only the entries become rows.
	 *
	 * @return void
	 */
	public function testTextBetweenEntriesIsNotARow(): void {
		$source = new DOMDocument();
		$source->loadHTML('<?xml encoding="UTF-8"><body><dl> stray <!-- note --><dt>Status</dt> <dd>Open</dd></dl></body>', LIBXML_NOERROR | LIBXML_NOWARNING);
		$list = $source->getElementsByTagName('dl')->item(0);

		$content = new DOMDocument();
		$content->appendChild((new OdtTableBuilder(content: $content, html: $list))->definitionTable());
		$xpath = new DOMXPath($content);
		$xpath->registerNamespace('table', HtmlToOdt::NS_TABLE);

		$rows = [];
		foreach ($xpath->query('/table:table/table:table-row') as $row) {
			$cells = [];
			foreach ($xpath->query('table:table-cell', $row) as $cell) {
				$cells[] = $cell->textContent;
			}

			$rows[] = $cells;
		}

		$this->assertSame([['Status', 'Open']], $rows);
	}//end testTextBetweenEntriesIsNotARow()
}//end class
