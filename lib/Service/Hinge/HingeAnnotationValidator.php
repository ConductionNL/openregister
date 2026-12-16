<?php

/**
 * HingeAnnotationValidator — schema-save checks for the lens, list and
 * geographic-inheritance annotations.
 *
 * Each of the three names properties on the schema it is declared on. A name
 * that matches nothing renders as empty, which is indistinguishable from a
 * property that simply has no value — the silent no-op this validator exists to
 * turn into a warning at save time, where the author can still see it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Hinge
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hinge;

/**
 * Pure validation of the three hinge annotations. No I/O, no framework.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hinge
 */
class HingeAnnotationValidator implements HingeAnnotationValidatorInterface {

	/**
	 * The message template of each finding code, filled with sprintf.
	 *
	 * @var array<string, string>
	 */
	private const MESSAGES = [
		'lens-malformed' => 'Lens "%s" must be an object declaring through and property.',
		'lens-missing-through' => 'Lens "%s" does not name the reference property to look through.',
		'lens-unknown-through' => 'Lens "%s" looks through "%s", which this schema does not declare.',
		'lens-missing-property' => 'Lens "%s" does not name the property to read.',
		'lens-shadows-property' => 'Lens "%s" has the name of a stored property, which it would overwrite on every read.',
		'list-column-unnamed' => 'A declared list column names no property.',
		'list-column-unknown' => 'List column "%s" is not a property of this schema.',
		'list-search-field-unnamed' => 'A declared search field names no property.',
		'list-search-field-unknown' => 'Search field "%s" is not a property of this schema.',
		'geo-inheritance-empty' => 'x-openregister-geo-inheritance must declare `from`: the reference properties to collect features through.',
		'geo-inheritance-unnamed' => 'A geographic-inheritance source names no reference property.',
		'geo-inheritance-unknown' => 'Geographic inheritance reads through "%s", which this schema does not declare.',
	];

	/**
	 * Validate the lens, list and geographic-inheritance blocks of one schema.
	 *
	 * @param array $schema The schema shape: `properties` plus the three annotations.
	 *
	 * @return array<int, array{code: string, message: string}> The findings, empty when all is well.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[\Override]
	public function validate(array $schema): array {
		$names = $this->propertyNamesOf(schema: $schema);

		return array_merge(
			$this->validateLenses(lenses: ($schema['x-openregister-lenses'] ?? null), propertyNames: $names),
			$this->validateList(list: ($schema['x-openregister-list'] ?? null), propertyNames: $names),
			$this->validateGeoInheritance(geo: ($schema['x-openregister-geo-inheritance'] ?? null), propertyNames: $names)
		);
	}//end validate()

	/**
	 * The names of the properties a schema declares, as strings.
	 *
	 * @param array $schema The schema shape.
	 *
	 * @return array<int, string> The property names, empty when `properties` is not a map.
	 */
	private function propertyNamesOf(array $schema): array {
		$properties = ($schema['properties'] ?? []);
		if (is_array($properties) === false) {
			return [];
		}

		return array_map('strval', array_keys($properties));
	}//end propertyNamesOf()

	/**
	 * One finding: a stable code and its message, filled with the offending names.
	 *
	 * @param string             $code  The machine-readable finding code, a key of MESSAGES.
	 * @param array<int, string> $names The names the message template mentions, in order.
	 *
	 * @return array{code: string, message: string} The finding.
	 */
	private function finding(string $code, array $names=[]): array {
		return ['code' => $code, 'message' => sprintf(self::MESSAGES[$code], ...$names)];
	}//end finding()

