<?php

/**
 * Tests for ReportRowFields: how a report names an object's fields and filters.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportRowFields::class)]
class ReportRowFieldsTest extends TestCase {

	public function testANameAddressesAMetadataColumnOrAProperty(): void {
		$this->assertSame('created', ReportRowFields::metadataColumn('@self.created'));
		$this->assertSame('anything', ReportRowFields::metadataColumn('@self.anything'), '`@self.` addresses any column.');
		$this->assertSame('owner', ReportRowFields::metadataColumn('_owner'));
		$this->assertNull(ReportRowFields::metadataColumn('_status'), 'Only the listed metadata may drop `@self.`.');
		$this->assertNull(ReportRowFields::metadataColumn('created'), 'A bare name is a property.');
	}//end testANameAddressesAMetadataColumnOrAProperty()

	public function testAValueIsReadFromMetadataOrTheProperty(): void {
		$row = ['status' => 'open', 'created' => 'property', '@self' => ['created' => '2026-01-02', 'uuid' => 'u-1']];

		$this->assertSame('2026-01-02', ReportRowFields::valueOf($row, '_created'));
		$this->assertSame('u-1', ReportRowFields::valueOf($row, '@self.uuid'));
		$this->assertSame('property', ReportRowFields::valueOf($row, 'created'));
		$this->assertSame('open', ReportRowFields::valueOf($row, 'status'));
		$this->assertNull(ReportRowFields::valueOf($row, 'missing'));
		$this->assertNull(ReportRowFields::valueOf(['status' => 'open'], '_owner'), 'A row without metadata has no owner.');
	}//end testAValueIsReadFromMetadataOrTheProperty()

	public function testAFilterPutsMetadataUnderSelfAndUnwrapsAnExactValue(): void {
		$params = ReportRowFields::searchParams(
			[
				'status'       => ['eq' => 'open'],
				'_owner'       => 'admin',
				'@self.schema' => 7,
				'amount'       => ['gte' => 10, 'lte' => 20],
			]
		);

		$this->assertSame(
			[
				'status' => 'open',
				'@self'  => ['owner' => 'admin', 'schema' => 7],
				'amount' => ['gte' => 10, 'lte' => 20],
			],
			$params
		);
	}//end testAFilterPutsMetadataUnderSelfAndUnwrapsAnExactValue()

	public function testAnExactValueTogetherWithARangeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The filter on amount has an exact value and a range');

		ReportRowFields::searchParams(['amount' => ['eq' => 5, 'gte' => 1]]);
	}//end testAnExactValueTogetherWithARangeIsRefused()
}//end class
