<?php

/**
 * DMN 1.3 in: the subset the evaluator runs is taken, the rest refused by name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnImport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnImportColumns;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for DmnImport.
 */
class DmnImportTest extends TestCase {

	private function importer(): DmnImport {
		return new DmnImport(validator: new DecisionTableValidator(), export: new DmnExport());
	}

	/**
	 * The refusal reasons and elements of an import, joined.
	 *
	 * @param array{table: array<string, mixed>|null, report: \OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport} $result The import.
	 */
	private static function refusals(array $result): string {
		return implode("\n", array_map(static fn (array $r): string => $r['element'] . ': ' . $r['reason'], $result['report']->refusals()));
	}

	private static function minimal(string $tableAttributes = 'hitPolicy="UNIQUE"', string $extra = '', string $outputText = '"yes"', string $decisions = ''): string {
		return '<?xml version="1.0" encoding="UTF-8"?>'
			. '<definitions xmlns="https://www.omg.org/spec/DMN/20191111/MODEL/" id="d" name="d" namespace="urn:x">'
			. '<decision id="approve" name="Approve">' . $extra
			. '<decisionTable id="t" ' . $tableAttributes . '>'
			. '<input id="i1" label="amount"><inputExpression id="e1" typeRef="number"><text>amount</text></inputExpression></input>'
			. '<output id="o1" name="answer" typeRef="string"/>'
			. '<rule id="r1"><inputEntry id="c1"><text>&lt; 100</text></inputEntry><outputEntry id="c2"><text>' . $outputText . '</text></outputEntry></rule>'
			. '</decisionTable></decision>' . $decisions . '</definitions>';
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function tables(): array {
		$cases = [];
		foreach (DmnExportSchemaTest::tables() as $name => [$table]) {
			if ($table['rules'] !== []) {
				$cases[$name] = [$table];
			}
		}

		$cases['a set of values'] = [[
			'key' => 'carrier', 'name' => 'Carrier', 'hitPolicy' => 'FIRST',
			'inputs' => [['name' => 'country', 'type' => 'string']],
			'outputs' => [['name' => 'carrier', 'type' => 'string']],
			'rules' => [['id' => 'benelux', 'inputEntries' => ['in ("NL", "BE", "LU")'], 'outputEntries' => ['road']]],
		]];

		$cases['outputs that are lists'] = [[
			'key' => 'routing', 'name' => 'Routing', 'hitPolicy' => 'COLLECT',
			'inputs' => [['name' => 'topic', 'type' => 'string']],
			'outputs' => [['name' => 'teams']],
			'rules' => [['id' => 'a', 'inputEntries' => ['"parking"'], 'outputEntries' => [['mobility', 'enforcement']]]],
		]];

		return $cases;
	}

	/**
	 * An exported table imports back equal in key, name, hit policy, inputs, outputs and rules.
	 *
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#scenario-a-round-trip-reproduces-the-table
	 */
	#[DataProvider('tables')]
	public function testAnExportImportsBackExactly(array $table): void {
		$result = $this->importer()->import(xml: (new DmnExport())->export(table: $table));

		$this->assertSame('', self::refusals($result));
		$this->assertSame($table, $result['table']);
	}

	public function testACamundaModelerFileWithoutOurCopyImports(): void {
		$result = $this->importer()->import(xml: (string)file_get_contents(__DIR__ . '/fixtures/camunda-modeler-shipping.dmn'));

		$this->assertSame('', self::refusals($result));
		$this->assertSame([
			'key' => 'parcelCarrier',
			'name' => 'Parcel carrier',
			'hitPolicy' => 'FIRST',
			'inputs' => [['name' => 'weight', 'type' => 'number'], ['name' => 'country', 'type' => 'string']],
			'outputs' => [['name' => 'carrier', 'type' => 'string'], ['name' => 'days', 'type' => 'integer']],
			'rules' => [
				['id' => 'DecisionRule_light', 'inputEntries' => ['< 2', ''], 'outputEntries' => ['letterbox', 2], 'description' => 'Letterbox parcels'],
				['id' => 'DecisionRule_heavy', 'inputEntries' => ['>= 2', 'in ("NL", "BE")'], 'outputEntries' => ['freight', 3]],
			],
		], $result['table']);
		$this->assertSame('DMNDI', $result['report']->notes()[0]['element']);

		// The imported table decides as the modeler drew it.
		$answer = (new DecisionTableEvaluator())->evaluate(decisionTable: $result['table'], inputs: ['weight' => 5, 'country' => 'NL']);
		$this->assertSame(['carrier' => 'freight', 'days' => 3], $answer['outputs']);
	}

	public function testAnOutputTheEvaluatorCannotRunIsRefusedWithRuleAndColumn(): void {
		$result = $this->importer()->import(xml: self::minimal(outputText: 'amount * 2'));

		$this->assertNull($result['table']);
		$this->assertStringContainsString('rule r1, output answer: "amount * 2" is FEEL the evaluator cannot run', self::refusals($result));
	}

	public function testAnInputTheEvaluatorCannotRunIsRefusedAsASaveWould(): void {
		$xml    = str_replace('&lt; 100', 'date and time("2026-01-01T00:00:00") &lt; amount', self::minimal());
		$result = $this->importer()->import(xml: $xml);

		$this->assertNull($result['table']);
		$this->assertStringContainsString('decisionTable: ', self::refusals($result));
		$this->assertStringContainsString('r1', self::refusals($result));
	}

	/**
	 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
	 */
	public function testAnAggregationIsRefusedByName(): void {
		$result = $this->importer()->import(xml: self::minimal(tableAttributes: 'hitPolicy="COLLECT" aggregation="SUM"'));

		$this->assertNull($result['table']);
		$this->assertStringContainsString('decisionTable@aggregation: COLLECT with aggregation SUM', self::refusals($result));
	}

	public function testAHitPolicyOutsideTheEvaluatorIsRefused(): void {
		$result = $this->importer()->import(xml: self::minimal(tableAttributes: 'hitPolicy="RULE ORDER"'));

		$this->assertNull($result['table']);
		$this->assertStringContainsString('decisionTable@hitPolicy', self::refusals($result));
	}

	public function testTwoDecisionsNeedANamedOne(): void {
		$second = '<decision id="reject" name="Reject"><decisionTable id="t2"><input id="x"><inputExpression id="xe" typeRef="string"><text>a</text></inputExpression></input><output id="xo" name="b"/></decisionTable></decision>';
		$xml    = self::minimal(decisions: $second);

		$unnamed = $this->importer()->import(xml: $xml);
		$this->assertNull($unnamed['table']);
		$this->assertStringContainsString('holds 2 decisions (approve, reject); name the one to import', self::refusals($unnamed));

		$named = $this->importer()->import(xml: $xml, decision: 'Approve');
		$this->assertSame('', self::refusals($named));
		$this->assertSame('approve', $named['table']['key']);
		$this->assertSame('decision#reject', $named['report']->notes()[0]['element']);

		$unknown = $this->importer()->import(xml: $xml, decision: 'nope');
		$this->assertStringContainsString('No decision has the id or name "nope"', self::refusals($unknown));
	}

	public function testConstructsOutsideTheSubsetAreRefusedNotDropped(): void {
		$xml = str_replace(
			'</decision>',
			'</decision><inputData id="applicant" name="Applicant"/>',
			self::minimal(extra: '<informationRequirement id="ir"><requiredInput href="#applicant"/></informationRequirement>')
		);
		$result = $this->importer()->import(xml: $xml);

		$this->assertNull($result['table']);
		$this->assertStringContainsString('inputData#applicant', self::refusals($result));
		$this->assertStringContainsString('informationRequirement#ir', self::refusals($result));
	}

	public function testADocumentTypeIsRefusedSoNoEntityIsResolved(): void {
		$xml    = '<?xml version="1.0"?><!DOCTYPE definitions [<!ENTITY x SYSTEM "file:///etc/passwd">]>' . substr(self::minimal(outputText: '&x;'), strlen('<?xml version="1.0" encoding="UTF-8"?>'));
		$result = $this->importer()->import(xml: $xml);

		$this->assertNull($result['table']);
		$this->assertSame('DOCTYPE', $result['report']->refusals()[0]['element']);
	}

	public function testNotDmnIsRefused(): void {
		$this->assertStringContainsString('document: The file is not well-formed XML', self::refusals($this->importer()->import(xml: '<definitions')));
		$this->assertStringContainsString('Not a DMN 1.3 document', self::refusals($this->importer()->import(xml: '<definitions xmlns="http://www.omg.org/spec/DMN/20151101/dmn.xsd"/>')));
	}

	public function testATableEditedElsewhereIsReadFromTheElementsNotTheStaleCopy(): void {
		$table = DmnExportSchemaTest::tables()['FIRST'][0];
		$xml   = (new DmnExport())->export(table: $table);
		$xml   = str_replace('<text>"waarschuwing"</text>', '<text>"aanschrijving"</text>', $xml);

		$result = $this->importer()->import(xml: $xml);

		$this->assertSame('', self::refusals($result));
		$this->assertSame('aanschrijving', $result['table']['rules'][0]['outputEntries'][0]);
		$this->assertSame('extensionElements', $result['report']->notes()[0]['element']);
	}

	public function testFeelLiterals(): void {
		$this->assertSame(['ok' => true, 'value' => 'say "hi"'], DmnImportColumns::parseLiteral('"say \"hi\""'));
		$this->assertSame(['ok' => true, 'value' => -12], DmnImportColumns::parseLiteral('-12'));
		$this->assertSame(['ok' => true, 'value' => 2500.5], DmnImportColumns::parseLiteral('2500.5'));
		$this->assertSame(['ok' => true, 'value' => false], DmnImportColumns::parseLiteral('false'));
		$this->assertSame(['ok' => true, 'value' => null], DmnImportColumns::parseLiteral(''));
		$this->assertFalse(DmnImportColumns::parseLiteral('date("2026-01-01")')['ok']);
		$this->assertFalse(DmnImportColumns::parseLiteral('a.b')['ok']);
	}

	public function testATableWithoutRulesIsRefusedAsASaveWould(): void {
		$table  = DmnExportSchemaTest::tables()['no rules, no description'][0];
		$result = $this->importer()->import(xml: (new DmnExport())->export(table: $table));

		$this->assertNull($result['table']);
		$this->assertStringContainsString('no rules', self::refusals($result));
	}

	public function testAListOfTestsThatAreNotValuesIsRefused(): void {
		$result = $this->importer()->import(xml: str_replace('&lt; 100', '&lt; 10, &gt; 90', self::minimal()));

		$this->assertNull($result['table']);
		$this->assertStringContainsString('rule r1, input 1: "< 10, > 90" is a list of tests', self::refusals($result));
	}

	public function testAListInsideBracketsOrQuotesIsOneTest(): void {
		$xml    = str_replace('&lt; 100', '[1..10]', self::minimal());
		$result = $this->importer()->import(xml: $xml);
		$this->assertSame('[1..10]', $result['table']['rules'][0]['inputEntries'][0]);

		$xml    = str_replace(['typeRef="number"', '&lt; 100'], ['typeRef="string"', '"a, b"'], self::minimal());
		$result = $this->importer()->import(xml: $xml);
		$this->assertSame('"a, b"', $result['table']['rules'][0]['inputEntries'][0]);
	}
}
