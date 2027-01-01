<?php

/**
 * Direct tests for DmnDecisionChoice::choose() and DmnElements::isDmn() by name: which decision
 * of a DMN 1.3 file is imported, and what the mapping report says about the rest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnDecisionChoice;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnElements;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnDecisionChoice::class)]
#[CoversClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnElements::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport::class)]
final class DmnDecisionChoiceDirectTest extends TestCase {

	private const OTHER_NS = 'https://example.org/not-dmn';

	/**
	 * The only decision is chosen without a name, and nothing is refused or noted.
	 *
	 * @return void
	 */
	public function testTheOnlyDecisionIsChosenWithoutAName(): void {
		$report = new DmnMappingReport();
		$root   = $this->definitions('<decision id="d1" name="Korting"/>');

		$chosen = $this->choice($report)->choose($root, null);

		$this->assertSame('d1', $chosen?->getAttribute('id'));
		$this->assertSame([], $report->refusals());
		$this->assertSame([], $report->notes());
	}

	/**
	 * Diagram interchange is skipped with a note, description and extensionElements pass silently,
	 * and any other DMN element is refused by name and id.
	 *
	 * @return void
	 */
	public function testOtherTopLevelElementsAreNotedOrRefused(): void {
		$report = new DmnMappingReport();
		$root   = $this->definitions(
			'<description>Uitleg</description><extensionElements/><inputData id="in1" name="Leeftijd"/>'
			.'<decision id="d1"/><dmndi:DMNDI xmlns:dmndi="'.DmnDecisionChoice::NS_DMNDI.'"/><knowledgeSource/>'
		);

		$chosen = $this->choice($report)->choose($root, '');

		$this->assertSame('d1', $chosen?->getAttribute('id'));
		$this->assertSame([['element' => 'DMNDI', 'note' => 'The diagram layout is not imported.']], $report->notes());
		$this->assertSame(
			[
				['element' => 'inputData#in1', 'reason' => 'Only a decision with a decision table is imported.'],
				['element' => 'knowledgeSource', 'reason' => 'Only a decision with a decision table is imported.'],
			],
			$report->refusals()
		);
	}

	/**
	 * An element called decision outside the DMN namespace is not a decision: it is refused, and
	 * a file holding only that has no decision.
	 *
	 * @return void
	 */
	public function testADecisionOutsideTheDmnNamespaceIsRefused(): void {
		$report = new DmnMappingReport();
		$root   = $this->definitions('<x:decision xmlns:x="'.self::OTHER_NS.'" id="vreemd"/>');

		$this->assertNull($this->choice($report)->choose($root, null));
		$this->assertSame(
			[
				['element' => 'decision#vreemd', 'reason' => 'Only a decision with a decision table is imported.'],
				['element' => 'definitions', 'reason' => 'The file holds no decision.'],
			],
			$report->refusals()
		);
	}

	/**
	 * A file without any decision is refused at the definitions.
	 *
	 * @return void
	 */
	public function testAFileWithoutADecisionIsRefused(): void {
		$report = new DmnMappingReport();

		$this->assertNull($this->choice($report)->choose($this->definitions(''), 'd1'));
		$this->assertSame([['element' => 'definitions', 'reason' => 'The file holds no decision.']], $report->refusals());
	}

	/**
	 * Two decisions and no name (blank counts as none) is refused, listing the ids to choose from.
	 *
	 * @return void
	 */
	public function testSeveralDecisionsNeedAName(): void {
		$report = new DmnMappingReport();
		$root   = $this->definitions('<decision id="d1"/><decision id="d2"/>');

		$this->assertNull($this->choice($report)->choose($root, '   '));
		$this->assertSame(
			[['element' => 'definitions', 'reason' => 'The file holds 2 decisions (d1, d2); name the one to import.']],
			$report->refusals()
		);
		$this->assertSame([], $report->notes());
	}

	/**
	 * The wanted decision is found by id or by name (trimmed); every other decision is noted as not
	 * imported, and the first match wins.
	 *
	 * @return void
	 */
	public function testTheWantedDecisionIsPickedByIdOrName(): void {
		$root = $this->definitions('<decision id="d1" name="Korting"/><decision id="d2" name="Toeslag"/><decision id="d3" name="Toeslag"/>');

		$byId = new DmnMappingReport();
		$this->assertSame('d2', $this->choice($byId)->choose($root, 'd2')?->getAttribute('id'));
		$this->assertSame(['decision#d1', 'decision#d3'], array_column($byId->notes(), 'element'));
		$this->assertSame(['Not imported: another decision was chosen.'], array_values(array_unique(array_column($byId->notes(), 'note'))));
		$this->assertSame([], $byId->refusals());

		$byName = new DmnMappingReport();
		$this->assertSame('d2', $this->choice($byName)->choose($root, ' Toeslag ')?->getAttribute('id'));
		$this->assertSame(['decision#d1', 'decision#d3'], array_column($byName->notes(), 'element'));
	}

	/**
	 * A name no decision has is refused, and every decision is noted as not imported.
	 *
	 * @return void
	 */
	public function testAnUnknownNameIsRefused(): void {
		$report = new DmnMappingReport();
		$root   = $this->definitions('<decision id="d1"/><decision name="Toeslag"/>');

		$this->assertNull($this->choice($report)->choose($root, 'onbekend'));
		$this->assertSame([['element' => 'definitions', 'reason' => 'No decision has the id or name "onbekend".']], $report->refusals());
		$this->assertSame(['decision#d1', 'decision'], array_column($report->notes(), 'element'));
	}

	/**
	 * isDmn holds only for a listed local name in the DMN 1.3 model namespace, compared strictly.
	 *
	 * @return void
	 */
	public function testIsDmnNeedsTheNamespaceAndAListedName(): void {
		$root     = $this->definitions('<decision/><inputData/><x:decision xmlns:x="'.self::OTHER_NS.'"/>');
		$children = (new DmnElements())->children($root);
		$dom      = new DmnElements();

		$this->assertTrue($dom->isDmn($children[0], ['decision']));
		$this->assertTrue($dom->isDmn($children[1], ['description', 'inputData']));
		$this->assertFalse($dom->isDmn($children[1], ['decision']));
		$this->assertFalse($dom->isDmn($children[2], ['decision']));
		$this->assertFalse($dom->isDmn($children[0], []));
		$this->assertFalse($dom->isDmn($root, ['decision']));
		$this->assertTrue($dom->isDmn($root, ['definitions']));
	}

	/**
	 * The chooser over real DOM reads, reporting into the given report.
	 *
	 * @param DmnMappingReport $report Takes the refusals and notes.
	 *
	 * @return DmnDecisionChoice
	 */
	private function choice(DmnMappingReport $report): DmnDecisionChoice {
		return new DmnDecisionChoice(new DmnElements(), $report);
	}

	/**
	 * A DMN 1.3 definitions element holding the given children (default namespace DMN).
	 *
	 * @param string $children The children's XML.
	 *
	 * @return DOMElement
	 */
	private function definitions(string $children): DOMElement {
		$doc = new DOMDocument();
		$doc->loadXML('<definitions xmlns="'.DmnExport::NS_DMN.'" id="defs">'.$children.'</definitions>');

		return $doc->documentElement;
	}
}