	/**
	 * Check every lens names a reference property that exists and a field to read.
	 *
	 * @param mixed              $lenses        The declared lens map.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function validateLenses(mixed $lenses, array $propertyNames): array {
		if (is_array($lenses) === false) {
			return [];
		}

		$errors = [];
		foreach ($lenses as $name => $spec) {
			$errors = array_merge(
				$errors,
				$this->validateOneLens(lens: new DeclaredLens(name: (string)$name, spec: $spec), propertyNames: $propertyNames)
			);
		}

		return $errors;
	}//end validateLenses()

	/**
	 * Check one lens: its two halves, and that it does not shadow a stored property.
	 *
	 * @param DeclaredLens       $lens          The lens name and its declaration.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings for this lens.
	 */
	private function validateOneLens(DeclaredLens $lens, array $propertyNames): array {
		if (is_array($lens->spec) === false) {
			return [$this->finding(code: 'lens-malformed', names: [$lens->name])];
		}

		$findings = [
			$this->lensThroughFinding(lens: $lens, propertyNames: $propertyNames),
			$this->lensPropertyFinding(name: $lens->name, property: ($lens->spec['property'] ?? null)),
			$this->lensShadowFinding(name: $lens->name, propertyNames: $propertyNames),
		];

		return array_values(array_filter($findings, static fn (?array $finding): bool => $finding !== null));
	}//end validateOneLens()

	/**
	 * Check a lens names a reference property the schema declares.
	 *
	 * @param DeclaredLens       $lens          The lens name and its declaration (an array here).
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array{code: string, message: string}|null The finding, or null when well-formed.
	 */
	private function lensThroughFinding(DeclaredLens $lens, array $propertyNames): ?array {
		$name = $lens->name;
		$through = ($lens->spec['through'] ?? null);
		if (is_string($through) === false || $through === '') {
			return $this->finding(code: 'lens-missing-through', names: [$name]);
		}

		if (in_array($through, $propertyNames, true) === false) {
			return $this->finding(code: 'lens-unknown-through', names: [$name, $through]);
		}

		return null;
	}//end lensThroughFinding()

	/**
	 * Check a lens names the property to read on the referenced record.
	 *
	 * @param string $name     The property name the lens renders as.
	 * @param mixed  $property The declared property to read.
	 *
	 * @return array{code: string, message: string}|null The finding, or null when named.
	 */
	private function lensPropertyFinding(string $name, mixed $property): ?array {
		if (is_string($property) === false || $property === '') {
			return $this->finding(code: 'lens-missing-property', names: [$name]);
		}

		return null;
	}//end lensPropertyFinding()

	/**
	 * Check a lens does not carry the name of a stored property.
	 *
	 * @param string             $name          The property name the lens renders as.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array{code: string, message: string}|null The finding, or null when it shadows nothing.
	 */
	private function lensShadowFinding(string $name, array $propertyNames): ?array {
		if (in_array($name, $propertyNames, true) === true) {
			return $this->finding(code: 'lens-shadows-property', names: [$name]);
		}

		return null;
	}//end lensShadowFinding()

	/**
	 * Check the declared columns and search fields name properties that exist.
	 *
	 * @param mixed              $list          The declared list block.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function validateList(mixed $list, array $propertyNames): array {
		if (is_array($list) === false) {
			return [];
		}

		return array_merge(
			$this->validateListColumns(columns: ($list['columns'] ?? []), propertyNames: $propertyNames),
			$this->validateSearchFields(fields: ($list['searchFields'] ?? []), propertyNames: $propertyNames)
		);
	}//end validateList()

	/**
	 * Check every declared column names a property the schema has.
	 *
	 * @param mixed              $columns       The declared columns.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function validateListColumns(mixed $columns, array $propertyNames): array {
		if (is_array($columns) === false) {
			return [];
		}

		$errors = [];
		foreach ($columns as $column) {
			$finding = $this->columnFinding(column: $column, propertyNames: $propertyNames);
			if ($finding !== null) {
				$errors[] = $finding;
			}
		}

		return $errors;
	}//end validateListColumns()

	/**
	 * Check one declared column: a bare property name or an object naming one.
	 *
	 * @param mixed              $column        The declared column.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array{code: string, message: string}|null The finding, or null when the column is known.
	 */
	private function columnFinding(mixed $column, array $propertyNames): ?array {
		$property = $this->declaredName(entry: $column, key: 'property');

		if (is_string($property) === false || $property === '') {
			return $this->finding(code: 'list-column-unnamed');
		}

		if ($this->isKnown(name: $property, propertyNames: $propertyNames) === false) {
			return $this->finding(code: 'list-column-unknown', names: [$property]);
		}

		return null;
	}//end columnFinding()

