<?php

/**
 * The round-trip copy an export writes: read back, and whether the decision still matches it.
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
 * Tests for DmnRoundTripCopy.
 */
class DmnRoundTripCopyTest extends TestCase {

	private const NS_DMN = 'https://www.omg.org/spec/DMN/20191111/MODEL/';

	/**
	 * A small table with a description, one input, one output and one rule.
	 *
	 * @return array<string, mixed>
	 */
	private static function table(): array {
		return [
			'key' => 'approve',
			'name' => 'Approve',
			'description' => 'Small amounts pass',
			'hitPolicy' => 'UNIQUE',
			'inputs' => [['name' => 'amount', 'type' => 'number']],
			'outputs' => [['name' => 'answer', 'type' => 'string']],
			'rules' => [['id' => 'small', 'inputEntries' => ['< 100'], 'outputEntries' => ['yes']]],
		];
	}

	private function copy(): DmnRoundTripCopy {
		return new DmnRoundTripCopy(export: new DmnExport(), dom: new DmnElements());
	}

	/**
	 * Parses XML the way the import does: without layout whitespace.
	 */
	private static function parse(string $xml): DOMDocument {
		$doc = new DOMDocument();
		$doc->preserveWhiteSpace = false;
		self::assertTrue($doc->loadXML($xml, LIBXML_NONET));

		return $doc;
	}

	private static function first(DOMDocument $doc, string $namespace, string $name): DOMElement {
		$element = $doc->getElementsByTagNameNS($namespace, $name)->item(0);
		self::assertInstanceOf(DOMElement::class, $element);

		return $element;
	}

	/**
	 * An extensionElements element holding the given children, in a document of its own.
	 */
	private static function extension(string $children): DOMElement {
		$doc = self::parse(
			'<extensionElements xmlns="' . self::NS_DMN . '" xmlns:or="' . DmnExport::NS_EXTENSION . '" xmlns:x="urn:other">'
			. $children . '</extensionElements>'
		);

		return $doc->documentElement;
	}

	public function testReadsTheCopyAnExportWrote(): void {
		$doc = self::parse((new DmnExport())->export(table: self::table()));

		$this->assertSame(self::table(), $this->copy()->read(extension: self::first($doc, self::NS_DMN, 'extensionElements')));
	}

	public function testNoCopyWhenTheExtensionHoldsNoTable(): void {
		$this->assertNull($this->copy()->read(extension: self::extension('')));
	}

	public function testATableElementInAnotherNamespaceIsNotTheCopy(): void {
		$this->assertNull($this->copy()->read(extension: self::extension('<x:table>{"key":"a"}</x:table>')));
	}

	public function testAnotherElementInOurNamespaceIsNotTheCopy(): void {
		$this->assertNull($this->copy()->read(extension: self::extension('<or:note>{"key":"a"}</or:note>')));
	}

	public function testACopyThatIsNotJsonReadsAsNoCopy(): void {
		$this->assertNull($this->copy()->read(extension: self::extension('<or:table>{not json</or:table>')));
	}

	public function testACopyThatIsNotJsonStopsTheReadEvenWithALaterTable(): void {
		$this->assertNull($this->copy()->read(extension: self::extension('<or:table>{not json</or:table><or:table>{"key":"b"}</or:table>')));
	}

	public function testAJsonScalarIsSkippedAndTheNextTableIsRead(): void {
		$extension = self::extension('<or:table>5</or:table><or:table>{"key":"b"}</or:table>');

		$this->assertSame(['key' => 'b'], $this->copy()->read(extension: $extension));
	}

	public function testAJsonScalarAloneReadsAsNoCopy(): void {
		$this->assertNull($this->copy()->read(extension: self::extension('<or:table>"text"</or:table>')));
	}

	public function testAnUneditedDecisionMatchesItsCopy(): void {
		$doc = self::parse((new DmnExport())->export(table: self::table()));

		$this->assertTrue($this->copy()->matches(decision: self::first($doc, self::NS_DMN, 'decision'), copy: self::table()));
	}

	public function testLayoutWhitespaceDoesNotBreakTheMatch(): void {
		$xml = (new DmnExport())->export(table: self::table());
		$doc = self::parse(str_replace('><', ">\n    <", $xml));

		$this->assertTrue($this->copy()->matches(decision: self::first($doc, self::NS_DMN, 'decision'), copy: self::table()));
	}

	public function testAnEditedRuleNoLongerMatches(): void {
		$doc = self::parse((new DmnExport())->export(table: self::table()));
		foreach ($doc->getElementsByTagNameNS(self::NS_DMN, 'text') as $text) {
			if ($text->textContent === '"yes"') {
				$text->textContent = '"no"';
			}
		}

		$this->assertFalse($this->copy()->matches(decision: self::first($doc, self::NS_DMN, 'decision'), copy: self::table()));
	}

	public function testAnEditedDescriptionNoLongerMatches(): void {
		$doc = self::parse((new DmnExport())->export(table: self::table()));
		self::first($doc, self::NS_DMN, 'description')->textContent = 'Changed in another modeler';

		$this->assertFalse($this->copy()->matches(decision: self::first($doc, self::NS_DMN, 'decision'), copy: self::table()));
	}

	public function testARenamedDecisionNoLongerMatches(): void {
		$doc      = self::parse((new DmnExport())->export(table: self::table()));
		$decision = self::first($doc, self::NS_DMN, 'decision');
		$decision->setAttribute('name', 'Approve it');

		$this->assertFalse($this->copy()->matches(decision: $decision, copy: self::table()));
	}

	public function testAnotherDecisionIdNoLongerMatches(): void {
		$doc      = self::parse((new DmnExport())->export(table: self::table()));
		$decision = self::first($doc, self::NS_DMN, 'decision');
		$decision->setAttribute('id', 'approve2');

		$this->assertFalse($this->copy()->matches(decision: $decision, copy: self::table()));
	}

	public function testAnExtensionEditAloneStillMatches(): void {
		// Only id, name, description and the decision table count; the copy itself is not compared.
		$doc = self::parse((new DmnExport())->export(table: self::table()));
		self::first($doc, DmnExport::NS_EXTENSION, 'table')->textContent = '{}';

		$this->assertTrue($this->copy()->matches(decision: self::first($doc, self::NS_DMN, 'decision'), copy: self::table()));
	}

	public function testACopyThatNoLongerExportsDoesNotMatch(): void {
		$doc  = self::parse((new DmnExport())->export(table: self::table()));
		$copy = self::table();
		// Invalid UTF-8 makes the export's json_encode throw.
		$copy['name'] = "\xB1";

		$this->assertFalse($this->copy()->matches(decision: self::first($doc, self::NS_DMN, 'decision'), copy: $copy));
	}
}
