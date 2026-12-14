<?php

/**
 * Characterisation tests for CmmnExport: parent matching, item controls and planning tables.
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
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Which items land under which stage, and which get an item control.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(CmmnExport::class)]
#[CoversClass(CmmnPlanWriter::class)]
final class CmmnExportControlTest extends TestCase {

	/**
	 * A child whose parent id is a string matches a stage whose id is an int, in position order.
	 *
	 * @return void
	 */
	public function testAStringParentIdMatchesAnIntStageId(): void {
		$xpath = $this->export(
			[
				['id' => 7, 'parentItemId' => null, 'position' => 0, 'key' => 'stage', 'type' => 'stage', 'name' => 'Stage'],
				['id' => 8, 'parentItemId' => '7', 'position' => 2, 'key' => 'b', 'type' => 'humanTask', 'name' => 'B'],
				['id' => 9, 'parentItemId' => 7, 'position' => 1, 'key' => 'a', 'type' => 'humanTask', 'name' => 'A'],
				['id' => 10, 'parentItemId' => 99, 'position' => 0, 'key' => 'orphan', 'type' => 'humanTask', 'name' => 'Orphan'],
			]
		);

		$this->assertSame(1.0, $xpath->evaluate('count(//c:casePlanModel/c:planItem)'));
		$this->assertSame(2.0, $xpath->evaluate('count(//c:casePlanModel/c:stage/c:planItem)'));
		$this->assertSame('A', $xpath->evaluate('string(//c:casePlanModel/c:stage/c:planItem[1]/@name)'));
		$this->assertSame('B', $xpath->evaluate('string(//c:casePlanModel/c:stage/c:planItem[2]/@name)'));
		$this->assertSame(0.0, $xpath->evaluate('count(//*[@name="Orphan"])'));
	}//end testAStringParentIdMatchesAnIntStageId()

	/**
	 * An optional, non-repeating item has no item control; a missing `required` means required;
	 * a discretionary item is never required; no discretionary item means no planning table.
	 *
	 * @return void
	 */
	public function testItemControlsFollowRequiredRepetitionAndDiscretion(): void {
		$xpath = $this->export(
			[
				['id' => 1, 'parentItemId' => null, 'position' => 0, 'key' => 'opt', 'type' => 'humanTask', 'name' => 'Optional', 'required' => false],
				['id' => 2, 'parentItemId' => null, 'position' => 1, 'key' => 'dflt', 'type' => 'humanTask', 'name' => 'Default'],
				[
					'id' => 3, 'parentItemId' => null, 'position' => 2, 'key' => 'rep', 'type' => 'humanTask', 'name' => 'Repeat',
					'required' => false, 'repetition' => [],
				],
			]
		);

		$this->assertSame(0.0, $xpath->evaluate('count(//c:planItem[@name="Optional"]/c:itemControl)'));
		$this->assertSame(0.0, $xpath->evaluate('count(//c:planItem[@name="Repeat"]/c:itemControl)'));
		$this->assertSame('control-dflt-2', $xpath->evaluate('string(//c:planItem[@name="Default"]/c:itemControl/@id)'));
		$this->assertSame('required-dflt-2', $xpath->evaluate('string(//c:planItem[@name="Default"]/c:itemControl/c:requiredRule/@id)'));
		$this->assertSame(0.0, $xpath->evaluate('count(//c:planningTable)'));

		$xpath = $this->export(
			[
				[
					'id' => 4, 'parentItemId' => null, 'position' => 0, 'key' => 'disc', 'type' => 'humanTask', 'name' => 'Disc',
					'discretionary' => true, 'repetition' => ['on' => 'x'],
				],
			]
		);
		$this->assertSame('plan-p-1-planning', $xpath->evaluate('string(//c:casePlanModel/c:planningTable/@id)'));
		$this->assertSame('repeat-disc-4', $xpath->evaluate('string(//c:discretionaryItem/c:itemControl/c:repetitionRule/@id)'));
		$this->assertSame(0.0, $xpath->evaluate('count(//c:discretionaryItem/c:itemControl/c:requiredRule)'));
		$this->assertSame(1.0, $xpath->evaluate('count(//c:casePlanModel/c:humanTask)'));
	}//end testItemControlsFollowRequiredRepetitionAndDiscretion()

	/**
	 * The exported plan as an XPath over the CMMN namespace.
	 *
	 * @param array<int, array<string, mixed>> $items The plan items.
	 *
	 * @return DOMXPath The query.
	 */
	private function export(array $items): DOMXPath {
		$doc = new DOMDocument();
		$this->assertTrue($doc->loadXML((new CmmnExport())->export(plan: ['objectUuid' => 'p-1', 'items' => $items]), LIBXML_NONET));
		$xpath = new DOMXPath($doc);
		$xpath->registerNamespace('c', CmmnExport::NS_CMMN);

		return $xpath;
	}//end export()
}//end class
