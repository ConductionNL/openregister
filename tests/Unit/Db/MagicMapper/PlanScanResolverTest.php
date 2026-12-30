<?php

/**
 * PlanScanResolver tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicAccessPredicateInterface;
use OCA\OpenRegister\Db\MagicMapper\OrganisationScopeResolverInterface;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\PlanScanResolver;
use OCA\OpenRegister\Db\MagicMapper\ScanAccessResolver;
use OCA\OpenRegister\Db\MagicMapper\ScanSource;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A scan resolves to its magic table on the caller's platform, with the organisation scope and
 * the row rule always applied.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\PlanScanResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\Scan::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanAccessResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\ScanSource::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class PlanScanResolverTest extends TestCase {

	/**
	 * A resolver whose lookup knows only zaken/zaak.
	 *
	 * @return PlanScanResolver The resolver.
	 */
	private function resolver(): PlanScanResolver {
		$tables = $this->createMock(MagicAccessPredicateInterface::class);
		$tables->method('rbacRowPredicateSql')->willReturn("_owner = 'jan'");
		$scopes = $this->createMock(OrganisationScopeResolverInterface::class);
		$scopes->method('resolveOrganizationScope')->willReturn(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']]);

		return new PlanScanResolver(
			lookup: static fn (ScanTarget $target): ?ScanSource => match ([$target->register, $target->schema]) {
				['zaken', 'zaak'] => new ScanSource(register: new Register(), schema: new Schema()),
				default => null,
			},
			tableName: static fn (Register $register, Schema $schema): string => 'openregister_table_zaak',
			access: new ScanAccessResolver(tables: $tables, scopes: $scopes),
			platform: 'postgres'
		);
	}

	/**
	 * A known scan resolves to its table, the platform, the scope and the row rule.
	 *
	 * @return void
	 */
	public function testAKnownScanResolvesWithScopeAndRowRule(): void {
		$resolved = $this->resolver()->resolve(new Scan(target: new ScanTarget(register: 'zaken', schema: 'zaak'), alias: 's'));

		$this->assertSame('openregister_table_zaak', $resolved?->subject->table->name);
		$this->assertTrue($resolved?->subject->table->isPostgres());
		$this->assertSame(['mode' => OrganisationScopeResolverInterface::SCOPE_IN, 'uuids' => ['A']], $resolved?->access->organisationScope);
		$this->assertSame("_owner = 'jan'", $resolved?->access->rowPredicate);
	}

	/**
	 * A scan the lookup does not know resolves to nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownScanResolvesToNothing(): void {
		$this->assertNull($this->resolver()->resolve(new Scan(target: new ScanTarget(register: 'zaken', schema: 'geheim'), alias: 's')));
	}
}
