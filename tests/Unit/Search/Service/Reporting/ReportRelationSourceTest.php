<?php

/**
 * ReportRelationSource: which fields of a section are relation paths, grouped by relation.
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

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\Reporting\ReportRelationSource;
use PHPUnit\Framework\TestCase;

class ReportRelationSourceTest extends TestCase {
	private function source(): ReportRelationSource {
		return new ReportRelationSource(register: new Register(), schema: new Schema());
	}

	public function testReadingGroupsThePathsByRelationAndLeavesPlainFieldsAndMetadataOut(): void {
		$reading = $this->source()->reading(fields: ['caseType.normDays', 'title', 'caseType.name', 'person.department', '@self.created', '_owner']);

		self::assertSame(
			[
				'caseType' => ['caseType.normDays' => 'normDays', 'caseType.name' => 'name'],
				'person' => ['person.department' => 'department'],
			],
			$reading->paths()
		);
	}

	public function testReadingReturnsACopyAndKeepsTheRegisterAndSchema(): void {
		$source = $this->source();
		$reading = $source->reading(fields: ['caseType.normDays']);

		self::assertNotSame($source, $reading);
		self::assertSame([], $source->paths());
		self::assertSame($source->register, $reading->register);
		self::assertSame($source->schema, $reading->schema);
	}

	public function testReadingAgainReplacesThePaths(): void {
		$reading = $this->source()->reading(fields: ['caseType.normDays'])->reading(fields: ['title']);

		self::assertSame([], $reading->paths());
	}
}