	/**
	 * Check every declared search field names a property the schema has.
	 *
	 * @param mixed              $fields        The declared search fields.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function validateSearchFields(mixed $fields, array $propertyNames): array {
		if (is_array($fields) === false) {
			return [];
		}

		$errors = [];
		foreach ($fields as $field) {
			$finding = $this->searchFieldFinding(field: $field, propertyNames: $propertyNames);
			if ($finding !== null) {
				$errors[] = $finding;
			}
		}

		return $errors;
	}//end validateSearchFields()

	/**
	 * Check one declared search field names a property the schema has.
	 *
	 * @param mixed              $field         The declared search field.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array{code: string, message: string}|null The finding, or null when the field is known.
	 */
	private function searchFieldFinding(mixed $field, array $propertyNames): ?array {
		if (is_string($field) === false || $field === '') {
			return $this->finding(code: 'list-search-field-unnamed');
		}

		if ($this->isKnown(name: $field, propertyNames: $propertyNames) === false) {
			return $this->finding(code: 'list-search-field-unknown', names: [$field]);
		}

		return null;
	}//end searchFieldFinding()

	/**
	 * Check every inherited-geography source names a reference property.
	 *
	 * @param mixed              $geo           The declared geographic-inheritance block.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function validateGeoInheritance(mixed $geo, array $propertyNames): array {
		if (is_array($geo) === false) {
			return [];
		}

		$sources = ($geo['from'] ?? null);
		if (is_array($sources) === false) {
			return [$this->finding(code: 'geo-inheritance-empty')];
		}

		return $this->geoSourceFindings(sources: $sources, propertyNames: $propertyNames);
	}//end validateGeoInheritance()

	/**
	 * The findings for each declared geo-inheritance source.
	 *
	 * @param array<int, mixed>  $sources       The declared `from` sources.
	 * @param array<int, string> $propertyNames The schema's property names.
	 *
	 * @return array<int, array{code: string, message: string}> The findings.
	 */
	private function geoSourceFindings(array $sources, array $propertyNames): array {
		$errors = [];
		foreach ($sources as $source) {
			$finding = $this->geoSourceFinding(source: $source, propertyNames: $propertyNames);
			if ($finding !== null) {
				$errors[] = $finding;
			}
		}

		return $errors;
	}//end geoSourceFindings()

	/**
	 * Check one inherited-geography source: a bare reference property or an object naming one.
	 *
	 * @param mixed              $source        The declared source.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return array{code: string, message: string}|null The finding, or null when the source is declared.
	 */
	private function geoSourceFinding(mixed $source, array $propertyNames): ?array {
		$through = $this->declaredName(entry: $source, key: 'through');

		if (is_string($through) === false || $through === '') {
			return $this->finding(code: 'geo-inheritance-unnamed');
		}

		if (in_array($through, $propertyNames, true) === false) {
			return $this->finding(code: 'geo-inheritance-unknown', names: [$through]);
		}

		return null;
	}//end geoSourceFinding()

	/**
	 * The name an entry declares: the entry itself, or its `key` when it is an object.
	 *
	 * @param mixed  $entry The declared entry.
	 * @param string $key   The key an object entry names its property under.
	 *
	 * @return mixed The declared name, unvalidated.
	 */
	private function declaredName(mixed $entry, string $key): mixed {
		if (is_array($entry) === true) {
			return ($entry[$key] ?? null);
		}

		return $entry;
	}//end declaredName()

	/**
	 * Whether a name reaches a declared property, allowing a dot path's root.
	 *
	 * @param string             $name          The declared name.
	 * @param array<int, string> $propertyNames The schema's own property names.
	 *
	 * @return bool True when the name reaches a declared property.
	 */
	private function isKnown(string $name, array $propertyNames): bool {
		if (in_array($name, $propertyNames, true) === true) {
			return true;
		}

		$root = explode('.', $name)[0];

		return in_array($root, $propertyNames, true);
	}//end isKnown()
}//end class
