<?php

/**
 * Tests of ScanCompiler: a plan scan as a derived table, run on SQLite.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\ResolvedScan;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanCompiler;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Compiles scans for `jan` of tenant A and runs them against a real SQLite table holding
 * rows of tenants A and B, deleted and archived rows, and drafts of `jan` and of someone else.
 *
 * Scenario "Other tenant's objects are absent" of the story, at the level of one scan.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanCompilerTest extends TestCase {

	/**
	 * A scan of `ex:Zaak` under an alias.
	 *
	 * @param string $alias The alias.
	 *
	 * @return Scan
	 */
	private static function scan(string $alias = 's'): Scan {
		return new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: $alias);
	}

	/**
	 * Compile a scan for `jan` with an organisation scope and an optional row rule.
	 *
	 * @param array{mode: string, uuids: array<int, string>} $scope The organisation scope.
	 * @param string|null                                    $rule  The row rule.
	 * @param string|null                                    $branch The cross-organisation branch the list ORs into the boundary.
	 *
	 * @return \OCA\OpenRegister\Db\MagicMapper\CompiledScan|null
	 */
	private function compile(array $scope, ?string $rule = null, ?string $branch = null): ?\OCA\OpenRegister\Db\MagicMapper\CompiledScan {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$compiler = new ScanCompiler(
			rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'jan')),
			columns: ReadableScanColumns::of(['id', '_organisation', '_deleted', '_archived', '_status', '_owner'])
		);
		$subject  = new ScanSubject(schema: ReadableScanColumns::schema('id'), table: new ScanTable(name: 'zaak_table', platform: 'sqlite'));

		$access   = new ScanAccess(organisationScope: $scope, rowPredicate: $rule);
		if ($branch !== null) {
			$access = $access->withBranch(branch: $branch);
		}


		return $compiler->compile(scan: self::scan(), resolved: new ResolvedScan(subject: $subject, access: $access));
	}

	/**
	 * The `id`s the compiled scan returns from a table of tenants A and B.
	 *
	 * @param \OCA\OpenRegister\Db\MagicMapper\CompiledScan $compiled The compiled scan.
	 *
	 * @return array<int, string>
	 */
	private static function rowsOf(\OCA\OpenRegister\Db\MagicMapper\CompiledScan $compiled): array {
		$pdo = new PDO('sqlite::memory:');
		$pdo->exec('CREATE TABLE zaak_table (id TEXT, _organisation TEXT, _deleted TEXT, _archived TEXT, _status TEXT, _owner TEXT)');
		$rows = [
			['a1', 'A', null, null, null, 'piet'], ['a2', 'A', 'null', '', 'published', 'piet'], ['b1', 'B', null, null, null, 'piet'],
			['a-deleted', 'A', '{"at":"2026"}', null, null, 'piet'], ['a-archived', 'A', null, '{"at":"2026"}', null, 'piet'],
			['a-draft-jan', 'A', null, null, 'draft', 'jan'], ['a-draft-piet', 'A', null, null, 'draft', 'piet'], ['none', null, null, null, null, 'piet'],
		];
		$insert = $pdo->prepare('INSERT INTO zaak_table VALUES (?, ?, ?, ?, ?, ?)');
		foreach ($rows as $row) {
			$insert->execute($row);
		}

		$statement = $pdo->prepare('SELECT s.id FROM '.str_replace('*PREFIX*', '', $compiled->sql).' ORDER BY s.id');
		$statement->execute($compiled->bindings);

		return $statement->fetchAll(PDO::FETCH_COLUMN);
	}

	public function testJanOfTenantASeesOnlyTenantAsLiveObjectsAndHisOwnDraft(): void {
		$ids = self::rowsOf($this->compile(scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']]));

		$this->assertSame(['a-draft-jan', 'a1', 'a2'], $ids);
	}

	public function testACrossOrganisationBranchAdmitsTenantBsObjectsTheListShowsJan(): void {
		$ids = self::rowsOf(
			$this->compile(scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']], branch: "(_organisation = 'B')")
		);

		$this->assertSame(['a-draft-jan', 'a1', 'a2', 'b1'], $ids);
	}

	public function testACrossOrganisationBranchStillHidesDeletedAndArchivedRows(): void {
		$ids = self::rowsOf(
			$this->compile(scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']], branch: "(_organisation IS NOT NULL)")
		);

		$this->assertNotContains('a-deleted', $ids);
		$this->assertNotContains('a-archived', $ids);
		$this->assertNotContains('none', $ids);
	}

	public function testTheRowRuleNarrowsInsideTheScan(): void {
		$ids = self::rowsOf($this->compile(scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL, 'uuids' => ['A']], rule: "id <> 'a2'"));

		$this->assertSame(['a-draft-jan', 'a1', 'none'], $ids);
	}

	public function testADenyAllScopeReturnsNothing(): void {
		$this->assertSame([], self::rowsOf($this->compile(scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_NONE, 'uuids' => []])));
	}

	public function testTheSqlIsADerivedTableUnderTheQuotedAlias(): void {
		$compiled = $this->compile(scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']]);

		$columns = '"id", "_organisation", "_deleted", "_archived", "_status", "_owner"';
		$this->assertStringStartsWith('(SELECT '.$columns.' FROM "*PREFIX*zaak_table" WHERE (_deleted IS NULL', $compiled->sql);
		$this->assertStringEndsWith(' AND "_organisation" IN (?)) AS "s"', $compiled->sql);
		$this->assertSame(['jan', 'A'], $compiled->bindings);
	}

	public function testAScopeSqlCannotExpressCompilesToNothing(): void {
		$this->assertNull($this->compile(scope: ['mode' => 'cross-organisation-branch', 'uuids' => []]));
	}

	public function testAnAliasThatIsNotAPlainIdentifierIsRefused(): void {
		$healer   = $this->createMock(MagicMetadataColumnHealer::class);
		$compiler = new ScanCompiler(
			rules: new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: null)),
			columns: ReadableScanColumns::of(['id', '_organisation', '_deleted', '_archived', '_status', '_owner'])
		);
		$subject  = new ScanSubject(schema: ReadableScanColumns::schema('id'), table: new ScanTable(name: 'zaak_table', platform: 'sqlite'));

		$this->expectException(InvalidPlan::class);
		$compiler->compile(
			scan: self::scan(alias: 's" OR 1=1 --'),
			resolved: new ResolvedScan(subject: $subject, access: new ScanAccess(organisationScope: ['mode' => 'all', 'uuids' => []]))
		);
	}
}
