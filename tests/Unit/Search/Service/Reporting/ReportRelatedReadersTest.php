<?php

/**
 * ReportRelatedReaders: hands out the wired reader, and refuses the section when it is absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueFilter;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelatedReaders;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups;
use PHPUnit\Framework\TestCase;

class ReportRelatedReadersTest extends TestCase {
	public function testTheWiredReadersAreHandedOut(): void {
		$current = $this->createMock(ReportCurrentValueFilter::class);
		$groups = $this->createMock(ReportRelationGroups::class);
		$readers = new ReportRelatedReaders(current: $current, groups: $groups);

		self::assertSame($current, $readers->current());
		self::assertSame($groups, $readers->groups());
	}

	public function testWithoutACurrentValueReaderTheSectionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`currentValue` is not available here');
		(new ReportRelatedReaders(groups: $this->createMock(ReportRelationGroups::class)))->current();
	}

	public function testWithoutARelationGroupReaderTheSectionIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Grouping by a relation path is not available here');
		(new ReportRelatedReaders(current: $this->createMock(ReportCurrentValueFilter::class)))->groups();
	}

	public function testWithoutARelationGroupReaderNoGroupingIsARelation(): void {
		$source = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);

		self::assertFalse((new ReportRelatedReaders())->groupsRelation($source, 'person.department'));
	}

	public function testTheRelationGroupReaderDecidesWhetherAGroupingIsARelation(): void {
		$source = new \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource(['dataSource' => ['register' => 'r', 'schema' => 's']], []);
		$groups = $this->createMock(ReportRelationGroups::class);
		$groups->method('readsPath')->with($source, 'person.department')->willReturn(true);

		self::assertTrue((new ReportRelatedReaders(groups: $groups))->groupsRelation($source, 'person.department'));
	}
}
