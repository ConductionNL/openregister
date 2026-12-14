<?php

/**
 * SearchSnippetAttacher — `@self.snippet` on the rows of a search that asked `_snippet=true`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use JsonSerializable;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Throwable;

/**
 * Adds the matched passage to each row of a paginated search, only when asked.
 *
 * 🔑 WITHOUT `_snippet=true` NOTHING CHANGES. The result is returned as it came,
 * rows and all, so ZKN-CONTENT-003's row shape holds for every caller that does
 * not ask.
 *
 * 🔑 THE PASSAGE COMES FROM THE ROW ITSELF. A row is serialised the way the
 * response would serialise it (after `_fields`, write-only redaction and
 * property read rules), and the snippet is taken from those values only, so it
 * can never quote what the row does not already show. On top of that the
 * schema's definitions keep a write-only or encrypted property out, and a row
 * whose schema cannot be read gets no snippet (fail closed).
 *
 * 🔑 A CONTENT HIT QUOTES A CLEAN, PUBLISHED COPY ONLY. A row the content
 * search found through a file (`@self.matchedFileId`) and that has no
 * property passage asks {@see ContentSnippetFinder}, which quotes only an
 * anonymised copy whose stored verdict is `clean`, that is published and
 * that the caller may read. Without a finder (or for any other content hit)
 * the row gets no snippet.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final class SearchSnippetAttacher {

	/**
	 * The request flag.
	 *
	 * @var string
	 */
	public const FLAG = '_snippet';

	/**
	 * Schema property definitions by schema id; null when the schema could not be read.
	 *
	 * @var array<string, array<string, array<string, mixed>>|null>
	 */
	private array $properties = [];

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface     $schemas  Where a row's schema definitions are read.
	 * @param SnippetBuilder            $snippets Builds the passage under the safety rules.
	 * @param ContentSnippetFinder|null $content  Quotes a content hit from a clean published copy; null quotes none.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly SnippetBuilder $snippets = new SnippetBuilder(),
		private readonly ?ContentSnippetFinder $content = null,
	) {
	}//end __construct()

	/**
	 * Whether a query asks for snippets: `_snippet` true, `"true"` or `"1"`, and a search term.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return bool True when snippets are wanted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public static function asked(array $query): bool {
		$enabled = self::isOn(flag: ($query[self::FLAG] ?? false));

		return $enabled === true && is_string($query['_search'] ?? null) === true && trim($query['_search']) !== '';
	}//end asked()

	/**
	 * Whether a `_snippet` flag is on: true, 1, `"true"` or `"1"`.
	 *
	 * @param mixed $flag The flag's value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	private static function isOn(mixed $flag): bool {
		return $flag === true || $flag === 1 || (is_string($flag) === true && in_array(strtolower($flag), ['true', '1'], true) === true);
	}//end isOn()

	/**
	 * The result with `@self.snippet` on every row that has a quotable match; unchanged when not asked.
	 *
	 * @param array<string, mixed> $result The paginated search result.
	 * @param array<string, mixed> $query  The search query.
	 *
	 * @return array<string, mixed> The result.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function attach(array $result, array $query): array {
		if (self::asked(query: $query) === false || is_array($result['results'] ?? null) === false) {
			return $result;
		}

		$search = trim((string) $query['_search']);
		foreach ($result['results'] as $key => $row) {
			$result['results'][$key] = $this->withSnippet(row: $row, search: $search);
		}

		return $result;
	}//end attach()

	/**
	 * One row, serialised, with its snippet when one may be quoted.
	 *
	 * @param mixed  $row    The row: an entity or its array.
	 * @param string $search The search term.
	 *
	 * @return mixed The row as an array, or as it came when it is neither.
	 */
	private function withSnippet(mixed $row, string $search): mixed {
		if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return $row;
		}

		$snippet = $this->snippetFor(row: $row, search: $search);
		if ($snippet !== null) {
			$row['@self']['snippet'] = $snippet;
		}

		return $row;
	}//end withSnippet()

	/**
	 * The snippet of one serialised row: from its own properties, else from its files' text.
	 *
	 * @param array<string, mixed> $row    The row.
	 * @param string               $search The search term.
	 *
	 * @return array<string, mixed>|null The snippet, or null when nothing may be quoted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	private function snippetFor(array $row, string $search): ?array {
		$properties = $this->propertiesOf(schema: ($row['@self']['schema'] ?? null));
		if ($properties === null) {
			return null;
		}

		$values = $row;
		unset($values['@self']);

		return $this->snippets->forProperty(search: $search, object: $values, properties: $properties)
			?? $this->contentSnippet(search: $search, row: $row);
	}//end snippetFor()

	/**
	 * The snippet from a row's file text, or null when no content finder is wired.
	 *
	 * @param string               $search The search term.
	 * @param array<string, mixed> $row    The row.
	 *
	 * @return array<string, mixed>|null The snippet.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	private function contentSnippet(string $search, array $row): ?array {
		if ($this->content === null) {
			return null;
		}

		return $this->content->find(search: $search, row: $row);
	}//end contentSnippet()

	/**
	 * The property definitions of a row's schema, read once per schema; null when unknown or unreadable.
	 *
	 * @param mixed $schema The row's `@self.schema`: an id, a slug, or an extended schema with an `id`.
	 *
	 * @return array<string, array<string, mixed>>|null The definitions in schema order.
	 */
	private function propertiesOf(mixed $schema): ?array {
		$schema = self::idOf(schema: $schema);
		if (self::isSchemaId(id: $schema) === false) {
			return null;
		}

		$key = (string) $schema;
		if (array_key_exists($key, $this->properties) === false) {
			$this->properties[$key] = $this->readProperties(schema: $schema);
		}

		return $this->properties[$key];
	}//end propertiesOf()

	/**
	 * The id a row's `@self.schema` names: an extended schema's `id`, else the value itself.
	 *
	 * @param mixed $schema The row's `@self.schema`.
	 *
	 * @return mixed The id, slug, or whatever came.
	 */
	private static function idOf(mixed $schema): mixed {
		if (is_array($schema) === true) {
			return ($schema['id'] ?? null);
		}

		return $schema;
	}//end idOf()

	/**
	 * Whether a value can name a schema: an int, or a non-empty string.
	 *
	 * @param mixed $id The value.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true int|non-empty-string $id
	 */
	private static function isSchemaId(mixed $id): bool {
		return is_int($id) === true || (is_string($id) === true && $id !== '');
	}//end isSchemaId()

	/**
	 * The property definitions of one schema, or null when it cannot be read.
	 *
	 * @param int|string $schema The schema id or slug.
	 *
	 * @return array<string, array<string, mixed>>|null The definitions in schema order.
	 */
	private function readProperties(int|string $schema): ?array {
		try {
			$found = $this->schemas->find(id: $schema, _rbac: false, _multitenancy: false)->getProperties();
		} catch (Throwable $e) {
			return null;
		}

		return array_filter((array) $found, 'is_array');
	}//end readProperties()
}//end class
