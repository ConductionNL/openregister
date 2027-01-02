<?php

/**
 * The column SQL a magic-table structure sync writes with: it keeps the
 * dialect and both JSON-as-text switches of the sync. Also the macro-action
 * refusals of an object-action declaration.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePlatform;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use OCA\OpenRegister\Service\Flow\MacroActionBinding;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * TableStructureSync::columnSql and ObjectActionDeclarations::macroRefusals.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\TableStructureSync::class)]
#[CoversClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\MacroActionBinding::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class TableStructureColumnSqlTest extends TestCase {

	private static function sync(bool $isPostgres, bool $jsonAsText=false, bool $orderedJsonAsText=false): TableStructureSync {
		return new TableStructureSync('or_r1_s2', 'oc_or_r1_s2', new MagicColumnDrift([], []), new MagicTablePlatform($isPostgres, $jsonAsText, $orderedJsonAsText));
	}//end sync()

	public function testTheColumnSqlQuotesForTheSyncsDialect(): void {
		$this->assertSame('"naam"', self::sync(true)->columnSql()->quote('naam'));
		$this->assertSame('`naam`', self::sync(false)->columnSql()->quote('naam'));
	}//end testTheColumnSqlQuotesForTheSyncsDialect()

	public function testTheColumnSqlStoresJsonAsJsonUnlessTheSyncSaysText(): void {
		$this->assertSame('JSONB', self::sync(true)->columnSql()->type('json', []));
		$this->assertSame('JSON', self::sync(false)->columnSql()->type('json', []));
		$this->assertStringStartsWith('MEDIUMTEXT', self::sync(false, true)->columnSql()->type('json', []));
	}//end testTheColumnSqlStoresJsonAsJsonUnlessTheSyncSaysText()

	public function testTheColumnSqlStoresOrderedJsonAsTextOnlyWhenTheSyncSaysSo(): void {
		$this->assertSame('JSON', self::sync(false)->columnSql()->type('json_ordered', []));
		$this->assertStringStartsWith('MEDIUMTEXT', self::sync(false, false, true)->columnSql()->type('json_ordered', []));
		$this->assertSame('JSON', self::sync(false, false, true)->columnSql()->type('json', []));
	}//end testTheColumnSqlStoresOrderedJsonAsTextOnlyWhenTheSyncSaysSo()

	public function testTheSyncQuotesItsFullTableName(): void {
		$this->assertSame('"oc_or_r1_s2"', self::sync(true)->tableNameQuoted);
		$this->assertSame('`oc_or_r1_s2`', self::sync(false)->tableNameQuoted);
	}//end testTheSyncQuotesItsFullTableName()

	public function testTheMacroRefusalsAreTheBindingsRefusals(): void {
		$refused = [MacroActionBinding::ACTION_BLOCK => ['sluiten' => ['macro' => 'yes', 'flow' => '']]];

		$this->assertSame(
			['Action "sluiten": "macro" must be true or false.', 'Action "sluiten": "flow" must name a flow.'],
			ObjectActionDeclarations::macroRefusals($refused)
		);
		foreach ([[], [MacroActionBinding::ACTION_BLOCK => 'sluiten'], $refused] as $configuration) {
			$this->assertSame(MacroActionBinding::refusals(configuration: $configuration), ObjectActionDeclarations::macroRefusals($configuration));
		}
	}//end testTheMacroRefusalsAreTheBindingsRefusals()
}//end class
