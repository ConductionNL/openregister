<?php

/**
 * BaseFieldTypeTables reads the json file of the source it is asked for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use JsonException;
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\BaseFieldTypeTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaseFieldTypeTables::class)]
final class BaseFieldTypeTablesTest extends TestCase {

	/**
	 * A source's file gives its computed list and its type map.
	 *
	 * @return void
	 */
	public function testTheTablesOfASourceComeFromItsOwnFile(): void {
		$tables = (new BaseFieldTypeTables())->of(source: 'baserow');

		$this->assertSame(['computed', 'types'], array_keys($tables));
		$this->assertContains('formula', $tables['computed']);
		$this->assertSame(BaseColumn::TYPE_FILE, $tables['types']['file']);
	}//end testTheTablesOfASourceComeFromItsOwnFile()

	/**
	 * Two sources do not share tables.
	 *
	 * @return void
	 */
	public function testTwoSourcesKeepTheirOwnTables(): void {
		$tables  = new BaseFieldTypeTables();
		$baserow = $tables->of(source: 'baserow');
		$nocodb  = $tables->of(source: 'nocodb');

		$this->assertContains('long_text', array_keys($baserow['types']));
		$this->assertNotContains('long_text', array_keys($nocodb['types']));
		$this->assertContains('LongText', array_keys($nocodb['types']));
	}//end testTwoSourcesKeepTheirOwnTables()

	/**
	 * A source without a file is an error, never an empty table.
	 *
	 * @return void
	 */
	public function testASourceWithoutAFileIsRefused(): void {
		$this->expectException(JsonException::class);

		@(new BaseFieldTypeTables())->of(source: 'no-such-source');
	}//end testASourceWithoutAFileIsRefused()
}//end class
