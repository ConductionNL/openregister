<?php

/**
 * Tail tests for CmmnExport: plan items that are not item rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Case\Interchange;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Service\Case\Interchange\CmmnExport;
use OCA\OpenRegister\Service\Case\Interchange\CmmnPlanWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A plan's non-row entries are skipped, the rows still export.
 */
#[CoversClass(CmmnExport::class)]
#[CoversClass(CmmnPlanWriter::class)]
final class CmmnExportTailTest extends TestCase {

	/**
	 * A scalar entry in the item list does not become a plan item.
	 *
	 * @return void
	 */
	public function testANonArrayItemIsSkipped(): void {
		$xml = (new CmmnExport())->export(
			plan: [
				'objectUuid' => 'p-1',
				'items' => [
					'junk',
					['id' => 1, 'parentItemId' => null, 'position' => 0, 'key' => 'review', 'type' => 'humanTask', 'name' => 'Review', 'required' => false, 'discretionary' => false],
				],
			]
		);

		$doc = new DOMDocument();
		$this->assertTrue($doc->loadXML($xml, LIBXML_NONET));
		$xpath = new DOMXPath($doc);
		$xpath->registerNamespace('c', CmmnExport::NS_CMMN);
		$this->assertSame(1.0, $xpath->evaluate('count(//c:casePlanModel/c:planItem)'));
		$this->assertSame('Review', $xpath->evaluate('string(//c:casePlanModel/c:planItem/@name)'));
	}//end testANonArrayItemIsSkipped()
}//end class
