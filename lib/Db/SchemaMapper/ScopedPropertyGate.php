<?php

/**
 * ScopedPropertyGate: the save-time check that every scoped property of a schema is allowed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\ScopedField;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyException;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance;

/**
 * Every scoped property on a schema being saved is one its author may add, and one the scope has room for.
 *
 * Moved out of SchemaMapper so the mapper's file-level code stays small; SchemaMapper's
 * assertScopedPropertiesAreGoverned() still runs it on insert and on update.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class ScopedPropertyGate {
	/**
	 * Constructor.
	 *
	 * @param ScopedPropertyGovernance $governance The two rules a scoped property must meet.
	 */
	public function __construct(
		private readonly ScopedPropertyGovernance $governance,
	) {
	}//end __construct()

	/**
	 * Refuse the save when a scoped property is not the caller's to add, or its scope is full.
	 *
	 * Schemas that carry no scope at all are untouched, because the loop finds nothing.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @throws ScopedPropertyException When a scope is not the caller's, or is full.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function assertGoverned(Schema $schema): void {
		foreach (self::scopedProperties(schema: $schema) as $name => $scope) {
			$this->governance->assertMayAddAtScope(scope: $scope, path: (string)$name);
			$this->governance->assertBelowCeiling(schema: $schema, field: new ScopedField(property: (string)$name, scope: $scope));
		}
	}//end assertGoverned()

	/**
	 * The scope each scoped property declares, trimmed, by property name.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return array<int|string, string>
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public static function scopedProperties(Schema $schema): array {
		$scopes = [];
		foreach ($schema->getProperties() as $name => $property) {
			$scope = null;
			if (is_array($property) === true) {
				$scope = ($property[ScopedPropertyDeclaration::ANNOTATION] ?? null);
			}

			if (is_string($scope) === true && trim($scope) !== '') {
				$scopes[$name] = trim($scope);
			}
		}

		return $scopes;
	}//end scopedProperties()
}//end class
