<?php

/**
 * OpenRegister ShapeSubject
 *
 * What one generated shape is built from.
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
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;
namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Db\Schema;

/**
 * The schema a shape is generated for, with its derived context, the class IRI
 * its objects carry, the shape document's URL and the relation target classes.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class ShapeSubject {

	/**
	 * Constructor.
	 *
	 * @param Schema                $schema          The schema.
	 * @param array<string, mixed>  $context         The schema's derived JSON-LD context.
	 * @param string                $classIri        The class IRI its objects carry.
	 * @param string                $shapeUrl        The shape document's URL, `/api/shapes/{register}/{schema}`.
	 * @param array<string, string> $relationClasses The target schema's class IRI per relation property, where known.
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly array $context,
		public readonly string $classIri,
		public readonly string $shapeUrl,
		public readonly array $relationClasses=[],
	) {
	}//end __construct()

	/**
	 * The scope of the schema's own properties.
	 *
	 * @return ShapePropertyScope The top-level scope.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
	 */
	public function scope(): ShapePropertyScope {
		return new ShapePropertyScope(
			required: $this->schema->getRequired(),
			context: $this->context,
			relationClasses: $this->relationClasses,
			properties: $this->schema->getProperties()
		);
	}//end scope()
}//end class
