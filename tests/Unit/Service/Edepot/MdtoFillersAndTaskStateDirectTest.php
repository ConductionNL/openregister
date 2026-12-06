<?php

/**
 * MDTO fill helpers, the task-state rule and two small readers, called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Edepot
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Service\Edepot\MdtoBegrip;
use OCA\OpenRegister\Service\Edepot\MdtoDocumentWriter;
use OCA\OpenRegister\Service\Edepot\MdtoVerwijzing;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace;
use OCA\OpenRegister\Service\Task\TaskStateRules;
use PHPUnit\Framework\TestCase;

/**
 * MdtoDocumentWriter::fillBegrip/fillVerwijzing, TaskStateRules::normalise and ExampleSetProofPlace::pathOf.
 *
 * @spec openspec/specs/edepot-transfer/spec.md
 */
class MdtoFillersAndTaskStateDirectTest extends TestCase {
	private DOMDocument $dom;

	private DOMElement $host;

	protected function setUp(): void {
		parent::setUp();
		$this->dom = new DOMDocument();
		$this->host = $this->dom->createElementNS(MdtoDocumentWriter::MDTO_NAMESPACE, 'mdto:host');
		$this->dom->appendChild($this->host);
	}

	/**
	 * The text of every element under the host, as path => text, in document order.
	 *
	 * @return array<string, string>
	 */
	private function texts(): array {
		$xpath = new DOMXPath($this->dom);
		$xpath->registerNamespace('mdto', MdtoDocumentWriter::MDTO_NAMESPACE);
		$texts = [];
		foreach ($xpath->query('//mdto:host//*[not(*)]') ?: [] as $leaf) {
			$path = [];
			for ($node = $leaf; $node !== $this->host; $node = $node->parentNode) {
				array_unshift($path, $node->localName);
			}

			$texts[implode('/', $path)] = $leaf->textContent;
		}

		return $texts;
	}

	public function testAVerwijzingWithKenmerkAndBronIsIdentified(): void {
		(new MdtoDocumentWriter())->fillVerwijzing($this->host, new MdtoVerwijzing('Gemeente Zuiddrecht', 'gm0001', 'CBS'));

		$this->assertSame([
			'verwijzingNaam'                                => 'Gemeente Zuiddrecht',
			'verwijzingIdentificatie/identificatieKenmerk'  => 'gm0001',
			'verwijzingIdentificatie/identificatieBron'     => 'CBS',
		], $this->texts());
	}

	public function testAVerwijzingWithoutBothKenmerkAndBronIsOnlyNamed(): void {
		$writer = new MdtoDocumentWriter();
		$writer->fillVerwijzing($this->host, new MdtoVerwijzing('Alleen naam'));
		$writer->fillVerwijzing($this->host, new MdtoVerwijzing('Kenmerk zonder bron', 'k1'));
		$writer->fillVerwijzing($this->host, new MdtoVerwijzing('Bron zonder kenmerk', null, 'CBS'));
		$writer->fillVerwijzing($this->host, new MdtoVerwijzing('Lege kenmerk', '', 'CBS'));

		$names = $this->dom->getElementsByTagNameNS(MdtoDocumentWriter::MDTO_NAMESPACE, 'verwijzingNaam');
		$this->assertSame(4, $names->length);
		$this->assertSame(0, $this->dom->getElementsByTagNameNS(MdtoDocumentWriter::MDTO_NAMESPACE, 'verwijzingIdentificatie')->length);
	}

	public function testABegripCarriesLabelCodeAndItsList(): void {
		(new MdtoDocumentWriter())->fillBegrip($this->host, new MdtoBegrip('Openbaar', 'Openbaarheid', 'O'));

		$this->assertSame([
			'begripLabel'                               => 'Openbaar',
			'begripCode'                                => 'O',
			'begripBegrippenlijst/verwijzingNaam'       => 'Openbaarheid',
		], $this->texts());
	}

	public function testABegripWithoutCodeLeavesTheCodeOut(): void {
		$writer = new MdtoDocumentWriter();
		$writer->fillBegrip($this->host, new MdtoBegrip('Vernietigen', 'Waardering'));
		$this->assertSame(['begripLabel' => 'Vernietigen', 'begripBegrippenlijst/verwijzingNaam' => 'Waardering'], $this->texts());

		$this->setUp();
		$writer->fillBegrip($this->host, new MdtoBegrip('Vernietigen', 'Waardering', ''));
		$this->assertArrayNotHasKey('begripCode', $this->texts());
	}

	public function testTaskStatesNormaliseToCmmnStateAndOutcome(): void {
		$this->assertSame(['state' => 'active', 'outcome' => null], TaskStateRules::normalise(' active '));
		$this->assertSame(['state' => 'enabled', 'outcome' => null], TaskStateRules::normalise('open'));
		$this->assertSame(['state' => 'enabled', 'outcome' => 'reopened'], TaskStateRules::normalise('reopen'));
		$this->assertSame(['state' => 'available', 'outcome' => null], TaskStateRules::normalise('pending', ['pending', 'open']));
	}

	public function testAStatusOutsideTheDeclaredVocabularyIsRefused(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage("Unmapped task status 'open': the declared source vocabulary does not define it");

		TaskStateRules::normalise('open', ['pending']);
	}

	public function testAnUnknownStatusIsRefusedNotDefaulted(): void {
		$this->expectException(TaskValidationException::class);
		$this->expectExceptionMessage("Unmapped task status 'someday': it is in no known fleet vocabulary and is refused, not defaulted.");

		TaskStateRules::normalise('someday');
	}

	public function testAProofPlaceNamesTheDottedPathOfAKey(): void {
		$this->assertSame('contact.address.0', (new ExampleSetProofPlace([], 'contact.address'))->pathOf(0));
		$this->assertSame('title', (new ExampleSetProofPlace([], ''))->pathOf('title'));
	}
}
