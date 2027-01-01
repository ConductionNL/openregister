<?php

/**
 * BpmnImportDocument
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service\Flow\Bpmn;

use DOMDocument;
use DOMXPath;
use OCA\OpenRegister\Exception\BpmnImportRefused;
use OCA\OpenRegister\Exception\BpmnSchemaInvalid;

/**
 * The uploaded BPMN file as a document the importer can read: parsed without
 * external entities, validated against the OMG schema set, and opened with an
 * xpath over every namespace the importer reads.
 *
 * @spec openspec/specs/flow-bpmn-interchange/spec.md
 */
final class BpmnImportDocument {
	/**
	 * Constructor.
	 *
	 * @param BpmnSchemaValidator $validator The vendored OMG schema set.
	 */
	public function __construct(
		private readonly BpmnSchemaValidator $validator,
	) {
	}//end __construct()

	/**
	 * Parse and validate the file, and open an xpath over it.
	 *
	 * 🔴 THE SCHEMA STEP COMES BEFORE THE MAPPING, NOT BESIDE IT: the caller maps
	 * only what this returns, so a document that is not BPMN never reaches it.
	 *
	 * @param string $xml The file.
	 *
	 * @return DOMXPath The xpath over the validated document.
	 *
	 * @throws BpmnImportRefused When the file cannot be read.
	 * @throws BpmnSchemaInvalid When the document is not valid BPMN 2.0.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	public function xpathOf(string $xml): DOMXPath {
		$document = $this->parse(xml: $xml);
		$this->validator->assertValid(document: $document);

		return $this->xpathFor(document: $document);
	}//end xpathOf()

	/**
	 * An xpath over the document with every namespace the importer reads.
	 *
	 * @param DOMDocument $document The validated document.
	 *
	 * @return DOMXPath The xpath.
	 *
	 * @spec openspec/specs/flow-bpmn-interchange/spec.md
	 */
	private function xpathFor(DOMDocument $document): DOMXPath {
		$xpath = new DOMXPath($document);
		$xpath->registerNamespace('bpmn', FlowBpmnExporter::NS_BPMN);
		$xpath->registerNamespace('bpmndi', FlowBpmnExporter::NS_BPMNDI);
		$xpath->registerNamespace('dc', FlowBpmnExporter::NS_DC);
		$xpath->registerNamespace(BpmnVocabulary::EXTENSION_PREFIX, BpmnVocabulary::EXTENSION_NS);

		return $xpath;
	}//end xpathFor()

	/**
	 * Parse the file, refusing one that is not XML.
	 *
	 * @param string $xml The file.
	 *
	 * @return DOMDocument The document.
	 *
	 * @throws BpmnImportRefused When it does not parse.
	 */
	private function parse(string $xml): DOMDocument {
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
}//end class
