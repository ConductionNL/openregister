<?php

/**
 * Tests of ScanRules: every predicate one scan applies, in order.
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
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanPredicate;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Pins the order (lifecycle, lenses, organisation, row rule), the owner and organisation
 * bindings, the refusal of an organisation mode SQL cannot express, and the platform quoting.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanRulesTest extends TestCase {

	/**
	 * The predicates of a scan of a plain schema for the caller `alice`.
	 *
	 * @param ScanAccess $access   The caller's access.
	 * @param string     $platform The platform.
	 *
	 * @return array<int, ScanPredicate>|null
	 */
	private function predicates(ScanAccess $access, string $platform = 'postgres'): ?array {
		$healer = $this->createMock(MagicMetadataColumnHealer::class);
		$healer->method('missingFor')->willReturn([]);
		$rules = new ScanRules(lenses: new ScanListLenses(healer: $healer, owner: 'alice'));

		return $rules->predicates(
			subject: new ScanSubject(schema: new Schema(), table: new ScanTable(name: 'register_1_schema_2', platform: $platform)),
			access: $access
		);
	}

	/**
	 * The SQL of each predicate.
	 *
	 * @param array<int, ScanPredicate> $predicates The predicates.
	 *
	 * @return array<int, string>
	 */
	private static function sql(array $predicates): array {
		return array_map(static fn (ScanPredicate $predicate): string => $predicate->sql, $predicates);
	}

	/**
	 * An organisation scope.
	 *
	 * @param string             $mode  The scope mode.
	 * @param array<int, string> $uuids The organisations it lists.
	 *
	 * @return array{mode: string, uuids: array<int, string>}
	 */
	private static function scope(string $mode, array $uuids = []): array {
		return ['mode' => $mode, 'uuids' => $uuids];
	}

	public function testAnUnboundedCallerGetsTheLifecycleDefaultsAndTheDraftLens(): void {
		$predicates = $this->predicates(access: new ScanAccess(organisationScope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_ALL)));

		$this->assertCount(3, $predicates);
		$this->assertStringStartsWith('(_deleted IS NULL', $predicates[0]->sql);
		$this->assertStringStartsWith('(_archived IS NULL', $predicates[1]->sql);
		$this->assertStringEndsWith(' OR _owner = ?)', $predicates[2]->sql);
		$this->assertSame(['alice'], $predicates[2]->bindings);
	}

	public function testTheOrganisationBoundaryAndTheRowRuleComeLastWithTheirBindings(): void {
		$predicates = $this->predicates(
			access: new ScanAccess(
				organisationScope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_IN, uuids: ['org-a']),
				rowPredicate: "_owner = 'alice'"
			),
		);

		$this->assertSame(['"_organisation" IN (?)', "_owner = 'alice'"], array_slice(self::sql($predicates), -2));
		$this->assertSame(['org-a'], $predicates[3]->bindings);
		$this->assertSame([], $predicates[4]->bindings);
	}

	public function testADenyAllScopeIsKept(): void {
		$predicates = $this->predicates(access: new ScanAccess(organisationScope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_NONE)));

		$this->assertSame('1 = 0', $predicates[3]->sql);
	}

	public function testAScopeSqlCannotExpressRefusesTheScan(): void {
		$this->assertNull($this->predicates(access: new ScanAccess(organisationScope: self::scope(mode: 'cross-organisation-branch'))));
	}

	public function testACrossOrganisationBranchIsOredIntoTheBoundaryAsTheListDoes(): void {
		$predicates = $this->predicates(
			access: new ScanAccess(
				organisationScope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_IN, uuids: ['org-a']),
				rowPredicate: "_owner = 'jan'",
				organisationBranch: "(\"tenant\" = 'B')"
			),
		);

		$this->assertSame(['("_organisation" IN (?) OR ("tenant" = \'B\'))', "_owner = 'jan'"], array_slice(self::sql($predicates), -2));
		$this->assertSame(['org-a'], $predicates[3]->bindings);
	}

	public function testACrossOrganisationBranchWidensNothingWhereNoBoundaryApplies(): void {
		$predicates = $this->predicates(
			access: new ScanAccess(
				organisationScope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_ALL),
				organisationBranch: "(\"tenant\" = 'B')"
			),
		);

		$this->assertCount(3, $predicates);
		$this->assertStringNotContainsString('tenant', implode(' ', self::sql($predicates)));
	}

	public function testMysqlQuotesTheOrganisationColumnWithBackticksAndUsesTextDefaults(): void {
		$predicates = $this->predicates(
			access: new ScanAccess(organisationScope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_NULL_ONLY)),
			platform: 'mysql'
		);

		$this->assertSame('`_organisation` IS NULL', $predicates[3]->sql);
		$this->assertStringNotContainsString('jsonb', $predicates[0]->sql);
	}
}
