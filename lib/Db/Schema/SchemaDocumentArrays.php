<?php

/**
 * SchemaDocumentArrays: a schema's JSON Schema document as an array, rendered once per content.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use OCA\OpenRegister\Db\Schema as SchemaEntity;
use OCP\IURLGenerator;

/**
 * Remembers rendered schema documents per process, keyed on a fingerprint of their source fields.
 *
 * A save reads the schema's properties and required list several times; each
 * read used to render the whole document and round-trip it through JSON. The
 * key covers every field the document is built from, so a changed schema,
 * however it was changed, never reads a stale document. Arrays are copied on
 * write, so a caller that changes its copy does not change the remembered one.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
final class SchemaDocumentArrays {
	/**
	 * How many documents are remembered before the memo starts over.
	 *
	 * @var int
	 */
	private const LIMIT = 64;

	/**
	 * Rendered documents, keyed on their fields' fingerprint.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $documents = [];

	/**
	 * The document as `json_decode(json_encode($schema->getSchemaObject($urls)), true)` gives it.
	 *
	 * @param SchemaEntity       $schema The schema.
	 * @param IURLGenerator      $urls   The URL generator for URLs in the schema.
	 * @param array<int, mixed>  $fields Every field the document is rendered from.
	 *
	 * @return array<string, mixed> The document.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function of(SchemaEntity $schema, IURLGenerator $urls, array $fields): array {
		$fingerprint = json_encode([$urls->getBaseUrl(), $fields]);
		// A subclass may render its own document from the same fields; it is not remembered.
		if ($fingerprint === false || get_class($schema) !== SchemaEntity::class) {
			return $this->rendered(schema: $schema, urls: $urls);
		}

		$key = hash('xxh128', $fingerprint);
		if (isset(self::$documents[$key]) === false) {
			$this->remember(key: $key, document: $this->rendered(schema: $schema, urls: $urls));
		}

		return self::$documents[$key];
	}//end of()

	/**
	 * The schema object round-tripped through JSON.
	 *
	 * @param SchemaEntity  $schema The schema.
	 * @param IURLGenerator $urls   The URL generator.
	 *
	 * @return array<string, mixed> The document.
	 */
	private function rendered(SchemaEntity $schema, IURLGenerator $urls): array {
		return (array) json_decode(json_encode($schema->getSchemaObject($urls)), associative: true);
	}//end rendered()

	/**
	 * Keep a document, starting over when the memo is full.
	 *
	 * @param string               $key      The fingerprint.
	 * @param array<string, mixed> $document The document.
	 *
	 * @return void
	 */
	private function remember(string $key, array $document): void {
		if (count(self::$documents) >= self::LIMIT) {
			self::$documents = [];
		}

		self::$documents[$key] = $document;
	}//end remember()
}//end class
