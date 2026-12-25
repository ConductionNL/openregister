<?php

/**
 * SchemaOrgReleaseIndex — reads a Schema.org JSON-LD release into class and property indexes.
 *
 * Split out of SchemaOrgSnapshot, which keeps the lookups (classes, ancestry,
 * properties, search) over the indexes this builds. The snapshot still owns how
 * a term reference becomes a bare name.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Exception\SchemaImportException;

/**
 * The class and property indexes of one Schema.org release file.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-007
 */
final class SchemaOrgReleaseIndex {

	/**
	 * Classes indexed by bare name: name => ['iri','label','comment','parent'].
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $classes = [];

	/**
	 * Properties indexed by bare name: name => ['iri','label','comment','domains','ranges'].
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $properties = [];

	/**
	 * Constructor.
	 *
	 * @param SchemaOrgSnapshot $names Turns an IRI or prefixed term into its bare name.
	 */
	public function __construct(
		private readonly SchemaOrgSnapshot $names,
	) {
	}//end __construct()

	/**
	 * Read the release file and index its classes and properties.
	 *
	 * @param string $releaseFile The absolute path to the JSON-LD release file.
	 *
	 * @return void
	 *
	 * @throws SchemaImportException When the file is missing or unparseable.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function read(string $releaseFile): void {
		$this->classes = [];
		$this->properties = [];

		foreach ($this->decodeReleaseGraph(releaseFile: $releaseFile) as $node) {
			$this->indexNode(node: $node);
		}
	}//end read()

	/**
	 * The indexed classes.
	 *
	 * @return array<string, array<string, mixed>> Name => ['iri','label','comment','parent'].
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function classes(): array {
		return $this->classes;
	}//end classes()

	/**
	 * The indexed properties.
	 *
	 * @return array<string, array<string, mixed>> Name => ['iri','label','comment','domains','ranges'].
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function properties(): array {
		return $this->properties;
	}//end properties()

	/**
	 * Read and decode the release file, returning its `@graph`.
	 *
	 * @param string $releaseFile The absolute path to the JSON-LD release file.
	 *
	 * @return mixed The `@graph` value.
	 *
	 * @throws SchemaImportException When the file is missing or unparseable.
	 */
	private function decodeReleaseGraph(string $releaseFile): mixed {
		$decoded = json_decode($this->releaseContents(releaseFile: $releaseFile), associative: true);
		if (is_array($decoded) === false || isset($decoded['@graph']) === false) {
			throw new SchemaImportException(
				message: 'Schema.org snapshot is not a valid JSON-LD release file.',
				httpStatus: 500
			);
		}

		return $decoded['@graph'];
	}//end decodeReleaseGraph()

	/**
	 * The release file's raw contents.
	 *
	 * @param string $releaseFile The absolute path to the JSON-LD release file.
	 *
	 * @return string The file's contents.
	 *
	 * @throws SchemaImportException When the release file is missing.
	 */
	private function releaseContents(string $releaseFile): string {
		if (is_file($releaseFile) === false) {
			throw new SchemaImportException(
				message: 'Schema.org snapshot file is missing: ' . $releaseFile,
				httpStatus: 500
			);
		}

		return (string)file_get_contents($releaseFile);
	}//end releaseContents()

	/**
	 * Index one `@graph` node as a class or property; other nodes are skipped.
	 *
	 * @param mixed $node The JSON-LD node.
	 *
	 * @return void
	 */
	private function indexNode(mixed $node): void {
		if (is_array($node) === false || isset($node['@id']) === false) {
			return;
		}

		$type = $this->normaliseTypes(type: $node['@type'] ?? null);
		if (in_array('rdfs:Class', $type, true) === true) {
			$this->indexClass(node: $node);
			return;
		}

		if (in_array('rdf:Property', $type, true) === true) {
			$this->indexProperty(node: $node);
		}
	}//end indexNode()

	/**
	 * Index a class node.
	 *
	 * @param array<string, mixed> $node The JSON-LD class node.
	 *
	 * @return void
	 */
	private function indexClass(array $node): void {
		$iri = (string)$node['@id'];
		$name = $this->names->bareName(reference: $iri);
		$parent = null;
		if (isset($node['rdfs:subClassOf']['@id']) === true) {
			$parent = (string)$node['rdfs:subClassOf']['@id'];
		}

		$this->classes[$name] = [
			'iri' => $iri,
			'label' => (string)($node['rdfs:label'] ?? $name),
			'comment' => (string)($node['rdfs:comment'] ?? ''),
			'parent' => $parent,
		];
	}//end indexClass()

	/**
	 * Index a property node.
	 *
	 * @param array<string, mixed> $node The JSON-LD property node.
	 *
	 * @return void
	 */
	private function indexProperty(array $node): void {
		$iri = (string)$node['@id'];
		$name = $this->names->bareName(reference: $iri);

		$this->properties[$name] = [
			'iri' => $iri,
			'label' => (string)($node['rdfs:label'] ?? $name),
			'comment' => (string)($node['rdfs:comment'] ?? ''),
			'domains' => $this->idList(value: $node['schema:domainIncludes'] ?? null),
			'ranges' => $this->idList(value: $node['schema:rangeIncludes'] ?? null),
		];
	}//end indexProperty()

	/**
	 * Extract bare names from a single `{"@id":...}` or a list of them.
	 *
	 * @param mixed $value The domainIncludes / rangeIncludes value.
	 *
	 * @return array<int, string> Bare names.
	 */
	private function idList(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		// Single { "@id": ... }.
		if (isset($value['@id']) === true) {
			return [$this->names->bareName(reference: (string)$value['@id'])];
		}

		return $this->entryIds(entries: $value);
	}//end idList()

	/**
	 * Extract bare names from a list of `{"@id":...}` entries, skipping others.
	 *
	 * @param array<int|string, mixed> $entries The list entries.
	 *
	 * @return array<int, string> Bare names.
	 */
	private function entryIds(array $entries): array {
		$names = [];
		foreach ($entries as $entry) {
			if (is_array($entry) === true && isset($entry['@id']) === true) {
				$names[] = $this->names->bareName(reference: (string)$entry['@id']);
			}
		}

		return $names;
	}//end entryIds()

	/**
	 * Normalise a JSON-LD `@type` to a list of strings.
	 *
	 * @param mixed $type The `@type` value.
	 *
	 * @return array<int, string> The type strings.
	 */
	private function normaliseTypes(mixed $type): array {
		if (is_string($type) === true) {
			return [$type];
		}

		if (is_array($type) === true) {
			return array_values(array_filter($type, 'is_string'));
		}

		return [];
	}//end normaliseTypes()
}//end class
