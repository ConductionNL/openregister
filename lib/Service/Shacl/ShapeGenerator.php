<?php

/**
 * OpenRegister ShapeGenerator
 *
 * Generates the SHACL node shape of a schema from its JSON Schema and its
 * derived JSON-LD context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use EasyRdf\Graph;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextServiceInterface;
use OCA\OpenRegister\Service\JsonLd\JsonLdRouteSlug;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use Throwable;

/**
 * `forSchema()`: the schema's generated shape, with its paths and class IRIs
 * read from the same derived context its objects are served with, and each
 * relation's `sh:class` the class IRI of the schema it references in the
 * same register.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
class ShapeGenerator {
	/**
	 * Wire collaborators.
	 *
	 * @param JsonLdContextServiceInterface $contexts The derived JSON-LD contexts.
	 * @param RegisterScopedSchemaResolver $schemas  Resolves a relation's `$ref` among the register's schemas.
	 * @param ShapeGraphBuilder            $builder  Writes the shape.
	 */
	public function __construct(
		private readonly JsonLdContextServiceInterface $contexts,
		private readonly RegisterScopedSchemaResolver $schemas,
		private readonly ShapeGraphBuilder $builder=new ShapeGraphBuilder(),
	) {
	}//end __construct()

	/**
	 * The generated shape of a schema.
	 *
	 * @param Schema   $schema   The schema.
	 * @param Register $register The register it is served in.
	 * @param string   $shapeUrl The shape document's URL, `/api/shapes/{register}/{schema}`.
	 *
	 * @return Graph The graph with one node shape, `{shapeUrl}#Shape`.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function forSchema(Schema $schema, Register $register, string $shapeUrl): Graph {
		$context = $this->contexts->buildSchemaContext(register: $register, schema: $schema);

		return $this->builder->build(
			subject: new ShapeSubject(
				schema: $schema,
				context: $context,
				classIri: ($this->classIri(schema: $schema, context: $context) ?? $shapeUrl.'#'.JsonLdRouteSlug::of(entity: $schema)),
				shapeUrl: $shapeUrl,
				relationClasses: $this->relationClasses(schema: $schema, register: $register)
			)
		);
	}//end forSchema()

	/**
	 * The class IRI the schema's objects carry: the schema slug's term in its context.
	 *
	 * @param Schema               $schema  The schema.
	 * @param array<string, mixed> $context Its derived context.
	 *
	 * @return string|null The IRI.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) JsonLdRouteSlug and ContextTermIri are stateless readers.
	 */
	private function classIri(Schema $schema, array $context): ?string {
		return ContextTermIri::of(name: JsonLdRouteSlug::of(entity: $schema), context: $context);
	}//end classIri()

	/**
	 * The class IRI of each relation's target schema, where the register carries it.
	 *
	 * @param Schema   $schema   The schema.
	 * @param Register $register The register.
	 *
	 * @return array<string, string> The class IRI per property name.
	 */
	private function relationClasses(Schema $schema, Register $register): array {
		$classes = [];
		foreach ($schema->getProperties() as $name => $property) {
			$ref = self::refOf(property: $property);
			if (is_string($name) === false || $ref === null) {
				continue;
			}

			$classIri = $this->targetClass(register: $register, ref: $ref);
			if ($classIri !== null) {
				$classes[$name] = $classIri;
			}
		}

		return $classes;
	}//end relationClasses()

	/**
	 * The class IRI of the schema a `$ref` names in the register, or null when it names none.
	 *
	 * @param Register $register The register.
	 * @param string   $ref      The schema id, uuid or slug.
	 *
	 * @return string|null The IRI.
	 */
	private function targetClass(Register $register, string $ref): ?string {
		try {
			$target = $this->schemas->resolveSchemaWithin(register: $register, schemaRef: $ref);
		} catch (Throwable) {
			return null;
		}

		return $this->classIri(schema: $target, context: $this->contexts->buildSchemaContext(register: $register, schema: $target));
	}//end targetClass()

	/**
	 * The schema reference of a property's `$ref` or its items' `$ref`: the last path segment.
	 *
	 * @param mixed $property The property.
	 *
	 * @return string|null The reference, or null when the property has none.
	 */
	private static function refOf(mixed $property): ?string {
		if (is_array($property) === false) {
			return null;
		}

		$ref = ($property['$ref'] ?? ($property['items']['$ref'] ?? null));
		if (is_int($ref) === true) {
			$ref = (string) $ref;
		}

		if (is_string($ref) === false || trim($ref, '#/') === '') {
			return null;
		}

		$segments = explode('/', trim($ref, '#/'));
		return end($segments);
	}//end refOf()
}//end class
