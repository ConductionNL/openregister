<?php

/**
 * Tests of the shared scan predicates: the organisation boundary and the lifecycle defaults.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\ScanLifecyclePredicate;
use OCA\OpenRegister\Db\MagicMapper\ScanOrganisationPredicate;
use PHPUnit\Framework\TestCase;

/**
 * The organisation boundary and lifecycle defaults every scan applies.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanPredicatesTest extends TestCase {

	private const COLUMN = '"_organisation"';

	/**
	 * A scope with no organisations listed.
	 *
	 * @param string $mode The scope mode
	 *
	 * @return array{mode: string, uuids: array<int, string>}
	 */
	private static function scope(string $mode): array {
		return ['mode' => $mode, 'uuids' => []];
	}

	/**
	 * Every organisation renders without a boundary.
	 *
	 * @return void
	 */
	public function testScopeAllAppliesNoBoundary(): void {
		$predicate = ScanOrganisationPredicate::forScope(scope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_ALL), column: self::COLUMN);

		$this->assertNotNull($predicate);
		$this->assertSame('', $predicate->sql);
		$this->assertSame([], $predicate->bindings);
	}

	/**
	 * A caller with no organisation reads nothing.
	 *
	 * @return void
	 */
	public function testScopeNoneMatchesNoRow(): void {
		$predicate = ScanOrganisationPredicate::forScope(scope: self::scope(mode: OrganisationScopeResolverInterface::SCOPE_NONE), column: self::COLUMN);

		$this->assertSame('1 = 0', $predicate?->sql);
	}

	/**
	 * Only the org-less rows, spelled as IS NULL because `=` never matches NULL.
	 *
	 * @return void
	 */
	public function testScopeNullOnlyReadsOrganisationlessRows(): void {
		$scope     = self::scope(mode: OrganisationScopeResolverInterface::SCOPE_NULL_ONLY);
		$predicate = ScanOrganisationPredicate::forScope(scope: $scope, column: self::COLUMN);

		$this->assertSame('"_organisation" IS NULL', $predicate?->sql);
	}

	/**
	 * Tenant A's caller reads only tenant A's rows, one placeholder per organisation.
	 *
	 * @return void
	 */
	public function testScopeInBindsEachOrganisation(): void {
		$predicate = ScanOrganisationPredicate::forScope(
			scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => [3 => 'org-a', 7 => 'org-b']],
			column: self::COLUMN
		);

		$this->assertSame('"_organisation" IN (?, ?)', $predicate?->sql);
		$this->assertSame(['org-a', 'org-b'], $predicate->bindings);
	}

	/**
	 * The cascade widening adds the org-less rows inside one parenthesised OR.
	 *
	 * @return void
	 */
	public function testScopeInOrNullAddsOrganisationlessRows(): void {
		$predicate = ScanOrganisationPredicate::forScope(
			scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL, 'uuids' => ['org-a']],
			column: self::COLUMN
		);

		$this->assertSame('("_organisation" IN (?) OR "_organisation" IS NULL)', $predicate?->sql);
		$this->assertSame(['org-a'], $predicate->bindings);
	}

	/**
	 * An empty organisation list matches no row instead of rendering the invalid `IN ()`.
	 *
	 * @return void
	 */
	public function testScopeInWithNoOrganisationsMatchesNoRow(): void {
		$predicate = ScanOrganisationPredicate::forScope(
			scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => []],
			column: self::COLUMN
		);

		$this->assertSame('1 = 0', $predicate?->sql);
		$this->assertSame([], $predicate->bindings);
	}

	/**
	 * With no organisations the org-less rows of a cascade grant still read.
	 *
	 * @return void
	 */
	public function testScopeInOrNullWithNoOrganisationsReadsOnlyOrganisationlessRows(): void {
		$predicate = ScanOrganisationPredicate::forScope(
			scope: ['mode' => OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL, 'uuids' => []],
			column: self::COLUMN
		);

		$this->assertSame('(1 = 0 OR "_organisation" IS NULL)', $predicate?->sql);
		$this->assertSame([], $predicate->bindings);
	}

	/**
	 * A mode the SQL does not know is refused, so the caller falls back rather than reading unbounded.
	 *
	 * @return void
	 */
	public function testUnknownModeIsRefused(): void {
		$this->assertNull(ScanOrganisationPredicate::forScope(scope: ['mode' => 'cross-organisation-branch', 'uuids' => []], column: self::COLUMN));
	}

	/**
	 * Deleted and archived rows stay out, with the jsonb null marker on Postgres.
	 *
	 * @return void
	 */
	public function testLifecycleOnPostgres(): void {
		$sql = array_map(static fn ($predicate): string => $predicate->sql, ScanLifecyclePredicate::all(postgres: true));

		$this->assertSame(
			["(_deleted IS NULL OR _deleted = 'null'::jsonb)", "(_archived IS NULL OR _archived = 'null'::jsonb)"],
			$sql
		);
	}

	/**
	 * On MySQL and SQLite the empty marker is NULL, the string 'null' or ''.
	 *
	 * @return void
	 */
	public function testLifecycleOnJsonText(): void {
		$predicate = ScanLifecyclePredicate::forColumn(column: '_deleted', postgres: false);

		$this->assertSame("(_deleted IS NULL OR _deleted = 'null' OR _deleted = '')", $predicate->sql);
		$this->assertSame([], $predicate->bindings);
	}
}
