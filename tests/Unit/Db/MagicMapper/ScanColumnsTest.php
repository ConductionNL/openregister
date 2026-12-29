<?php

/**
 * Tests of ScanColumns: a scan selects only the property columns its caller may read.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumnHealer;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanColumns;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Db\Schema;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * A `zaak` table with a public `omschrijving` and a `bsn` only some callers may read.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanColumnsTest extends TestCase {

	private const COLUMNS = ['_id', '_organisation', 'omschrijving', 'bsn'];

	/**
	 * Scan columns over the zaak table, where only the named properties are readable.
	 *
	 * @param array<int, string> $readable The readable properties.
	 * @param array<int, string> $columns  The table's columns.
	 *
	 * @return ScanColumns
	 */
	private static function columns(array $readable, array $columns = self::COLUMNS): ScanColumns {
		return new ScanColumns(
			tableColumns: static fn (string $table): array => $columns,
			mayRead: static fn (Schema $schema, string $property): bool => in_array($property, $readable, true)
		);
	}

	/**
	 * The zaak schema and table.
	 *
	 * @param string $platform The platform.
	 *
	 * @return ScanSubject
	 */
	private static function subject(string $platform = 'sqlite'): ScanSubject {
		return new ScanSubject(schema: ReadableScanColumns::schema('omschrijving', 'bsn'), table: new ScanTable(name: 'zaak', platform: $platform));
	}

	public function testMetadataAndReadablePropertiesAreSelected(): void {
		$select = self::columns(readable: ['omschrijving', 'bsn'])->selectList(subject: self::subject());

		$this->assertSame('"_id", "_organisation", "omschrijving", "bsn"', $select);
	}

	public function testAnUnreadablePropertyIsNullUnderItsOwnName(): void {
		$select = self::columns(readable: ['omschrijving'])->selectList(subject: self::subject());

		$this->assertSame('"_id", "_organisation", "omschrijving", NULL AS "bsn"', $select);
	}

	public function testMetadataColumnsDoNotAskTheReadRule(): void {
		$select = self::columns(readable: [])->selectList(subject: self::subject(platform: 'mysql'));

		$this->assertSame('`_id`, `_organisation`, NULL AS `omschrijving`, NULL AS `bsn`', $select);
	}

	public function testAColumnThatHoldsNoPropertyIsWithheld(): void {
		$select = self::columns(readable: ['omschrijving', 'bsn', 'oud'], columns: ['_id', 'oud'])->selectList(subject: self::subject());

		$this->assertSame('"_id", NULL AS "oud"', $select);
	}

	public function testACamelCasePropertyMatchesItsSnakeCaseColumn(): void {
		$columns = self::columns(readable: ['publicatieDatum'], columns: ['publicatie_datum']);
		$subject = new ScanSubject(schema: ReadableScanColumns::schema('publicatieDatum'), table: new ScanTable(name: 'besluit', platform: 'postgres'));

		$this->assertSame('"publicatie_datum"', $columns->selectList(subject: $subject));
	}

	public function testAPropertyOnAnUnderscoreColumnStillNeedsItsReadRule(): void {
		$columns = self::columns(readable: [], columns: ['_id', '_geheim']);
		$subject = new ScanSubject(schema: ReadableScanColumns::schema('_geheim'), table: new ScanTable(name: 'zaak', platform: 'sqlite'));

		$this->assertSame('"_id", NULL AS "_geheim"', $columns->selectList(subject: $subject));
	}

	public function testTwoPropertiesOnOneColumnShowItOnlyWhenBothAreReadable(): void {
		$columns = self::columns(readable: ['bsn_nummer'], columns: ['bsn_nummer']);
		$subject = new ScanSubject(schema: ReadableScanColumns::schema('bsnNummer', 'bsn_nummer'), table: new ScanTable(name: 'zaak', platform: 'sqlite'));

		$this->assertSame('NULL AS "bsn_nummer"', $columns->selectList(subject: $subject));
	}

	public function testAColumnNameThatCannotBeQuotedSafelyIsLeftOut(): void {
		$select = self::columns(readable: ['bsn'], columns: ['_id', 'x" FROM y --', 'bsn'])->selectList(subject: self::subject());

		$this->assertSame('"_id", "bsn"', $select);
	}

	public function testATableWithoutColumnsHasNoSelectList(): void {
		$this->assertNull(self::columns(readable: [], columns: [])->selectList(subject: self::subject()));
	}

	public function testTheCompilerCompilesNothingForATableWithoutColumns(): void {
		$this->assertNull($this->compile(columns: self::columns(readable: [], columns: [])));
	}

	public function testAWithheldValueNeverLeavesTheScan(): void {
		$compiled = $this->compile(columns: self::columns(readable: ['omschrijving']));
		$this->assertNotNull($compiled);

		$pdo = new PDO('sqlite::memory:');
		$pdo->exec(
			'CREATE TABLE zaak (_id TEXT, _organisation TEXT, _deleted TEXT, _archived TEXT, _status TEXT, _owner TEXT, omschrijving TEXT, bsn TEXT)'
		);
		$pdo->exec("INSERT INTO zaak VALUES ('z1', 'A', NULL, NULL, NULL, 'jan', 'Bouwvergunning', '123456782')");
		$statement = $pdo->prepare('SELECT s.* FROM '.str_replace('*PREFIX*', '', $compiled->sql));
		$statement->execute($compiled->bindings);

		$expected = [['_id' => 'z1', '_organisation' => 'A', 'omschrijving' => 'Bouwvergunning', 'bsn' => null]];
		$this->assertSame($expected, $statement->fetchAll(PDO::FETCH_ASSOC));
	}

	/**
	 * Compile a zaak scan for `jan` of tenant A with these columns.
	 *
	 * @param ScanColumns $columns The scan columns.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\CompiledScan|null
	 */
	private function compile(ScanColumns $columns): ?\OCA\OpenRegister\Db\MagicMapper\CompiledScan {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$compiler = new ScanCompiler(rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')), columns: $columns);
		$access   = new ScanAccess(organisationScope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']]);
		$scan     = new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 's');

		return $compiler->compile(scan: $scan, resolved: new ResolvedScan(subject: self::subject(), access: $access));
	}
}
