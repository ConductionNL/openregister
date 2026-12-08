<?php

/**
 * The round-trip copy an export writes: read back only when it decodes, matched only when it exports.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/decision-table-dmn-interchange/spec.md#requirement-dmn-import-takes-the-subset-the-evaluator-runs-and-refuses-the-rest-by-name-req-dmnx-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Dmn\Interchange;

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnElements;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnExport;
use OCA\OpenRegister\Service\Dmn\Interchange\DmnRoundTripCopy;
use PHPUnit\Framework\TestCase;

/**
 * Direct tests for DmnRoundTripCopy::read() and ::matches().
 */
final class DmnRoundTripCopyTest extends TestCase {

	private const TABLE = [
		'key' => 'approve', 'name' => 'Approve', 'hitPolicy' => 'UNIQUE',
		'inputs' => [['name' => 'amount', 'type' => 'number']],
		'outputs' => [['name' => 'answer', 'type' => 'string']],
		'rules' => [['id' => 'r1', 'inputEntries' => ['< 100'], 'outputEntries' => ['yes']]],
	];

	private function copies(): DmnRoundTripCopy {
		return new DmnRoundTripCopy(export: new DmnExport(), dom: new DmnElements());
	}

	/**
	 * An extensionElements element holding the given inner XML.
	 */
	private static function extension(string $inner): DOMElement {
		$doc = new DOMDocument();
		$doc->loadXML(
			'<extensionElements xmlns="' . DmnExport::NS_DMN . '" xmlns:openregister="' . DmnExport::NS_EXTENSION . '"'
			. ' xmlns:other="urn:other">' . $inner . '</extensionElements>'
		);

		return $doc->documentElement;
	}

	/**
	 * The decision element of an exported table, parsed without layout whitespace.
	 *
	 * @param array<string, mixed> $table The table.
	 */
	private static function exportedDecision(array $table): DOMElement {
		$doc = new DOMDocument();
		$doc->preserveWhiteSpace = false;
		$doc->loadXML((new DmnExport())->export(table: $table));

		return $doc->getElementsByTagNameNS(DmnExport::NS_DMN, 'decision')->item(0);
	}

	public function testReadSkipsForeignElementsAndReturnsTheCopy(): void {
		$json = htmlspecialchars(json_encode(self::TABLE), ENT_XML1);
		$extension = self::extension(
			'<other:table>{"key":"not-ours"}</other:table><openregister:note>x</openregister:note>'
			. '<openregister:table>' . $json . '</openregister:table>'
		);

		self::assertSame(self::TABLE, $this->copies()->read(extension: $extension));
	}

	public function testReadAnswersNullWhenTheCopyIsNotJson(): void {
		$extension = self::extension('<openregister:table>{not json</openregister:table><openregister:table>{"key":"later"}</openregister:table>');

		self::assertNull($this->copies()->read(extension: $extension));
	}

	public function testReadSkipsACopyThatDecodesToAScalar(): void {
		$extension = self::extension('<openregister:table>42</openregister:table><openregister:table>{"key":"second"}</openregister:table>');

		self::assertSame(['key' => 'second'], $this->copies()->read(extension: $extension));
	}

	public function testReadAnswersNullWithoutACopy(): void {
		self::assertNull($this->copies()->read(extension: self::extension('<other:table>{}</other:table>')));
		self::assertNull($this->copies()->read(extension: self::extension('<openregister:table>"text"</openregister:table>')));
		self::assertNull($this->copies()->read(extension: self::extension('')));
	}

	public function testADecisionMatchesItsOwnCopy(): void {
		self::assertTrue($this->copies()->matches(decision: self::exportedDecision(table: self::TABLE), copy: self::TABLE));
	}

	public function testAnEditedDecisionNoLongerMatches(): void {
		$edited = self::TABLE;
		$edited['rules'][0]['outputEntries'] = ['no'];

		self::assertFalse($this->copies()->matches(decision: self::exportedDecision(table: $edited), copy: self::TABLE));
	}

	public function testARenamedDecisionNoLongerMatches(): void {
		$renamed = self::TABLE;
		$renamed['name'] = 'Approve later';

		self::assertFalse($this->copies()->matches(decision: self::exportedDecision(table: $renamed), copy: self::TABLE));
	}

	public function testADescriptionOnlyInTheFileNoLongerMatches(): void {
		$described = self::TABLE;
		$described['description'] = 'Edited in another modeler';

		self::assertFalse($this->copies()->matches(decision: self::exportedDecision(table: $described), copy: self::TABLE));
	}

	public function testACopyThatCannotBeExportedNeverMatches(): void {
		$broken = self::TABLE;
		$broken['note'] = "\xB1\x31";

		self::assertFalse($this->copies()->matches(decision: self::exportedDecision(table: self::TABLE), copy: $broken));
	}
}
