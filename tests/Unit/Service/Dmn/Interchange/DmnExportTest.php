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
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-stored-decision-table-exports-to-dmn-13-xml-req-dmnx-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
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
		$this->assertTrue($doc->loadXML((new DmnExport())->export(table: $table)));
		$xpath = new DOMXPath($doc);
		$xpath->registerNamespace('d', DmnExport::NS_DMN);
		$xpath->registerNamespace('o', DmnExport::NS_EXTENSION);

		return $xpath;

	}//end xpath()

	/**
	 * The structure: one decision, one table, the columns and one rule per stored rule.
	 *
	 * @return void
	 */
	public function testOneDecisionOneTableAndTheColumns(): void {
		$xpath = $this->xpath(table: $this->table());

		$this->assertSame(1, $xpath->query('/d:definitions/d:decision')->length);
		$this->assertSame('enforcement-intervention', $xpath->evaluate('string(/d:definitions/d:decision/@id)'));
		$this->assertSame('Handhavingsinterventie', $xpath->evaluate('string(/d:definitions/d:decision/@name)'));
		$this->assertSame(2, $xpath->query('//d:decisionTable/d:input')->length);
		$this->assertSame(1, $xpath->query('//d:decisionTable/d:output')->length);
		$this->assertSame(2, $xpath->query('//d:decisionTable/d:rule')->length);
		$this->assertSame('number', $xpath->evaluate('string(//d:input[2]/d:inputExpression/@typeRef)'));
		$this->assertSame('bedrag', $xpath->evaluate('string(//d:input[2]/d:inputExpression/d:text)'));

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

		$this->assertSame($policy, $xpath->evaluate('string(//d:decisionTable/@hitPolicy)'));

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

		$this->assertSame('[0..25000]', $xpath->evaluate('string(//d:rule[1]/d:inputEntry[2]/d:text)'));
		$this->assertSame('-', $xpath->evaluate('string(//d:rule[2]/d:inputEntry[2]/d:text)'));
		$this->assertSame('"waarschuwing"', $xpath->evaluate('string(//d:rule[1]/d:outputEntry/d:text)'));
		$this->assertSame('altijd', $xpath->evaluate('string(//d:rule[2]/d:description)'));
		$this->assertSame('"bestuursdwang","waarschuwing"', $xpath->evaluate('string(//d:output/d:outputValues/d:text)'));

	}//end testCellsAreUnaryTestsAndLiterals()

	/**
	 * The table's own JSON rides in extensionElements, so an import here can reproduce it exactly.
	 *
	 * @return void
	 */
	public function testTheRoundTripCopyIsTheTable(): void {
		$table = $this->table();
		$xpath = $this->xpath(table: $table);

		$copy = $xpath->evaluate('string(/d:definitions/d:decision/d:extensionElements/o:table)');
		$this->assertSame($table, json_decode($copy, true, 512, JSON_THROW_ON_ERROR));

	}//end testTheRoundTripCopyIsTheTable()

	/**
	 * DMN's child order: description and extensionElements before the decision table.
	 *
	 * @return void
	 */
	public function testDecisionChildrenFollowTheSchemaOrder(): void {
		$xpath = $this->xpath(table: $this->table());

		$names = [];
		foreach ($xpath->query('/d:definitions/d:decision/*') as $child) {
			$names[] = $child->localName;
		}

		$this->assertSame(['description', 'extensionElements', 'decisionTable'], $names);

	}//end testDecisionChildrenFollowTheSchemaOrder()

	/**
	 * FEEL literals for every scalar kind, quotes escaped.
	 *
	 * @return void
	 */
	public function testLiterals(): void {
		$this->assertSame('null', DmnExport::literal(value: null));
		$this->assertSame('true', DmnExport::literal(value: true));
		$this->assertSame('false', DmnExport::literal(value: false));
		$this->assertSame('42', DmnExport::literal(value: 42));
		$this->assertSame('2.5', DmnExport::literal(value: 2.5));
		$this->assertSame('"zeg \"ja\""', DmnExport::literal(value: 'zeg "ja"'));

	}//end testLiterals()

	/**
	 * A key that is not an XML name still gives valid ids.
	 *
	 * @return void
	 */
	public function testAKeyStartingWithADigitStillGivesAValidId(): void {
		$table        = $this->table();
		$table['key'] = '2026 tarieven';
		$xpath        = $this->xpath(table: $table);

		$this->assertSame('d-2026-tarieven', $xpath->evaluate('string(/d:definitions/d:decision/@id)'));

	}//end testAKeyStartingWithADigitStillGivesAValidId()
}//end class
