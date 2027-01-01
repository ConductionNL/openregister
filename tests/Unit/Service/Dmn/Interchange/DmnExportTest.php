<?php

/**
 * Unit tests for DmnExport.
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
use DOMXPath;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnTableWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A stored table becomes one DMN 1.3 decision with one decision table.
 */
class DmnExportTest extends TestCase {

	/**
	 * A two-input, one-output table.
	 *
	 * @param string $hitPolicy The hit policy.
	 *
	 * @return array<string, mixed> The table.
	 */
	private function table(string $hitPolicy='UNIQUE'): array {
		return [
			'key'         => 'enforcement-intervention',
			'name'        => 'Handhavingsinterventie',
			'description' => 'Welke interventie past bij de overtreding.',
			'hitPolicy'   => $hitPolicy,
			'inputs'      => [
				['name' => 'ernst', 'type' => 'string'],
				['name' => 'bedrag', 'type' => 'number'],
			],
			'outputs'     => [
				['name' => 'interventie', 'values' => ['bestuursdwang', 'waarschuwing']],
			],
			'rules'       => [
				['id' => 'gering', 'inputEntries' => ['"gering"', '[0..25000]'], 'outputEntries' => ['waarschuwing']],
				['id' => 'ernstig', 'inputEntries' => ['"ernstig"', ''], 'outputEntries' => ['bestuursdwang'], 'description' => 'altijd'],
			],
		];

	}//end table()

	/**
	 * XPath over an export, with the DMN namespace bound to `d`.
	 *
	 * @param array<string, mixed> $table The table.
	 *
	 * @return DOMXPath The XPath.
	 */
	private function xpath(array $table): DOMXPath {
		$doc = new DOMDocument();
		$this->assertTrue(condition: $doc->loadXML(source: (new DmnExport())->export(table: $table)));
		$xpath = new DOMXPath(document: $doc);
		$xpath->registerNamespace(prefix: 'd', namespace: DmnExport::NS_DMN);
		$xpath->registerNamespace(prefix: 'o', namespace: DmnExport::NS_EXTENSION);

		return $xpath;

	}//end xpath()

	/**
	 * The structure: one decision, one table, the columns and one rule per stored rule.
	 *
	 * @return void
	 */
	public function testOneDecisionOneTableAndTheColumns(): void {
		$xpath = $this->xpath(table: $this->table());

		$this->assertSame(expected: 1, actual: $xpath->query(expression: '/d:definitions/d:decision')->length);
		$this->assertSame(expected: 'enforcement-intervention', actual: $xpath->evaluate(expression: 'string(/d:definitions/d:decision/@id)'));
		$this->assertSame(expected: 'Handhavingsinterventie', actual: $xpath->evaluate(expression: 'string(/d:definitions/d:decision/@name)'));
		$this->assertSame(expected: 2, actual: $xpath->query(expression: '//d:decisionTable/d:input')->length);
		$this->assertSame(expected: 1, actual: $xpath->query(expression: '//d:decisionTable/d:output')->length);
		$this->assertSame(expected: 2, actual: $xpath->query(expression: '//d:decisionTable/d:rule')->length);
		$this->assertSame(expected: 'number', actual: $xpath->evaluate(expression: 'string(//d:input[2]/d:inputExpression/@typeRef)'));
		$this->assertSame(expected: 'bedrag', actual: $xpath->evaluate(expression: 'string(//d:input[2]/d:inputExpression/d:text)'));

	}//end testOneDecisionOneTableAndTheColumns()

	/**
	 * Every hit policy is written as given.
	 *
	 * @param string $policy The hit policy.
	 *
	 * @return void
	 */
	#[DataProvider('policies')]
	public function testTheHitPolicyIsWritten(string $policy): void {
		$xpath = $this->xpath(table: $this->table(hitPolicy: $policy));

		$this->assertSame(expected: $policy, actual: $xpath->evaluate(expression: 'string(//d:decisionTable/@hitPolicy)'));

	}//end testTheHitPolicyIsWritten()

	/**
	 * The five hit policies.
	 *
	 * @return array<string, array{string}> The cases.
	 */
	public static function policies(): array {
		return ['UNIQUE' => ['UNIQUE'], 'FIRST' => ['FIRST'], 'PRIORITY' => ['PRIORITY'], 'ANY' => ['ANY'], 'COLLECT' => ['COLLECT']];

	}//end policies()

