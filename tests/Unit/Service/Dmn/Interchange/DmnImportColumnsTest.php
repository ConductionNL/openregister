<?php

/**
 * One decision table's columns and rules read from DMN, and what is refused by name on the way.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnElements;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnImportColumns;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Dmn\Interchange\DmnImportColumns
 * @uses \OCA\OpenRegister\Service\Dmn\Interchange\DmnElements
 * @uses \OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport
 */
class DmnImportColumnsTest extends TestCase {

	private DmnMappingReport $report;

	protected function setUp(): void {
		$this->report = new DmnMappingReport();
	}//end setUp()

	/**
	 * An input's expression text names it over its label; input values are refused by name, the column still read.
	 *
	 * @return void
	 */
	public function testInputValuesAreRefusedByName(): void {
		$input = self::element(
			'<input id="i1" label="Amount"><inputExpression id="e1" typeRef="number"><text>amount</text></inputExpression>'
			.'<inputValues id="iv1"><text>1,2</text></inputValues></input>'
		);

		$this->assertSame(['name' => 'amount', 'type' => 'number'], $this->columns()->input($input));
		$this->assertSame(['inputValues#iv1: Input values and other input constraints are not imported.'], $this->refusals());
	}//end testInputValuesAreRefusedByName()

	/**
	 * An input without an expression keeps its label and is a string column, without refusal.
	 *
	 * @return void
	 */
	public function testAnInputWithoutTypeIsAString(): void {
		$this->assertSame(['name' => 'Amount', 'type' => 'string'], $this->columns()->input(self::element('<input id="i1" label=" Amount "/>')));
		$this->assertSame([], $this->refusals());
	}//end testAnInputWithoutTypeIsAString()

	/**
	 * A type the evaluator does not compare is refused on the column, which is read as a string.
	 *
	 * @return void
	 */
	public function testAnUnknownTypeIsRefusedAndReadAsAString(): void {
		$input = self::element('<input id="i1" label="When"><inputExpression id="e1" typeRef="dateTime"><text>when</text></inputExpression></input>');

		$this->assertSame(['name' => 'when', 'type' => 'string'], $this->columns()->input($input));
		$this->assertSame(['input#i1@typeRef: The type datetime is not one the evaluator compares (string, number).'], $this->refusals());
	}//end testAnUnknownTypeIsRefusedAndReadAsAString()

	/**
	 * An output without a name takes its label; its values are read, a default output entry is refused.
	 *
	 * @return void
	 */
	public function testAnOutputWithoutANameTakesItsLabel(): void {
		$output = self::element(
			'<output id="o1" label=" Answer " typeRef="string">'
			.'<outputValues id="ov1"><text>"yes","no"</text></outputValues>'
			.'<defaultOutputEntry id="d1"><text>"no"</text></defaultOutputEntry></output>'
		);

		$this->assertSame(['name' => 'Answer', 'type' => 'string', 'values' => ['yes', 'no']], $this->columns()->output($output));
		$this->assertSame(['defaultOutputEntry#d1: Default output entries and other output constraints are not imported.'], $this->refusals());
	}//end testAnOutputWithoutANameTakesItsLabel()

	/**
	 * A named output keeps its name over its label.
	 *
	 * @return void
	 */
	public function testANamedOutputKeepsItsName(): void {
		$this->assertSame(
			['name' => 'answer', 'type' => 'number'],
			$this->columns()->output(self::element('<output id="o1" name="answer" label="Answer" typeRef="NUMBER"/>'))
		);
		$this->assertSame([], $this->refusals());
	}//end testANamedOutputKeepsItsName()

	/**
	 * A rule's annotation is refused with the rule and the element named; the export prefix is cut from the id; the description is kept.
	 *
	 * @return void
	 */
	public function testARuleAnnotationIsRefusedWithTheRuleNamed(): void {
		$rule = self::element(
			'<rule id="approve-rule-r7"><description> Small amounts </description>'
			.'<inputEntry id="c1"><text>-</text></inputEntry>'
			.'<outputEntry id="c2"><text>"yes"</text></outputEntry>'
			.'<annotationEntry><text>why</text></annotationEntry></rule>'
		);

		$this->assertSame(
			['id' => 'r7', 'inputEntries' => [''], 'outputEntries' => ['yes'], 'description' => 'Small amounts'],
			$this->columns()->rule($rule, 'approve', [['name' => 'answer']])
		);
		$this->assertSame(['rule r7 annotationEntry: Annotation columns and other rule content are not imported.'], $this->refusals());
	}//end testARuleAnnotationIsRefusedWithTheRuleNamed()

	/**
	 * A rule id that is only the prefix, or one of another decision, is kept as written.
	 *
	 * @return void
	 */
	public function testARuleIdIsCutOnlyForItsOwnDecision(): void {
		$this->assertSame('approve-rule-', $this->columns()->rule(self::element('<rule id="approve-rule-"/>'), 'approve', [])['id']);
		$this->assertSame('reject-rule-r1', $this->columns()->rule(self::element('<rule id="reject-rule-r1"/>'), 'approve', [])['id']);
		$this->assertSame('approve-rule-r1', $this->columns()->rule(self::element('<rule id="approve-rule-r1"/>'), '', [])['id']);
	}//end testARuleIdIsCutOnlyForItsOwnDecision()

	/**
	 * The columns reader with two known types.
	 *
	 * @return DmnImportColumns
	 */
	private function columns(): DmnImportColumns {
		return new DmnImportColumns(report: $this->report, types: ['string' => 'string', 'number' => 'number'], dom: new DmnElements());
	}//end columns()

	/**
	 * The refusals so far, as "element: reason".
	 *
	 * @return list<string>
	 */
	private function refusals(): array {
		return array_map(static fn (array $r): string => $r['element'].': '.$r['reason'], $this->report->refusals());
	}//end refusals()

	/**
	 * Parse one DMN element.
	 *
	 * @param string $xml The element, without namespace.
	 *
	 * @return DOMElement
	 */
	private static function element(string $xml): DOMElement {
		$dom = new DOMDocument();
		$dom->loadXML('<definitions xmlns="https://www.omg.org/spec/DMN/20191111/MODEL/">'.$xml.'</definitions>');

		return $dom->documentElement->firstElementChild;
	}//end element()
}//end class
