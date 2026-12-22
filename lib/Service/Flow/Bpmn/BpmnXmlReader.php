<?php

/**
 * BpmnXmlReader: reads a BPMN file into a DOM document and an xpath over the namespaces the importer reads.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Bpmn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Bpmn;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Exception\BpmnImportRefused;

/**
 * The XML half of the BPMN import.
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */
class BpmnXmlReader {

	/**
	 * Parse the file, refusing one that is not XML.
	 *
	 * @param string $xml The file.
	 *
	 * @return DOMDocument The document.
	 *
	 * @throws BpmnImportRefused When it does not parse.
	 */
	public function parse(string $xml): DOMDocument {
		if (trim($xml) === '') {
			throw new BpmnImportRefused(message: 'The file is empty.');
		}

		$document = new DOMDocument();
		$errors = $this->loadQuietly(document: $document, xml: $xml);
		if ($errors !== null) {
			throw new BpmnImportRefused(message: sprintf('The file could not be read: %s', $this->firstError(errors: $errors)));
		}

		return $document;
	}//end parse()

	/**
	 * Load the XML into the document with libxml's errors captured, not raised.
	 *
	 * 🔴 EXTERNAL ENTITIES STAY OFF. A BPMN file is somebody else's document,
	 * uploaded; parsing one with entity substitution on is an XXE read of the
	 * server's filesystem dressed as a process import.
	 *
	 * @param DOMDocument $document The empty document to load into.
	 * @param string      $xml      The file.
	 *
	 * @return array<int, \LibXMLError>|null The libxml errors when it did not load, null when it did.
	 */
	private function loadQuietly(DOMDocument $document, string $xml): ?array {
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$loaded = $document->loadXML($xml, LIBXML_NONET);
		$errors = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($loaded === false) {
			return $errors;
		}

		return null;
	}//end loadQuietly()

	/**
	 * The first libxml error's message, or a generic one when there is none.
	 *
	 * @param array<int, \LibXMLError> $errors The errors.
	 *
	 * @return string The message.
	 */
	private function firstError(array $errors): string {
		if ($errors === []) {
			return 'the document is not well-formed XML';
		}

		return trim((string)$errors[0]->message);
	}//end firstError()


	/**
	 * An xpath over the document with every namespace the importer reads.
	 *
	 * @param DOMDocument $document The validated document.
	 *
	 * @return DOMXPath The xpath.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public function xpathOf(DOMDocument $document): DOMXPath {
		$xpath = new DOMXPath($document);
		$xpath->registerNamespace('bpmn', FlowBpmnExporter::NS_BPMN);
		$xpath->registerNamespace('bpmndi', FlowBpmnExporter::NS_BPMNDI);
		$xpath->registerNamespace('dc', FlowBpmnExporter::NS_DC);
		$xpath->registerNamespace(BpmnVocabulary::EXTENSION_PREFIX, BpmnVocabulary::EXTENSION_NS);

		return $xpath;
	}//end xpathOf()
}//end class
