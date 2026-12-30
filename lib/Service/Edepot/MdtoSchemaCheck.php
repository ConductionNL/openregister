<?php

/**
 * OpenRegister MDTO Schema Check
 *
 * Validates an MDTO document against the vendored MDTO-XML 1.0.1 XSD and
 * returns libxml's error lines.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use DOMDocument;
use OCA\OpenRegister\Service\Archival\MdtoElementCatalogue;

/**
 * Checks an MDTO document against the vendored XSD.
 *
 * Validation reads the schema's contents and uses `schemaValidateSource()`,
 * for the reason {@see MdtoXmlGenerator} documents. The schema is read once
 * per instance.
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
 */
class MdtoSchemaCheck {

	/**
	 * The vendored schema's contents, read once.
	 *
	 * @var string|null
	 */
	private ?string $schema = null;

	/**
	 * Validate the document against the vendored XSD.
	 *
	 * @param DOMDocument|null $document The document; null when the element is detached.
	 *
	 * @return list<string> libxml's error lines; empty when valid.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-an-app-may-add-xsd-valid-elements-to-a-records-mdto-document
	 */
	public function errors(?DOMDocument $document): array {
		if ($document === null) {
			return ['the element is detached from its document'];
		}

		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$valid  = $document->schemaValidateSource($this->schemaSource());
		$errors = array_map(static fn (object $error): string => trim($error->message), libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return $this->failures(valid: $valid, errors: $errors);
	}//end errors()

	/**
	 * The vendored schema's contents, read on first use.
	 *
	 * @return string The XSD text.
	 */
	private function schemaSource(): string {
		if ($this->schema === null) {
			$this->schema = (string)file_get_contents(MdtoElementCatalogue::XSD_PATH);
		}

		return $this->schema;
	}//end schemaSource()

	/**
	 * The error lines of a validation: none when valid, and never none when invalid.
	 *
	 * @param bool         $valid  What schemaValidateSource returned.
	 * @param list<string> $errors libxml's error lines.
	 *
	 * @return list<string> The errors; empty when valid.
	 */
	private function failures(bool $valid, array $errors): array {
		if ($valid === true) {
			return [];
		}

		if ($errors === []) {
			return ['schemaValidateSource returned false without an error'];
		}

		return $errors;
	}//end failures()
}//end class