	/**
	 * Unary tests are written as they are, an empty one as `-`; outputs are FEEL literals.
	 *
	 * @return void
	 */
	public function testCellsAreUnaryTestsAndLiterals(): void {
		$xpath = $this->xpath(table: $this->table());

		$this->assertSame(expected: '[0..25000]', actual: $xpath->evaluate(expression: 'string(//d:rule[1]/d:inputEntry[2]/d:text)'));
		$this->assertSame(expected: '-', actual: $xpath->evaluate(expression: 'string(//d:rule[2]/d:inputEntry[2]/d:text)'));
		$this->assertSame(expected: '"waarschuwing"', actual: $xpath->evaluate(expression: 'string(//d:rule[1]/d:outputEntry/d:text)'));
		$this->assertSame(expected: 'altijd', actual: $xpath->evaluate(expression: 'string(//d:rule[2]/d:description)'));
		$this->assertSame(expected: '"bestuursdwang","waarschuwing"', actual: $xpath->evaluate(expression: 'string(//d:output/d:outputValues/d:text)'));

	}//end testCellsAreUnaryTestsAndLiterals()

	/**
	 * The table's own JSON rides in extensionElements, so an import here can reproduce it exactly.
	 *
	 * @return void
	 */
	public function testTheRoundTripCopyIsTheTable(): void {
		$table = $this->table();
		$xpath = $this->xpath(table: $table);

		$copy = $xpath->evaluate(expression: 'string(/d:definitions/d:decision/d:extensionElements/o:table)');
		$this->assertSame(expected: $table, actual: json_decode(json: $copy, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR));

	}//end testTheRoundTripCopyIsTheTable()

	/**
	 * DMN's child order: description and extensionElements before the decision table.
	 *
	 * @return void
	 */
	public function testDecisionChildrenFollowTheSchemaOrder(): void {
		$xpath = $this->xpath(table: $this->table());

		$names = [];
		foreach ($xpath->query(expression: '/d:definitions/d:decision/*') as $child) {
			$names[] = $child->localName;
		}

		$this->assertSame(expected: ['description', 'extensionElements', 'decisionTable'], actual: $names);

	}//end testDecisionChildrenFollowTheSchemaOrder()

	/**
	 * FEEL literals for every scalar kind, quotes escaped.
	 *
	 * @return void
	 */
	public function testLiterals(): void {
		$this->assertSame(expected: 'null', actual: DmnTableWriter::literal(value: null));
		$this->assertSame(expected: 'true', actual: DmnTableWriter::literal(value: true));
		$this->assertSame(expected: 'false', actual: DmnTableWriter::literal(value: false));
		$this->assertSame(expected: '42', actual: DmnTableWriter::literal(value: 42));
		$this->assertSame(expected: '2.5', actual: DmnTableWriter::literal(value: 2.5));
		$this->assertSame(expected: '"zeg \"ja\""', actual: DmnTableWriter::literal(value: 'zeg "ja"'));

	}//end testLiterals()

	/**
	 * A whole float stays bare as PHP prints it, a backslash is escaped, and a list or
	 * object is written as JSON.
	 *
	 * @return void
	 */
	public function testLiteralsForWholeFloatsBackslashesAndLists(): void {
		$this->assertSame(expected: '3', actual: DmnTableWriter::literal(value: 3.0));
		$this->assertSame(expected: '"a\\\\b"', actual: DmnTableWriter::literal(value: 'a\\b'));
		$this->assertSame(expected: '["a",1]', actual: DmnTableWriter::literal(value: ['a', 1]));
		$this->assertSame(expected: '{"k":"é/x"}', actual: DmnTableWriter::literal(value: ['k' => 'é/x']));

	}//end testLiteralsForWholeFloatsBackslashesAndLists()

	/**
	 * A key that is not an XML name still gives valid ids.
	 *
	 * @return void
	 */
	public function testAKeyStartingWithADigitStillGivesAValidId(): void {
		$table        = $this->table();
		$table['key'] = '2026 tarieven';
		$xpath        = $this->xpath(table: $table);

		$this->assertSame(expected: 'd-2026-tarieven', actual: $xpath->evaluate(expression: 'string(/d:definitions/d:decision/@id)'));

	}//end testAKeyStartingWithADigitStillGivesAValidId()
}//end class
