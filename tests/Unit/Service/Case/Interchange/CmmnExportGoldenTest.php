<?php

/**
 * CmmnExport golden output: the whole document for a plan that reaches every writer branch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case\Interchange
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case\Interchange;

use OCA\OpenRegister\Service\Case\Interchange\CmmnExport;
use PHPUnit\Framework\TestCase;

/**
 * Pins the exported XML byte for byte, so a restructuring of the writer cannot change the document.
 *
 * The plan adds to CmmnExportTest::plan() a discretionary nested stage with exit criteria and a
 * description, a repeatable discretionary child of an unknown type, and a non-array entry.
 */
class CmmnExportGoldenTest extends TestCase {

	/**
	 * The plan that reaches every branch of the writer.
	 *
	 * @return array<string, mixed>
	 */
	private static function plan(): array {
		$plan = CmmnExportTest::plan();
		$plan['items'][] = ['id' => 7, 'parentItemId' => '1', 'position' => 3, 'key' => 'sub', 'type' => 'stage', 'name' => 'Sub stage', 'description' => '  Nested  ', 'discretionary' => true, 'exitCriteria' => [['if' => 'done']]];
		$plan['items'][] = ['id' => 8, 'parentItemId' => 7, 'position' => 0, 'key' => 'opt', 'type' => 'unknown', 'discretionary' => true, 'repetition' => [1]];
		$plan['items'][] = 'not-an-item';

		return $plan;
	}//end plan()

	/**
	 * The export equals the recorded document.
	 *
	 * @return void
	 */
	public function testTheExportEqualsTheRecordedDocument(): void {
		$this->assertSame(
			file_get_contents(__DIR__ . '/fixtures/cmmn-golden.xml'),
			(new CmmnExport())->export(plan: self::plan(), name: 'Permit')
		);
	}//end testTheExportEqualsTheRecordedDocument()

	/**
	 * Without a name the anchoring object's uuid names the case.
	 *
	 * @return void
	 */
	public function testAnEmptyNameFallsBackToTheAnchor(): void {
		$xml = (new CmmnExport())->export(plan: ['objectUuid' => '9-x', 'items' => []]);

		$this->assertStringContainsString('<definitions xmlns="' . CmmnExport::NS_CMMN . '"', $xml);
		$this->assertStringContainsString('<casePlanModel id="plan-9-x" name="9-x"/>', $xml);
	}//end testAnEmptyNameFallsBackToTheAnchor()
}//end class
