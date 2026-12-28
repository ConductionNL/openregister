<?php

/**
 * RegisterModelService — a register's schemas and the links between them, as nodes and edges.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\RelationCascadeHandler;

/**
 * Builds the model of one register from schema definitions only.
 *
 * Edges come from a property's `$ref` (one) or `items.$ref` (many), with
 * `inversedBy` as the inverse label, and from the schema's declared
 * `x-openregister-relations` entries. A ref into another register adds that
 * schema as an external node; a ref that resolves to nothing is kept as a
 * dangling edge so the broken link shows. No object is read.
 *
 * @spec openspec/specs/schema-diagram/spec.md
 */
class RegisterModelService {

	/**
	 * The configuration key of declared relations.
	 *
	 * @var string
	 */
	private const RELATIONS_KEY = 'x-openregister-relations';

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registers The register's schemas, read as `registers#schemas` reads them.
	 * @param SchemaMapperInterface   $schemas   External schemas, read with the caller's rights.
	 * @param RelationCascadeHandler  $refs      The resolver the relation code uses for `$ref` values.
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly RelationCascadeHandler $refs,
	) {
	}//end __construct()

	/**
	 * The register's model.
	 *
	 * @param Register $register The register, already read with the caller's rights.
	 *
	 * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/schema-diagram/spec.md
	 */
	public function model(Register $register): array {
		$own   = $this->ownSchemas(register: $register);
		$nodes = [];
		foreach ($own as $id => $schema) {
			$nodes[$id] = self::node(schema: $schema, external: false);
		}

		$edges = (new ModelEdgeMatches())->withoutInverseTwins(edges: $this->schemaEdges(own: $own));

		return ['nodes' => array_values($this->withExternalNodes(nodes: $nodes, edges: $edges)), 'edges' => $edges];
	}//end model()

	/**
	 * The register's own schemas by id.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<array-key, Schema>
	 */
	private function ownSchemas(Register $register): array {
		$own = [];
		foreach ($this->registers->getSchemasByRegisterId((int)$register->getId()) as $schema) {
			$own[(string)$schema->getId()] = $schema;
		}

		return $own;
	}//end ownSchemas()

	/**
	 * The property and declared edges of the own schemas, in schema order.
	 *
	 * @param array<array-key, Schema> $own The register's own schemas by id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function schemaEdges(array $own): array {
		$edges = [];
		foreach ($own as $id => $schema) {
			// A numeric id key is an int again here; the model speaks of ids as strings.
			$id    = (string)$id;
			$edges = array_merge($edges, $this->propertyEdges(from: $id, schema: $schema));
			$edges = array_merge($edges, self::undrawn(candidates: $this->declaredEdges(from: $id, schema: $schema), edges: $edges));
		}

		return $edges;
	}//end schemaEdges()

	/**
	 * The nodes, plus an external node for every edge target outside them.
	 *
	 * @param array<array-key, array<string, mixed>> $nodes The nodes by schema id.
	 * @param list<array<string, mixed>>             $edges The edges.
	 *
	 * @return array<array-key, array<string, mixed>>
	 */
	private function withExternalNodes(array $nodes, array $edges): array {
		foreach ($edges as $edge) {
			$to = $edge['to'];
			if ($to !== null && isset($nodes[$to]) === false) {
				$nodes[$to] = $this->externalNode(schemaId: $to);
			}
		}

		return $nodes;
	}//end withExternalNodes()

	/**
	 * The edges of a schema's `$ref` and `items.$ref` properties.
	 *
	 * @param string $from   The schema id.
	 * @param Schema $schema The schema.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function propertyEdges(string $from, Schema $schema): array {
		$edges = [];
		foreach (array_filter($schema->getProperties(), 'is_array') as $name => $property) {
			$ref = self::refOf(property: $property)[0];
			if ($ref !== null) {
				$label   = self::propertyLabel(name: (string)$name, property: $property);
				$edges[] = $this->edge(from: $from, label: ['target' => $ref] + $label);
			}
		}

		return $edges;
	}//end propertyEdges()

	/**
	 * The edge label of a `$ref` or `items.$ref` property.
	 *
	 * @param string               $name     The property name.
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @return array{property: string, cardinality: string, inverse: ?string, source: string}
	 */
	private static function propertyLabel(string $name, array $property): array {
		return [
			'property' => $name,
			'cardinality' => self::refOf(property: $property)[1],
			'inverse' => self::text(value: ($property['inversedBy'] ?? null)),
			'source' => 'property',
		];
	}//end propertyLabel()

	/**
	 * The edges of a schema's declared relations.
	 *
	 * @param string $from   The schema id.
	 * @param Schema $schema The schema.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function declaredEdges(string $from, Schema $schema): array {
		$declared = [];
		foreach (self::declaredRelations(schema: $schema) as $entry) {
			$edge = $this->declaredEdge(from: $from, entry: $entry);
			if ($edge !== null) {
				$declared[] = $edge;
			}
		}

		return $declared;
	}//end declaredEdges()

	/**
	 * The candidate edges that no edge drawn so far already draws, such as a `$ref` property.
	 *
	 * @param list<array<string, mixed>> $candidates The edges to add.
	 * @param list<array<string, mixed>> $edges      The edges drawn so far.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function undrawn(array $candidates, array $edges): array {
		$matches = new ModelEdgeMatches();

		return array_values(
			array_filter($candidates, static fn (array $edge): bool => $matches->drawn(edge: $edge, edges: $edges) === false)
		);
	}//end undrawn()

	/**
	 * The relation entries a schema's configuration declares; an entry that is no array is left out.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<array-key, array<string, mixed>>
	 */
	private static function declaredRelations(Schema $schema): array {
		$declared = (($schema->getConfiguration() ?? [])[self::RELATIONS_KEY] ?? []);
		if (is_array($declared) === false) {
			return [];
		}

		return array_filter($declared, 'is_array');
	}//end declaredRelations()

	/**
	 * The edge of one declared relation, or null when it names no relation or no target.
	 *
	 * @param string               $from  The schema id.
	 * @param array<string, mixed> $entry The declared relation.
	 *
	 * @return array<string, mixed>|null
	 */
	private function declaredEdge(string $from, array $entry): ?array {
		$name   = self::text(value: ($entry['name'] ?? null));
		$target = self::text(value: ($entry['target'] ?? null));
		if ($name === null || $target === null) {
			return null;
		}

		return $this->edge(from: $from, label: ['target' => $target] + self::declaredLabel(name: $name, entry: $entry));
	}//end declaredEdge()

	/**
	 * The edge label of a declared relation; any cardinality but `many` links one.
	 *
	 * @param string               $name  The relation name.
	 * @param array<string, mixed> $entry The declared relation.
	 *
	 * @return array{property: string, cardinality: string, inverse: ?string, source: string}
	 */
	private static function declaredLabel(string $name, array $entry): array {
		$cardinality = 'one';
		if (($entry['cardinality'] ?? null) === 'many') {
			$cardinality = 'many';
		}

		return [
			'property' => $name,
			'cardinality' => $cardinality,
			'inverse' => self::text(value: ($entry['inverseOf'] ?? null)),
			'source' => 'declared',
		];
	}//end declaredLabel()

	/**
	 * One edge; a target that does not resolve leaves it dangling.
	 *
	 * @param string                                                                                         $from  The schema id.
	 * @param array{target: string, property: string, cardinality: string, inverse: ?string, source: string} $label The declared target and the label.
	 *
	 * @return array<string, mixed>
	 */
	private function edge(string $from, array $label): array {
		$to = $this->refs->resolveSchemaReference(reference: $label['target'], scope: RelationCascadeHandler::SYSTEM_SCOPE);

		return [
			'from' => $from,
			'to' => $to,
			'property' => $label['property'],
			'cardinality' => $label['cardinality'],
			'inverse' => $label['inverse'],
			'source' => $label['source'],
			'target' => $label['target'],
			'dangling' => ($to === null),
		];
	}//end edge()

	/**
	 * The reference of a property and whether it links one or many.
	 *
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @return array{0: string|null, 1: string} The reference (null when none) and `one` or `many`.
	 */
	private static function refOf(array $property): array {
		$ref = self::text(value: ($property['$ref'] ?? null));
		if ($ref !== null) {
			return [$ref, 'one'];
		}

		$items = $property['items'] ?? null;
		if (is_array($items) === true && self::text(value: ($items['$ref'] ?? null)) !== null) {
			return [$items['$ref'], 'many'];
		}

		return [null, 'one'];
	}//end refOf()

	/**
	 * A non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function text(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end text()

	/**
	 * A node of the model.
	 *
	 * @param Schema $schema   The schema.
	 * @param bool   $external Whether it lies outside the register.
	 *
	 * @return array<string, mixed>
	 */
	private static function node(Schema $schema, bool $external): array {
		return [
			'id' => (string)$schema->getId(),
			'slug' => $schema->getSlug(),
			'title' => $schema->getTitle(),
			'external' => $external,
			'readable' => true,
			'properties' => self::propertyTypes(schema: $schema),
		];
	}//end node()

	/**
	 * The name and type of each property of a schema; a property that is no array has no type.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<array{name: string, type: ?string}>
	 */
	private static function propertyTypes(Schema $schema): array {
		$properties = [];
		foreach ($schema->getProperties() as $name => $property) {
			$type = null;
			if (is_array($property) === true) {
				$type = self::text(value: ($property['type'] ?? null));
			}

			$properties[] = ['name' => (string)$name, 'type' => $type];
		}

		return $properties;
	}//end propertyTypes()

	/**
	 * A schema outside the register: drawn in full when the caller may read it, nameless when not.
	 *
	 * @param string $schemaId The schema id.
	 *
	 * @return array<string, mixed>
	 */
	private function externalNode(string $schemaId): array {
		try {
			return self::node(schema: $this->schemas->find($schemaId), external: true);
		} catch (\Throwable $e) {
			return [
				'id' => $schemaId,
				'slug' => null,
				'title' => null,
				'external' => true,
				'readable' => false,
				'properties' => [],
			];
		}
	}//end externalNode()
}//end class
