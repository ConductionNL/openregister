<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Unit test for reading and filtering the fields an audit trail entry recorded.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields;
use PHPUnit\Framework\TestCase;

/**
 * A recorded field is read along its dotted path, and filters match by value, list or `ne`.
 *
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportRecordedFields
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
final class ReportRecordedFieldsTest extends TestCase {

	private const ENTRY = ['action' => 'run', 'changed' => ['status' => 'ok', 'dryRun' => false, 'usage' => ['promptTokens' => 12]]];

	public function testOnlyAFieldUnderChangedWithAPathIsARecordedField(): void {
		$fields = new ReportRecordedFields();

		$this->assertTrue($fields->names(field: 'changed.status'));
		$this->assertTrue($fields->names(field: 'changed.usage.promptTokens'));
		$this->assertFalse($fields->names(field: 'changed.'));
		$this->assertFalse($fields->names(field: 'changed'));
		$this->assertFalse($fields->names(field: 'action'));
	}

	public function testAValueIsReadAlongItsPathAndAMissingStepGivesNull(): void {
		$fields = new ReportRecordedFields();

		$this->assertSame('ok', $fields->value(entry: self::ENTRY, field: 'changed.status'));
		$this->assertSame(12, $fields->value(entry: self::ENTRY, field: 'changed.usage.promptTokens'));
		$this->assertNull($fields->value(entry: self::ENTRY, field: 'changed.usage.completionTokens'));
		$this->assertNull($fields->value(entry: self::ENTRY, field: 'changed.status.code'));
		$this->assertNull($fields->value(entry: ['action' => 'run'], field: 'changed.status'));
	}

	public function testFiltersMatchByValueByListAndByNe(): void {
		$fields = new ReportRecordedFields();

		$this->assertTrue($fields->matches(entry: self::ENTRY, filters: ['changed.status' => 'ok']));
		$this->assertFalse($fields->matches(entry: self::ENTRY, filters: ['changed.status' => 'error']));
		$this->assertTrue($fields->matches(entry: self::ENTRY, filters: ['changed.status' => ['error', 'ok']]));
		$this->assertTrue($fields->matches(entry: self::ENTRY, filters: ['changed.dryRun' => ['ne' => true]]));
		$this->assertTrue($fields->matches(entry: ['changed' => []], filters: ['changed.dryRun' => ['ne' => true]]));
		$this->assertFalse($fields->matches(entry: ['changed' => ['dryRun' => true]], filters: ['changed.dryRun' => ['ne' => true]]));
		$this->assertFalse($fields->matches(entry: self::ENTRY, filters: ['changed.status' => 'ok', 'changed.usage.promptTokens' => 13]));
		$this->assertTrue($fields->matches(entry: self::ENTRY, filters: []));
	}
}//end class
