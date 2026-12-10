<?php

/**
 * The RBAC carriers GrantReportSources, ObjectAccessReportSources and DenyRowTest hold exactly what they were built with.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTrailReaderInterface;
use OCA\OpenRegister\Service\Rbac\DenyRowTest;
use OCA\OpenRegister\Service\Rbac\GrantReportSources;
use OCA\OpenRegister\Service\Rbac\GrantRuleFit;
use OCA\OpenRegister\Service\Rbac\InheritedGrantLister;
use OCA\OpenRegister\Service\Rbac\ObjectAccessReport;
use OCA\OpenRegister\Service\Rbac\ObjectAccessReportSources;
use OCA\OpenRegister\Service\Rbac\ObjectShareReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The RBAC carriers GrantReportSources, ObjectAccessReportSources and DenyRowTest hold exactly what they were built with.
 */
#[CoversClass(GrantReportSources::class)]
#[CoversClass(ObjectAccessReportSources::class)]
#[CoversClass(DenyRowTest::class)]
final class RbacCarrierValueObjectsTest extends TestCase {
	public function testGrantReportSourcesCarriesItsReaders(): void {
		$report    = $this->createMock(ObjectAccessReport::class);
		$shares    = $this->createMock(ObjectShareReader::class);
		$inherited = $this->createMock(InheritedGrantLister::class);
		$rules     = $this->createMock(GrantRuleFit::class);

		$sources = new GrantReportSources(accessReport: $report, shares: $shares, inherited: $inherited, rules: $rules);

		self::assertSame($report, $sources->accessReport);
		self::assertSame($shares, $sources->shares);
		self::assertSame($inherited, $sources->inherited);
		self::assertSame($rules, $sources->rules);
	}

	public function testObjectAccessReportSourcesCarriesCatalogAndTrail(): void {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$trail   = $this->createMock(ObjectTrailReaderInterface::class);

		$sources = new ObjectAccessReportSources(catalog: $catalog, auditTrail: $trail);

		self::assertSame($catalog, $sources->catalog);
		self::assertSame($trail, $sources->auditTrail);
	}

	public function testDenyRowTestCarriesColumnActionAndPlatform(): void {
		$test = new DenyRowTest(columnName: 'deny', action: 'read', isPostgres: true);

		self::assertSame('deny', $test->columnName);
		self::assertSame('read', $test->action);
		self::assertTrue($test->isPostgres);
	}
}
