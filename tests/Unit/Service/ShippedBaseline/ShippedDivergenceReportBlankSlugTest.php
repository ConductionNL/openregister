<?php

/**
 * A shipped baseline recorded under a blank schema slug is reported as shipped
 * but never looked up: there is no schema to compare it with.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\ShippedBaseline\DescriptorParts;
use OCA\OpenRegister\Service\ShippedBaseline\DivergenceComparator;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedBaselineStore;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedDivergenceReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShippedDivergenceReport::class)]
#[UsesClass(DivergenceComparator::class)]
#[UsesClass(DescriptorParts::class)]
final class ShippedDivergenceReportBlankSlugTest extends TestCase {

	public function testABlankSlugIsShippedButNotFoundAndNeverLookedUp(): void {
		$store = $this->createMock(ShippedBaselineStore::class);
		$store->method('read')->with('schema:')->willReturn(
			['definition' => ['properties' => ['level' => ['type' => 'string']]], 'app' => 'learniq', 'appVersion' => '1.4.0', 'recordedAt' => '2026-11-01T10:00:00+00:00']
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');

		$report = (new ShippedDivergenceReport(
			schemas: $schemas,
			baselines: $store,
			comparator: new DivergenceComparator(parts: new DescriptorParts())
		))->forSubject(subject: 'schema:');

		$this->assertSame('', $report['schema']);
		$this->assertTrue($report['shipped']);
		$this->assertFalse($report['found']);
		$this->assertSame([], $report['divergences']);
	}//end testABlankSlugIsShippedButNotFoundAndNeverLookedUp()
}//end class
