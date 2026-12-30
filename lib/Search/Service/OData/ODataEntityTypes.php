<?php

/**
 * ODataEntityTypes — the CSDL entity type of one OData entity set.
 *
 * Declares the `id` key, every scalar schema property whose JSON Schema type
 * (and date format) maps onto an EDM type, and the metadata columns a property
 * of the same name does not shadow. The type stays open, so an undeclared
 * property is still served.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\OData
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\OData;

use OCA\OpenRegister\Db\Schema;

/**
 * The `$metadata` entity types of {@see ODataService}.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
 */
final class ODataEntityTypes {

	/**
	 * JSON Schema types (and string formats) and the EDM type each becomes.
	 *
	 * @var array<string, string>
	 */
	private const META_TYPES = [
		'created'      => 'Edm.DateTimeOffset',
		'updated'      => 'Edm.DateTimeOffset',
		'owner'        => 'Edm.String',
		'organisation' => 'Edm.String',
	];

	private const EDM_TYPES = [
		'string' => 'Edm.String',
		'date-time' => 'Edm.DateTimeOffset',
		'date' => 'Edm.Date',
		'integer' => 'Edm.Int64',
		'number' => 'Edm.Double',
		'boolean' => 'Edm.Boolean',
	];

	/**
	 * The CSDL entity type of a schema.
	 *
	 * @param string $name   The entity type name.
	 * @param Schema $schema The schema.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-an-odata-v4-endpoint-for-external-bi-tool-integration
	 */
	public function entityType(string $name, Schema $schema): string {
		$xml = '<EntityType Name="'.$name.'" OpenType="true"><Key><PropertyRef Name="id"/></Key>'
			.'<Property Name="id" Type="Edm.String" Nullable="false"/>';
		foreach ($schema->getProperties() as $property => $definition) {
			$type = self::declarableType(property: $property, definition: $definition);
			if ($type !== null) {
				$xml .= '<Property Name="'.$property.'" Type="'.$type.'"/>';
			}
		}

		return $xml.self::metaProperties(schema: $schema).'</EntityType>';
	}//end entityType()

	/**
	 * The metadata column declarations: each one unless a property of the same name already is or shadows it.
	 *
	 * @param Schema $schema The schema of the entity set.
	 *
	 * @return string The `Property` elements.
	 */
	private static function metaProperties(Schema $schema): string {
		$xml = '';
		foreach (self::META_TYPES as $meta => $type) {
			if (array_key_exists($meta, $schema->getProperties()) === false) {
				$xml .= '<Property Name="'.$meta.'" Type="'.$type.'"/>';
			}
		}

		return $xml;
	}//end metaProperties()

	/**
	 * The EDM type a property is declared with, or null when it is not declared: not scalar, not a
	 * valid OData identifier, or the key `id`.
	 *
	 * @param int|string $property   The property name.
	 * @param mixed      $definition The property definition.
	 *
	 * @return string|null
	 */
	private static function declarableType(int|string $property, mixed $definition): ?string {
		if (is_array($definition) === false || $property === 'id') {
			return null;
		}

		if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string)$property) !== 1) {
			return null;
		}

		return self::edmType(definition: $definition);
	}//end declarableType()

	/**
	 * The EDM type of a scalar property, or null for an object, array or untyped one.
	 *
	 * @param array<string, mixed> $definition The property definition.
	 *
	 * @return string|null
	 */
	private static function edmType(array $definition): ?string {
		$type = ($definition['type'] ?? null);
		if (is_string($type) === false) {
			return null;
		}

		if ($type === 'string' && in_array(($definition['format'] ?? null), ['date-time', 'date'], true) === true) {
			return self::EDM_TYPES[$definition['format']];
		}

		return (self::EDM_TYPES[$type] ?? null);
	}//end edmType()
}//end class
