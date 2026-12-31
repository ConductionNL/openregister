<?php

/**
 * BpmnExportDocument: the XML document a flow is exported into, with the namespaces declared once.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Bpmn;

use OCA\OpenRegister\Service\Flow\Bpmn\BpmnExportDocument;
use OCA\OpenRegister\Service\Flow\Bpmn\BpmnVocabulary;
use OCA\OpenRegister\Service\Flow\Bpmn\FlowBpmnExporter;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BpmnExportDocument.
 */
class BpmnExportDocumentTest extends TestCase {

	/**
	 * The root is a bpmn:definitions element carrying the id and the extension target namespace.
	 *
	 * @return void
	 */
	public function testTheRootIsADefinitionsElementWithTheIdAndTheTargetNamespace(): void {
		$document = new BpmnExportDocument(definitionsId: 'Definitions_1');
		$root = $document->definitions;

		$this->assertSame(expected: 'bpmn:definitions', actual: $root->nodeName);
		$this->assertSame(expected: FlowBpmnExporter::NS_BPMN, actual: $root->namespaceURI);
		$this->assertSame(expected: 'Definitions_1', actual: $root->getAttribute('id'));
		$this->assertSame(expected: BpmnVocabulary::EXTENSION_NS, actual: $root->getAttribute('targetNamespace'));
		$this->assertSame(expected: $root, actual: $document->dom->documentElement);
	}//end testTheRootIsADefinitionsElementWithTheIdAndTheTargetNamespace()

	/**
	 * Every declared prefix is bound on the root, so child elements need no declarations of their own.
	 *
	 * @return void
	 */
	public function testEveryDeclaredPrefixIsBoundOnTheRoot(): void {
		$root = (new BpmnExportDocument(definitionsId: 'D'))->definitions;

		foreach (BpmnExportDocument::DECLARED as $prefix => $namespace) {
			$this->assertSame(expected: $namespace, actual: $root->lookupNamespaceURI($prefix), message: $prefix);
		}
	}//end testEveryDeclaredPrefixIsBoundOnTheRoot()

	/**
	 * An element is created in the namespace its prefix stands for, with or without text.
	 *
	 * @return void
	 */
	public function testAnElementIsCreatedInTheNamespaceItsPrefixStandsFor(): void {
		$document = new BpmnExportDocument(definitionsId: 'D');

		$task = $document->create(qualifiedName: 'bpmn:task');
		$label = $document->create(qualifiedName: 'bpmn:documentation', text: 'Checks the form');
		$bounds = $document->create(qualifiedName: 'dc:Bounds');

		$this->assertSame(expected: FlowBpmnExporter::NS_BPMN, actual: $task->namespaceURI);
		$this->assertSame(expected: '', actual: $task->textContent);
		$this->assertSame(expected: 'Checks the form', actual: $label->textContent);
		$this->assertSame(expected: FlowBpmnExporter::NS_DC, actual: $bounds->namespaceURI);
	}//end testAnElementIsCreatedInTheNamespaceItsPrefixStandsFor()

	/**
	 * An extension element is put in the extension namespace under the extension prefix.
	 *
	 * @return void
	 */
	public function testAnExtensionElementIsPutInTheExtensionNamespace(): void {
		$extension = (new BpmnExportDocument(definitionsId: 'D'))->extension(name: 'step', text: 'send-mail');

		$this->assertSame(expected: BpmnVocabulary::EXTENSION_PREFIX . ':step', actual: $extension->nodeName);
		$this->assertSame(expected: BpmnVocabulary::EXTENSION_NS, actual: $extension->namespaceURI);
		$this->assertSame(expected: 'send-mail', actual: $extension->textContent);
	}//end testAnExtensionElementIsPutInTheExtensionNamespace()

	/**
	 * The serialised document is UTF-8 XML with the root's namespace declarations.
	 *
	 * @return void
	 */
	public function testTheSerialisedDocumentIsUtf8XmlWithTheNamespaceDeclarations(): void {
		$xml = (string) (new BpmnExportDocument(definitionsId: 'D'))->dom->saveXML();

		$this->assertStringContainsString(needle: 'encoding="UTF-8"', haystack: $xml);
		$this->assertStringContainsString(needle: 'xmlns:bpmndi="' . FlowBpmnExporter::NS_BPMNDI . '"', haystack: $xml);
		$this->assertStringContainsString(needle: 'xmlns:dc="' . FlowBpmnExporter::NS_DC . '"', haystack: $xml);
	}//end testTheSerialisedDocumentIsUtf8XmlWithTheNamespaceDeclarations()

}//end class
