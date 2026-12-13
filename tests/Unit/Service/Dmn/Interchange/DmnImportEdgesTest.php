<?php

/**
 * DMN import edges: a decision without a table, an unnamed decision, no hit policy, and foreign table children.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use OCA\OpenRegister\Service\Dmn\DecisionTableValidator;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnImport;
use PHPUnit\Framework\TestCase;

/**
 * Edge cases of DmnImport::import() the main import test does not reach.
 */
final class DmnImportEdgesTest extends TestCase {

	/**
	 * @return array{table: array<string, mixed>|null, report: \OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport}
	 */
	private static function import(string $decision): array {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'
			. '<definitions xmlns="' . DmnExport::NS_DMN . '" xmlns:x="urn:x" id="d" name="d" namespace="urn:x">'
			. $decision . '</definitions>';

		return (new DmnImport(validator: new DecisionTableValidator(), export: new DmnExport()))->import(xml: $xml);
	}

	private static function table(string $attributes, string $extra = ''): string {
		return '<decisionTable id="t" ' . $attributes . '>' . $extra
			. '<input id="i1" label="amount"><inputExpression id="e1" typeRef="number"><text>amount</text></inputExpression></input>'
			. '<output id="o1" name="answer" typeRef="string"/>'
			. '<rule id="r1"><inputEntry id="c1"><text>&lt; 100</text></inputEntry><outputEntry id="c2"><text>"yes"</text></outputEntry></rule>'
			. '</decisionTable>';
	}

	/**
	 * The refusals of an import as `element: reason` lines.
	 *
	 * @param array{table: array<string, mixed>|null, report: \OCA\OpenRegister\Service\Dmn\Interchange\DmnMappingReport} $result The import.
	 *
	 * @return array<int, string>
	 */
	private static function refusals(array $result): array {
		return array_map(static fn (array $r): string => $r['element'] . ': ' . $r['reason'], $result['report']->refusals());
	}

	public function testADecisionWithoutADecisionTableIsRefusedByName(): void {
		$result = self::import('<decision id="approve" name="Approve"><literalExpression id="l"><text>1</text></literalExpression></decision>');

		self::assertNull($result['table']);
		self::assertContains('decision#approve: The decision holds no decision table.', self::refusals($result));
	}

	public function testAnUnnamedDecisionTakesItsIdAsName(): void {
		$result = self::import('<decision id="approve">' . self::table('hitPolicy="FIRST"') . '</decision>');

		self::assertSame([], self::refusals($result));
		self::assertSame('approve', $result['table']['key']);
		self::assertSame('approve', $result['table']['name']);
		self::assertSame('FIRST', $result['table']['hitPolicy']);
	}

	public function testATableWithoutAHitPolicyIsUnique(): void {
		$result = self::import('<decision id="approve" name="Approve">' . self::table('') . '</decision>');

		self::assertSame([], self::refusals($result));
		self::assertSame('UNIQUE', $result['table']['hitPolicy']);
	}

	public function testADescriptionAndExtensionsInsideTheTableAreIgnored(): void {
		$extra  = '<description>Shipping rules</description><extensionElements><x:hint>keep</x:hint></extensionElements>';
		$result = self::import('<decision id="approve" name="Approve">' . self::table('hitPolicy="UNIQUE"', $extra) . '</decision>');

		self::assertSame([], self::refusals($result));
		self::assertCount(1, $result['table']['rules']);
	}

	public function testAForeignElementInsideTheTableIsRefusedByName(): void {
		$extra  = '<annotation id="note1" name="note"/>';
		$result = self::import('<decision id="approve" name="Approve">' . self::table('hitPolicy="UNIQUE"', $extra) . '</decision>');

		$refusals = implode("\n", self::refusals($result));
		self::assertStringContainsString('Not part of the decision table the evaluator runs.', $refusals);
		self::assertStringContainsString('annotation', $refusals);
	}

	public function testAnEmptyFileIsNotWellFormed(): void {
		$result = (new DmnImport(validator: new DecisionTableValidator(), export: new DmnExport()))->import(xml: '  ');

		self::assertNull($result['table']);
		self::assertSame(['document: The file is not well-formed XML.'], self::refusals($result));
	}

	public function testARootInAnotherNamespaceIsNotDmn(): void {
		$result = (new DmnImport(validator: new DecisionTableValidator(), export: new DmnExport()))->import(xml: '<definitions xmlns="urn:other"/>');

		self::assertNull($result['table']);
		self::assertStringContainsString('this is definitions in urn:other', implode("\n", self::refusals($result)));
	}

	public function testADecisionDescriptionIsCarriedAndItsQuestionIsIgnored(): void {
		$decision = '<decision id="approve" name="Approve"><description> Approve small amounts </description>'
			. '<question>Approve?</question><allowedAnswers>yes or no</allowedAnswers>' . self::table('hitPolicy="UNIQUE"') . '</decision>';
		$result   = self::import($decision);

		self::assertSame([], self::refusals($result));
		self::assertSame('Approve small amounts', $result['table']['description']);
	}

	public function testASecondDecisionTableInADecisionIsRefused(): void {
		$result = self::import('<decision id="approve" name="Approve">' . self::table('hitPolicy="UNIQUE"') . self::table('hitPolicy="FIRST"') . '</decision>');

		self::assertNull($result['table']);
		self::assertContains('decisionTable#t: Only the decision table of a decision is imported.', self::refusals($result));
	}
}
