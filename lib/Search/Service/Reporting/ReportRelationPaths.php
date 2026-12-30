<?php

/**
 * OpenRegister ReportRelationPaths
 *
 * Reads a field of a related object for a report: `<relation>.<field>`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Fills relation paths on report rows, one batched read per relation.
 *
 * A relation path is `<relation>.<field>`: the first segment is a property of
 * the source schema that references another schema, the rest a field of the
 * related object. Related objects are read with the caller's rights. An empty
 * relation, a missing related object or one the caller may not read gives
 * null, so no field of an unreadable object reaches the row. A path reads one
 * field of one related object in the source's own register: a nested path, a
 * one-to-many relation and a schema in another register are refused.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportRelationPaths {

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $reader Reads the related objects with the caller's rights.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
	) {
	}//end __construct()

	/**
	 * The relation and the related field of a path, or null for a plain field.
	 *
	 * Metadata (`@self.x`, `_x`) and names without a dot are not relation paths.
	 *
	 * @param string $field The field as a section names it.
	 *
	 * @return array{relation: string, field: string}|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function split(string $field): ?array {
		$dot = self::dotOf(field: $field);
		if ($dot === null) {
			return null;
		}

		return ['relation' => substr($field, 0, $dot), 'field' => substr($field, $dot + 1)];
	}//end split()

	/**
	 * The position of the dot that ends a path's relation, or null for a plain field or metadata.
	 *
	 * @param string $field The field as a section names it.
	 *
	 * @return int|null
	 */
	private static function dotOf(string $field): ?int {
		if (preg_match('/^(@self\.|_)/', $field) === 1) {
			return null;
		}

		$dot = strpos($field, '.');
		if ($dot === false || in_array($dot, [0, strlen($field) - 1], true) === true) {
			return null;
		}

		return $dot;
	}//end dotOf()

	/**
	 * The fields a section reads on its own source: a path reads its relation.
	 *
	 * @param list<string> $fields The fields as the section names them.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function sourceFields(array $fields): array {
		$own = [];
		foreach ($fields as $field) {
			$path = self::split(field: $field);
			$own[] = ($path['relation'] ?? $field);
		}

		return array_values(array_unique($own));
	}//end sourceFields()

	/**
	 * The rows with every relation path the source reads set, keyed by the path.
	 *
	 * @param ReportRelationSource       $source The source, with the fields it reads (ReportRelationSource::reading()).
	 * @param list<array<string, mixed>> $rows   The source objects.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a path's first segment is not a single relation of the schema, when a
	 *                                   path is nested, or when the related schema lives in another register.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function fill(ReportRelationSource $source, array $rows): array {
		self::refuseUnsupported(source: $source);
		foreach ($source->paths() as $relation => $paths) {
			$request = ['relation' => $relation, 'fields' => array_values($paths), 'ids' => self::idsOf(rows: $rows, relation: $relation)];
			$related = $this->related(source: $source, request: $request);
			$rows = self::joined(rows: $rows, join: ['relation' => $relation, 'paths' => $paths, 'related' => $related]);
		}

		return $rows;
	}//end fill()

	/**
	 * The rows with the paths of one relation set from the related objects.
	 *
	 * @param list<array<string, mixed>> $rows The source objects.
	 * @param array<string, mixed>       $join `{relation, paths, related}`: the relation, its paths
	 *                                         (`[path => related field]`) and the readable related objects by id.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields::valueOf() is a pure read of a row.
	 */
	private static function joined(array $rows, array $join): array {
		foreach ($rows as $index => $row) {
			$target = ($join['related'][(string)self::relatedId(value: ($row[$join['relation']] ?? null))] ?? []);
			foreach ($join['paths'] as $path => $relatedField) {
				$rows[$index][$path] = ReportRowFields::valueOf(row: $target, field: $relatedField);
			}
		}

		return $rows;
	}//end joined()

	/**
	 * The distinct related ids the rows hold in one relation, as keys.
	 *
	 * @param list<array<string, mixed>> $rows     The source objects.
	 * @param string                     $relation The relation property.
	 *
	 * @return array<string, true>
	 */
	private static function idsOf(array $rows, string $relation): array {
		$ids = [];
		foreach ($rows as $row) {
			$id = self::relatedId(value: ($row[$relation] ?? null));
			if ($id !== null) {
				$ids[$id] = true;
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * The readable related objects of one relation, by id, in one read.
	 *
	 * @param ReportRelationSource $source  The source.
	 * @param array<string, mixed> $request `{relation, fields, ids}`: the relation, the related fields read
	 *                                      and the related ids as keys.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the relation is not a relation of the schema, or its schema lives in
	 *                                   another register.
	 */
	private function related(ReportRelationSource $source, array $request): array {
		if ($request['ids'] === []) {
			return [];
		}

		try {
			[$targetRegister, $target] = $this->targetPair(source: $source, relation: $request['relation']);
			$filter = ['_ids' => array_keys($request['ids'])];
			$found = $this->reader->rows(register: $targetRegister, schema: $target, filter: $filter, fields: $request['fields']);
			return self::byId(found: $found, ids: $request['ids']);
		} catch (NotAuthorizedException | DoesNotExistException) {
			// The caller may not see the related schema, or read it or the field: every path stays empty.
			return [];
		}
	}//end related()

	/**
	 * The source register and the schema a relation points at, refused when the register does not hold it.
	 *
	 * @param ReportRelationSource $source   The source.
	 * @param string               $relation The relation property.
	 *
	 * @return array{0: Register, 1: Schema}
	 *
	 * @throws InvalidArgumentException When the relation is not a relation of the schema, or its schema lives in
	 *                                   another register.
	 * @throws DoesNotExistException    When the caller may not see the related schema, or it does not exist.
	 */
	private function targetPair(ReportRelationSource $source, string $relation): array {
		$targetRef = self::targetRef(schema: $source->schema, relation: $relation);
		$pair      = $this->reader->pair(registerRef: (string)$source->register->getId(), schemaRef: $targetRef);

		return self::inSourceRegister(pair: $pair, relation: $relation);
	}//end targetPair()

	/**
	 * Refuse every path of the source the reader cannot answer, before anything related is read.
	 *
	 * @param ReportRelationSource $source The source, with the fields it reads.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a relation is not a single relation of the schema, or a path is nested.
	 */
	private static function refuseUnsupported(ReportRelationSource $source): void {
		foreach ($source->paths() as $relation => $paths) {
			self::refuseOneToMany(schema: $source->schema, relation: $relation);
			self::targetRef(schema: $source->schema, relation: $relation);
			self::refuseNested(paths: $paths);
		}
	}//end refuseUnsupported()

	/**
	 * Refuse a relation property that holds a list of related objects.
	 *
	 * @param Schema $schema   The source schema.
	 * @param string $relation The relation property.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the property is an array.
	 */
	private static function refuseOneToMany(Schema $schema, string $relation): void {
		$definition = ($schema->getProperties()[$relation] ?? null);
		if (is_array($definition) === true && (($definition['type'] ?? null) === 'array' || isset($definition['items']) === true)) {
			throw new InvalidArgumentException('"'.$relation.'" is a one-to-many relation; a relation path reads a relation to one object');
		}
	}//end refuseOneToMany()

	/**
	 * Refuse a path that reads a field of a related object's own relation or nested object.
	 *
	 * @param array<string, string> $paths The paths of one relation: `[path => related field]`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a related field is itself a dotted path.
	 */
	private static function refuseNested(array $paths): void {
		foreach ($paths as $path => $relatedField) {
			if (self::dotOf(field: $relatedField) !== null) {
				throw new InvalidArgumentException(
					'"'.$path.'" reads a nested field; a relation path reads one field of the related object (<relation>.<field>)'
				);
			}
		}
	}//end refuseNested()

	/**
	 * The pair of the source register and a related schema, refused when the register does not hold the schema.
	 *
	 * The related objects are read in the source's register, so a schema found
	 * outside it would read nothing and count every object under `unknown`.
	 *
	 * @param array{0: Register, 1: Schema} $pair     The source register and the related schema found for the relation.
	 * @param string                       $relation The relation property.
	 *
	 * @return array{0: Register, 1: Schema} The pair, unchanged.
	 *
	 * @throws InvalidArgumentException When the register does not list the schema.
	 */
	private static function inSourceRegister(array $pair, string $relation): array {
		[$register, $schema] = $pair;
		$listed = array_map('strval', $register->getSchemas());
		$names  = array_filter(
			[(string)$schema->getId(), (string)$schema->getUuid(), (string)$schema->getSlug()],
			static fn (string $name): bool => $name !== ''
		);
		if (array_intersect($names, $listed) === []) {
			throw new InvalidArgumentException(
				'"'.$relation.'" references a schema in another register; a relation path reads only related objects in the source register'
			);
		}

		return $pair;
	}//end inSourceRegister()

	/**
	 * The found objects whose id was asked for, by id.
	 *
	 * @param iterable<array<string, mixed>> $found The objects read.
	 * @param array<string, true>            $ids   The ids asked for, as keys.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function byId(iterable $found, array $ids): array {
		$byId = [];
		foreach ($found as $object) {
			$uuid = ($object['@self']['uuid'] ?? $object['@self']['id'] ?? $object['id'] ?? null);
			if (is_string($uuid) === true && isset($ids[$uuid]) === true) {
				$byId[$uuid] = $object;
			}
		}

		return $byId;
	}//end byId()

	/**
	 * The schema reference a relation property points at.
	 *
	 * @param Schema $schema   The source schema.
	 * @param string $relation The relation property.
	 *
	 * @return string The referenced schema's slug or id.
	 *
	 * @throws InvalidArgumentException When the property does not exist or references no schema.
	 */
	private static function targetRef(Schema $schema, string $relation): string {
		$definition = ($schema->getProperties()[$relation] ?? null);
		$ref = null;
		if (is_array($definition) === true) {
			$ref = ($definition['$ref'] ?? null);
		}

		if (is_string($ref) === false || trim($ref) === '') {
			throw new InvalidArgumentException('"'.$relation.'" is not a relation of this schema, so "'.$relation.'.<field>" cannot be read');
		}

		$slash = strrpos($ref, '/');
		if ($slash !== false) {
			$ref = substr($ref, $slash + 1);
		}

		return $ref;
	}//end targetRef()

	/**
	 * The id a relation value holds: a uuid string, or an object with `id` or `uuid`.
	 *
	 * @param mixed $value The relation property's value.
	 *
	 * @return string|null
	 */
	private static function relatedId(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? null);
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end relatedId()
}//end class
