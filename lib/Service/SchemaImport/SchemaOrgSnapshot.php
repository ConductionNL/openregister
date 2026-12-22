<?php

/**
 * OpenRegister Schema Import — SchemaOrgSnapshot loader.
 *
 * Loads and indexes a bundled `schemaorg-current-https` JSON-LD release file
 * into a queryable model: classes (with subClassOf), properties (with
 * domainIncludes / rangeIncludes), and labels/comments. Pure parsing — the
 * file path is injected so unit tests can point at fixtures. Lazy + cached so
 * repeated lookups within a request parse once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Exception\SchemaImportException;

/**
 * Indexed view over a bundled Schema.org vocabulary release.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class SchemaOrgSnapshot {

	/**
	 * The Schema.org namespace IRI prefix.
	 *
	 * @var string
	 */
	public const NAMESPACE = 'https://schema.org/';

	/**
	 * Classes indexed by bare name: name => ['iri','label','comment','parent'].
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $classes = null;

	/**
	 * Properties indexed by bare name: name => ['iri','label','comment','domains','ranges'].
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private ?array $properties = null;

	/**
	 * Constructor.
	 *
	 * @param string $releaseFile The absolute path to the JSON-LD release file.
	 * @param string $version The snapshot version identifier.
	 */
	public function __construct(
		private readonly string $releaseFile,
		private readonly string $version,
	) {
	}//end __construct()

	/**
	 * The snapshot version identifier.
	 *
	 * @return string The version.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function version(): string {
		return $this->version;
	}//end version()

	/**
	 * Resolve a class (type) by IRI or bare name.
	 *
	 * @param string $reference The class IRI or bare name.
	 *
	 * @return array<string, mixed>|null The class record, or null when unknown.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function findClass(string $reference): ?array {
		$this->ensureParsed();
		$name = $this->bareName(reference: $reference);
		return ($this->classes[$name] ?? null);
	}//end findClass()

	/**
	 * The direct properties whose domain includes the given class.
	 *
	 * @param string $className The bare class name.
	 *
	 * @return array<string, array<string, mixed>> Property records keyed by bare name.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function directPropertiesOf(string $className): array {
		$this->ensureParsed();

		$result = [];
		foreach ($this->properties as $name => $property) {
			if (in_array($className, $property['domains'], true) === true) {
				$result[$name] = $property;
			}
		}

		return $result;
	}//end directPropertiesOf()

	/**
	 * The properties of a class plus all its ancestors' properties.
	 *
	 * @param string $className The bare class name.
	 *
	 * @return array<string, array<string, mixed>> Property records keyed by bare name.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function propertiesWithAncestors(string $className): array {
		$this->ensureParsed();

		$result = [];
		foreach ($this->ancestryOf(className: $className) as $ancestor) {
			foreach ($this->directPropertiesOf(className: $ancestor) as $name => $property) {
				if (isset($result[$name]) === false) {
					$result[$name] = $property;
				}
			}
		}

		return $result;
	}//end propertiesWithAncestors()

	/**
	 * The class chain from the given class up to its root ancestor.
	 *
	 * @param string $className The bare class name.
	 *
	 * @return array<int, string> Bare class names, the class itself first.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function ancestryOf(string $className): array {
		$this->ensureParsed();

		$chain = [];
		$current = $className;
		$guard = 0;
		while ($current !== null && isset($this->classes[$current]) === true && $guard < 50) {
			$chain[] = $current;
			$current = $this->parentOf(className: $current);
			$guard++;
		}

		return $chain;
	}//end ancestryOf()

	/**
	 * The bare name of a parsed class's parent, or null for a root class.
	 *
	 * @param string $className A class present in the parsed snapshot.
	 *
	 * @return string|null The parent's bare name.
	 */
	private function parentOf(string $className): ?string {
		$parent = $this->classes[$className]['parent'];
		if ($parent !== null) {
			return $this->bareName(reference: $parent);
		}

		return null;
	}//end parentOf()

	/**
	 * Search classes by a case-insensitive name/comment substring.
	 *
	 * @param string $query A search term; empty returns a bounded sample.
	 * @param int $limit Maximum number of results.
	 *
	 * @return array<int, array<string, mixed>> Matching class records.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function searchClasses(string $query, int $limit = 50): array {
		$this->ensureParsed();

		$needle = strtolower(trim($query));
		$results = [];
		foreach ($this->classes as $name => $class) {
			if ($this->classMatches(texts: [(string)$name, (string)($class['comment'] ?? '')], needle: $needle) === true) {
				$results[] = $class;
			}

			if (count($results) >= $limit) {
				break;
			}
		}

		return $results;
	}//end searchClasses()

	/**
	 * Whether a class matches a lowercased search needle (empty matches all).
	 *
	 * @param array<int, string> $texts  The bare class name and its comment.
	 * @param string             $needle The lowercased, trimmed needle.
	 *
	 * @return bool True when the name or comment contains the needle.
	 */
	private function classMatches(array $texts, string $needle): bool {
		if ($needle === '') {
			return true;
		}

		foreach ($texts as $text) {
			if (str_contains(strtolower($text), $needle) === true) {
				return true;
			}
		}

		return false;
	}//end classMatches()

	/**
	 * The bare term name from an IRI or `schema:`-prefixed term.
	 *
	 * @param string $reference The IRI / prefixed term / bare name.
	 *
	 * @return string The bare name.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function bareName(string $reference): string {
		$reference = trim($reference);
		if (str_starts_with($reference, self::NAMESPACE) === true) {
			return substr($reference, strlen(self::NAMESPACE));
		}

		if (str_starts_with($reference, 'http://schema.org/') === true) {
			return substr($reference, strlen('http://schema.org/'));
		}

		if (str_starts_with($reference, 'schema:') === true) {
			return substr($reference, strlen('schema:'));
		}

		return $reference;
	}//end bareName()

	/**
	 * The canonical class IRI for a bare class name.
	 *
	 * @param string $className The bare class name.
	 *
	 * @return string The class IRI.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function classIri(string $className): string {
		return self::NAMESPACE . $className;
	}//end classIri()

	/**
	 * Parse + index the release file once.
	 *
	 * @return void
	 *
	 * @throws SchemaImportException When the file is missing or unparseable.
	 */
	private function ensureParsed(): void {
		if ($this->classes !== null && $this->properties !== null) {
			return;
		}

		$index = new SchemaOrgReleaseIndex(names: $this);
		$index->read(releaseFile: $this->releaseFile);

		$this->classes = $index->classes();
		$this->properties = $index->properties();
	}//end ensureParsed()
}//end class
