<?php

/**
 * Tests of ScanAccessResolver: the caller's organisation scope and row rule for one scan.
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

use OCA\OpenRegister\Db\MagicMapper\MagicAccessPredicateInterface;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\ScanAccess;
use OCA\OpenRegister\Db\MagicMapper\ScanAccessResolver;
use OCA\OpenRegister\Db\MagicMapper\ScanSource;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Pins that the list path's scope is asked for the register and schema, that without the row rule
 * the scope stands as given, and how the row rule refuses, waives or widens the boundary.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanAccessResolverTest extends TestCase {

	/**
	 * Resolve the access to register 3, schema 7 for a caller in organisation `org-a`.
	 *
	 * @param array<string, bool> $boundary The boundary answers, by method name; unset ones are false.
	 * @param bool                $rowRbac  Whether the row rule applies.
	 * @param string|null         $branch   The cross-organisation branch SQL the list ORs in, null when none renders.
	 *
	 * @return ScanAccess
	 */
	private function access(array $boundary, bool $rowRbac = true, ?string $branch = null): ScanAccess {
		$scopes = $this->createMock(OrganisationScopeResolverInterface::class);
		$scopes->expects($this->once())->method('resolveOrganizationScope')->with(false, 3, 7)
			->willReturn(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['org-a']]);

		$tables = $this->createMock(MagicAccessPredicateInterface::class);
		foreach (['organisationBoundaryHasCrossOrganisationBranch', 'organisationBoundaryWaivedByRbac', 'organisationlessRowsAdmittedByRbac'] as $method) {
			$tables->method($method)->willReturn($boundary[$method] ?? false);
		}

		$tables->method('rbacRowPredicateSql')->willReturn("_owner = 'jan'");
		$tables->method('organisationBoundaryCrossOrganisationBranchSql')->willReturn($branch);

		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);

		$resolver = new ScanAccessResolver(tables: $tables, scopes: $scopes);

		return $resolver->access(source: new ScanSource(register: $register, schema: $schema), rowRbac: $rowRbac);
	}

	public function testWithoutTheRowRuleTheListScopeStandsAndNoRuleIsAdded(): void {
		$access = $this->access(boundary: ['organisationBoundaryWaivedByRbac' => true], rowRbac: false);

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['org-a']], $access->organisationScope);
		$this->assertNull($access->rowPredicate);
	}

	public function testUnderTheRowRuleAPlainBoundaryStandsAndTheRuleIsAdded(): void {
		$access = $this->access(boundary: []);

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['org-a']], $access->organisationScope);
		$this->assertSame("_owner = 'jan'", $access->rowPredicate);
	}

	public function testACrossOrganisationBranchThatDoesNotRenderFallsBackToThePlainScope(): void {
		$access = $this->access(boundary: ['organisationBoundaryHasCrossOrganisationBranch' => true]);

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['org-a']], $access->organisationScope);
		$this->assertNull($access->organisationBranch());
		$this->assertSame("_owner = 'jan'", $access->rowPredicate);
	}

	public function testWithoutTheRowRuleTheCrossOrganisationBranchIsStillCarried(): void {
		$access = $this->access(boundary: ['organisationBoundaryHasCrossOrganisationBranch' => true], rowRbac: false, branch: "(\"tenant\" = 'B')");

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['org-a']], $access->organisationScope);
		$this->assertSame("(\"tenant\" = 'B')", $access->organisationBranch());
		$this->assertNull($access->rowPredicate);
	}

	public function testWithoutTheRowRuleABranchThatDoesNotRenderFallsBackToThePlainScope(): void {
		$access = $this->access(boundary: ['organisationBoundaryHasCrossOrganisationBranch' => true], rowRbac: false);

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['org-a']], $access->organisationScope);
		$this->assertNull($access->organisationBranch());
	}

	public function testACrossOrganisationBranchThatRendersKeepsTheListScopeAndCarriesTheBranch(): void {
		$access = $this->access(boundary: ['organisationBoundaryHasCrossOrganisationBranch' => true], branch: "(\"tenant\" = 'B')");

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['org-a']], $access->organisationScope);
		$this->assertSame("(\"tenant\" = 'B')", $access->organisationBranch());
		$this->assertSame("_owner = 'jan'", $access->rowPredicate);
	}

	public function testACrossOrganisationBranchAlsoKeepsTheOrganisationlessRowsACascadeGrantAdmits(): void {
		$access = $this->access(
			boundary: ['organisationBoundaryHasCrossOrganisationBranch' => true, 'organisationlessRowsAdmittedByRbac' => true],
			branch: "(\"tenant\" = 'B')"
		);

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL, 'uuids' => ['org-a']], $access->organisationScope);
		$this->assertSame("(\"tenant\" = 'B')", $access->organisationBranch());
	}

	public function testWithoutACrossOrganisationBranchNoBranchIsCarried(): void {
		$this->assertNull($this->access(boundary: [], branch: "(\"tenant\" = 'B')")->organisationBranch());
	}

	public function testARuleThatWaivesTheBoundaryOpensEveryOrganisation(): void {
		$access = $this->access(boundary: ['organisationBoundaryWaivedByRbac' => true, 'organisationlessRowsAdmittedByRbac' => true]);

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_ALL, 'uuids' => []], $access->organisationScope);
	}

	public function testARegisterCascadeGrantAlsoAdmitsOrganisationlessRows(): void {
		$access = $this->access(boundary: ['organisationlessRowsAdmittedByRbac' => true]);

		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL, 'uuids' => ['org-a']], $access->organisationScope);
	}
}
