<?php

/**
 * SchemaDocumentMemo: the schema documents getSchemaArray() has already rendered in this process.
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

use Closure;

/**
 * Remembers rendered schema documents per process, keyed on a fingerprint of the fields they are rendered from.
 *
 * A save reads a schema's properties and required list several times. The
 * document is kept under a fingerprint of every field it is rendered from, so a
 * changed schema, however it was changed, never reads a stale document. Arrays
 * are copied on write, so a caller that changes its copy does not change the
 * remembered one. When the memo is full it starts over, so a long process never
 * holds more than LIMIT documents.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
final class SchemaDocumentMemo
{

	/**
	 * How many schema documents the memo holds before it starts over.
	 *
	 * @var int
	 */
	public const LIMIT = 64;

	/**
	 * Rendered schema documents, keyed on their fields' fingerprint.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $documents = [];

	/**
	 * The remembered document for these fields, rendering and keeping it on the first ask.
	 *
	 * Fields that do not encode as JSON have no fingerprint: their document is
	 * rendered every time and never kept.
	 *
	 * @param array<int, mixed>               $fields Every value the document is rendered from.
	 * @param Closure(): array<string, mixed> $render Renders the document.
	 *
	 * @return array<string, mixed> The document.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function document(array $fields, Closure $render): array {
		$fingerprint = json_encode($fields);
		if ($fingerprint === false) {
			return $render();
		}

		$key = hash('xxh128', $fingerprint);
		if (isset(self::$documents[$key]) === false) {
			self::keep(key: $key, document: $render());
		}

		return self::$documents[$key];
	}//end document()

	/**
	 * Keep a document under its key, emptying the memo first when it is full.
	 *
	 * @param string               $key      The fingerprint hash.
	 * @param array<string, mixed> $document The rendered document.
	 *
	 * @return void
	 */
	private static function keep(string $key, array $document): void {
		if (count(self::$documents) >= self::LIMIT) {
			self::$documents = [];
		}

		self::$documents[$key] = $document;
	}//end keep()

	/**
	 * How many documents the memo holds now.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function size(): int {
		return count(self::$documents);
	}//end size()

	/**
	 * Forget every remembered document.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	public function forget(): void {
		self::$documents = [];
	}//end forget()
}//end class
