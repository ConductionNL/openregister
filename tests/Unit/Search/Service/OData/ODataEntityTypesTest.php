<?php

/**
 * Unit tests for the OData entity types.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\OData
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\OData\ODataEntityTypes;
use PHPUnit\Framework\TestCase;

/**
 * Which properties are declared in `$metadata`, and with which EDM type.
 */
final class ODataEntityTypesTest extends TestCase {

	/**
	 * A schema with the given properties.
	 *
	 * @param array<string, mixed> $properties The properties.
	 *
	 * @return Schema
	 */
	private static function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);

		return $schema;
	}//end schema()

	/**
	 * Scalar properties get their EDM type; a date format overrides the plain string.
	 *
	 * @return void
	 */
	public function testScalarPropertiesMapToEdmTypes(): void {
		$xml = (new ODataEntityTypes())->entityType('Case', self::schema([
			'title'    => ['type' => 'string'],
			'opened'   => ['type' => 'string', 'format' => 'date-time'],
			'due'      => ['type' => 'string', 'format' => 'date'],
			'count'    => ['type' => 'integer'],
			'amount'   => ['type' => 'number'],
			'approved' => ['type' => 'boolean'],
		]));

		$this->assertStringStartsWith('<EntityType Name="Case" OpenType="true"><Key><PropertyRef Name="id"/></Key>', $xml);
		$this->assertStringContainsString('<Property Name="title" Type="Edm.String"/>', $xml);
		$this->assertStringContainsString('<Property Name="opened" Type="Edm.DateTimeOffset"/>', $xml);
		$this->assertStringContainsString('<Property Name="due" Type="Edm.Date"/>', $xml);
		$this->assertStringContainsString('<Property Name="count" Type="Edm.Int64"/>', $xml);
		$this->assertStringContainsString('<Property Name="amount" Type="Edm.Double"/>', $xml);
		$this->assertStringContainsString('<Property Name="approved" Type="Edm.Boolean"/>', $xml);
		$this->assertStringEndsWith('</EntityType>', $xml);
	}//end testScalarPropertiesMapToEdmTypes()

	/**
	 * Objects, arrays, untyped properties, the key and invalid identifiers are not declared.
	 *
	 * @return void
	 */
	public function testPropertiesThatCannotBeDeclaredAreLeftOut(): void {
		$xml = (new ODataEntityTypes())->entityType('Case', self::schema([
			'nested'       => ['type' => 'object'],
			'tags'         => ['type' => 'array'],
			'untyped'      => ['description' => 'no type'],
			'id'           => ['type' => 'integer'],
			'not valid'    => ['type' => 'string'],
			'1st'          => ['type' => 'string'],
			'notADefinition' => 'string',
		]));

		foreach (['nested', 'tags', 'untyped', 'not valid', '1st', 'notADefinition'] as $left) {
			$this->assertStringNotContainsString('Name="' . $left . '"', $xml);
		}
		$this->assertSame(1, substr_count($xml, '<Property Name="id"'), 'the key is declared once, as a string');
		$this->assertStringContainsString('<Property Name="id" Type="Edm.String" Nullable="false"/>', $xml);
	}//end testPropertiesThatCannotBeDeclaredAreLeftOut()

	/**
	 * Metadata columns are added unless a property of the same name already exists.
	 *
	 * @return void
	 */
	public function testMetadataColumnsYieldToAPropertyOfTheSameName(): void {
		$xml = (new ODataEntityTypes())->entityType('Case', self::schema(['owner' => ['type' => 'integer']]));

		$this->assertStringContainsString('<Property Name="created" Type="Edm.DateTimeOffset"/>', $xml);
		$this->assertStringContainsString('<Property Name="updated" Type="Edm.DateTimeOffset"/>', $xml);
		$this->assertStringContainsString('<Property Name="organisation" Type="Edm.String"/>', $xml);
		$this->assertSame(1, substr_count($xml, 'Name="owner"'));
		$this->assertStringContainsString('<Property Name="owner" Type="Edm.Int64"/>', $xml);
	}//end testMetadataColumnsYieldToAPropertyOfTheSameName()
}//end class
