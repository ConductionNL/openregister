<?php

/**
 * QualityAuditFailureTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\QualityAuditFailure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A quality audit failure names the record and the rules it failed, and hydrates from a database row.
 */
#[CoversClass(\OCA\OpenRegister\Db\QualityAuditFailure::class)]
class QualityAuditFailureTest extends TestCase {

	public function testItSerialisesTheRecordAndItsFailedRules(): void {
		$failure = new QualityAuditFailure();
		$failure->setRunId(4);
		$failure->setRecord('7f0c2a52-1c39-4e43-9a43-5d7c1a2b3c4d');
		$failure->setRules(['required-title', 'valid-date']);

		$this->assertSame(
			['record' => '7f0c2a52-1c39-4e43-9a43-5d7c1a2b3c4d', 'rules' => ['required-title', 'valid-date']],
			$failure->jsonSerialize()
		);
	}//end testItSerialisesTheRecordAndItsFailedRules()

	public function testNoRulesSerialiseAsAnEmptyList(): void {
		$this->assertSame(['record' => null, 'rules' => []], (new QualityAuditFailure())->jsonSerialize());
	}//end testNoRulesSerialiseAsAnEmptyList()

	public function testWithRowHydratesANewFailureFromARow(): void {
		$template = new QualityAuditFailure();
		$failure  = $template->withRow(['id' => 11, 'run_id' => 4, 'record' => 'abc', 'rules' => '["valid-date"]']);

		$this->assertNotSame($template, $failure);
		$this->assertSame(11, $failure->getId());
		$this->assertSame(4, $failure->getRunId());
		$this->assertSame(['record' => 'abc', 'rules' => ['valid-date']], $failure->jsonSerialize());
	}//end testWithRowHydratesANewFailureFromARow()
}//end class
