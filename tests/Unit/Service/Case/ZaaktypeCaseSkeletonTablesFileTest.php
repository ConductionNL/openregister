<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Service\Case\ZaaktypeCaseSkeletonMapper;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The tables ZaaktypeCaseSkeletonMapper reads from zaaktype-case-skeleton.json:
 * the element lists keep their entries, and every fixed report line is a
 * known status with a reason and an action.
 */
class ZaaktypeCaseSkeletonTablesFileTest extends TestCase {

	/**
	 * @return array<string, mixed>
	 */
	private function tables(): array {
		return (new ReflectionMethod(ZaaktypeCaseSkeletonMapper::class, 'tables'))->invoke(null);
	}

	public function testTheElementListsKeepTheirEntries(): void {
		$tables = $this->tables();

		$this->assertSame(['statustypen', 'roltypen', 'resultaattypen', 'doorlooptijd', 'servicenorm'], $tables['handled']);
		$this->assertCount(10, $tables['identity']);
		$this->assertContains('omschrijving', $tables['identity']);
		$this->assertCount(5, $tables['statusExtras']);
		$this->assertSame(['archiefnominatie', 'archiefactietermijn', 'brondatumArchiefprocedure', 'selectielijstklasse'], $tables['archivalTerms']);
	}

	public function testEveryReportLineIsAKnownStatusWithAReasonAndAnAction(): void {
		$statuses = [
			ZaaktypeCaseSkeletonMapper::MAPPED,
			ZaaktypeCaseSkeletonMapper::APPROXIMATE,
			ZaaktypeCaseSkeletonMapper::CARRIED,
			ZaaktypeCaseSkeletonMapper::UNMAPPED,
		];
		$notes = $this->tables()['notes'];

		$this->assertCount(9, $notes);
		foreach ($notes as $key => $line) {
			$this->assertCount(3, $line, $key);
			$this->assertContains($line[0], $statuses, $key);
			$this->assertNotSame('', $line[1], $key . ' needs a reason');
			$this->assertNotSame('', $line[2], $key . ' needs an action');
		}

		$this->assertSame(ZaaktypeCaseSkeletonMapper::CARRIED, $notes['archival'][0]);
		$this->assertSame(ZaaktypeCaseSkeletonMapper::APPROXIMATE, $notes['writeThrough'][0]);
	}
}//end class
