<?php

/**
 * Unit tests for DmnTableWriter.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnTableWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Columns and rules are appended to the decision table with ids prefixed by the decision id.
 */
#[CoversClass(DmnTableWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Dmn\Interchange\DmnExport::class)]
class DmnTableWriterTest extends TestCase {

	/**
	 * A writer on an empty decision table, and that table.
	 *
	 * @return array{0: DmnTableWriter, 1: DOMElement}
	 */
	private function writer(): array {
		$doc  = new DOMDocument(version: '1.0', encoding: 'UTF-8');
		$root = $doc->createElementNS(DmnExport::NS_DMN, 'definitions');
		$doc->appendChild($root);
		$table = DmnTableWriter::element(parent: $root, name: 'decisionTable');

		return [new DmnTableWriter(table: $table, key: 'risk'), $table];
	}//end writer()

	/**
	 * An element is created in the DMN namespace and appended to its parent.
	 *
	 * @return void
	 */
	public function testElementIsAppendedInTheDmnNamespace(): void {
		[, $table] = $this->writer();
		$child     = DmnTableWriter::element(parent: $table, name: 'rule');

		$this->assertSame(DmnExport::NS_DMN, $child->namespaceURI);
		$this->assertSame($table, $child->parentNode);
	}//end testElementIsAppendedInTheDmnNamespace()

	/**
	 * An input column carries its label, a typeRef (unknown types read as string) and its expression text.
	 *
	 * @return void
	 */
	public function testInputColumn(): void {
		[$writer, $table] = $this->writer();
		$writer->input(position: 0, input: ['name' => 'age', 'type' => 'Integer']);
		$writer->input(position: 1, input: ['name' => 'x', 'type' => 'weird']);

		$this->assertSame(
			'<decisionTable><input id="risk-input-0" label="age"><inputExpression id="risk-input-0-expression" typeRef="number"><text>age</text></inputExpression></input>'
			. '<input id="risk-input-1" label="x"><inputExpression id="risk-input-1-expression" typeRef="string"><text>x</text></inputExpression></input></decisionTable>',
			$this->xml(table: $table)
		);
	}//end testInputColumn()

	/**
	 * An output column with values lists them as FEEL literals; without values it has no outputValues.
	 *
	 * @return void
	 */
	public function testOutputColumn(): void {
		[$writer, $table] = $this->writer();
		$writer->output(position: 0, output: ['name' => 'level', 'values' => ['high', 3, true, null]]);
		$writer->output(position: 1, output: ['name' => 'flag', 'type' => 'boolean', 'values' => []]);

		$this->assertSame(
			'<decisionTable><output id="risk-output-0" name="level" typeRef="string"><outputValues><text>"high",3,true,null</text></outputValues></output>'
			. '<output id="risk-output-1" name="flag" typeRef="boolean"/></decisionTable>',
			$this->xml(table: $table)
		);
	}//end testOutputColumn()

	/**
	 * A rule without id takes its position; blank tests become `-`, a set loses its `in (...)`.
	 *
	 * @return void
	 */
	public function testRule(): void {
		[$writer, $table] = $this->writer();
		$writer->rule(position: 2, rule: ['description' => 'adult', 'inputEntries' => ['', 'in ("NL", "BE",)', '>= 18'], 'outputEntries' => ['high']]);
		$writer->rule(position: 3, rule: ['id' => 'r 1', 'description' => '', 'inputEntries' => [null], 'outputEntries' => [1.5]]);

		$this->assertSame(
			'<decisionTable><rule id="risk-rule-d-2"><description>adult</description>'
			. '<inputEntry id="risk-rule-d-2-in-0"><text>-</text></inputEntry>'
			. '<inputEntry id="risk-rule-d-2-in-1"><text>"NL", "BE"</text></inputEntry>'
			. '<inputEntry id="risk-rule-d-2-in-2"><text>&gt;= 18</text></inputEntry>'
			. '<outputEntry id="risk-rule-d-2-out-0"><text>"high"</text></outputEntry></rule>'
			. '<rule id="risk-rule-r-1"><inputEntry id="risk-rule-r-1-in-0"><text>-</text></inputEntry>'
			. '<outputEntry id="risk-rule-r-1-out-0"><text>1.5</text></outputEntry></rule></decisionTable>',
			$this->xml(table: $table)
		);
	}//end testRule()

	/**
	 * An identifier keeps safe characters and is prefixed when it does not start with a letter or underscore.
	 *
	 * @return void
	 */
	public function testIdentifier(): void {
		$this->assertSame('risk_key-1', DmnTableWriter::identifier(value: 'risk_key 1'));
		$this->assertSame('d-9-x', DmnTableWriter::identifier(value: '9 x'));
		$this->assertSame('d-', DmnTableWriter::identifier(value: ''));
	}//end testIdentifier()

	/**
	 * The table element as XML, without the namespace declaration.
	 *
	 * @param DOMElement $table The decision table.
	 *
	 * @return string
	 */
	private function xml(DOMElement $table): string {
		$xml = (string)$table->ownerDocument?->saveXML($table);

		return str_replace(' xmlns="' . DmnExport::NS_DMN . '"', '', $xml);
	}//end xml()
}//end class
