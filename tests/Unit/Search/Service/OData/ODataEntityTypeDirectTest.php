<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\OData;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Service\OData\ODataEntityTypes;
use PHPUnit\Framework\TestCase;

/**
 * ODataEntityTypes::entityType, called directly: one schema as an EDM entity type.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md
 */
final class ODataEntityTypeDirectTest extends TestCase {

	private static function type(?array $properties): string {
		$schema = new Schema();
		$schema->setProperties($properties);
		return (new ODataEntityTypes())->entityType(name: 'Zaak', schema: $schema);
	}//end type()

	private const HEAD = '<EntityType Name="Zaak" OpenType="true"><Key><PropertyRef Name="id"/></Key><Property Name="id" Type="Edm.String" Nullable="false"/>';
	private const META = '<Property Name="created" Type="Edm.DateTimeOffset"/><Property Name="updated" Type="Edm.DateTimeOffset"/>'
		.'<Property Name="owner" Type="Edm.String"/><Property Name="organisation" Type="Edm.String"/>';

	public function testASchemaWithoutPropertiesIsTheKeyAndTheMetadata(): void {
		$this->assertSame(self::HEAD.self::META.'</EntityType>', self::type(null));
		$this->assertSame(self::HEAD.self::META.'</EntityType>', self::type([]));
	}//end testASchemaWithoutPropertiesIsTheKeyAndTheMetadata()

	public function testScalarPropertiesGetTheirEdmType(): void {
		$xml = self::type([
			'naam' => ['type' => 'string'],
			'ingediend' => ['type' => 'string', 'format' => 'date-time'],
			'dag' => ['type' => 'string', 'format' => 'date'],
			'mail' => ['type' => 'string', 'format' => 'email'],
			'aantal' => ['type' => 'integer'],
			'bedrag' => ['type' => 'number'],
			'actief' => ['type' => 'boolean'],
		]);
		$this->assertSame(
			self::HEAD
			.'<Property Name="naam" Type="Edm.String"/><Property Name="ingediend" Type="Edm.DateTimeOffset"/>'
			.'<Property Name="dag" Type="Edm.Date"/><Property Name="mail" Type="Edm.String"/>'
			.'<Property Name="aantal" Type="Edm.Int64"/><Property Name="bedrag" Type="Edm.Double"/>'
			.'<Property Name="actief" Type="Edm.Boolean"/>'
			.self::META.'</EntityType>',
			$xml
		);
	}//end testScalarPropertiesGetTheirEdmType()

	public function testNonScalarUntypedOrUnnameableAndIdPropertiesAreLeftOut(): void {
		$xml = self::type([
			'adres' => ['type' => 'object'],
			'tags' => ['type' => 'array'],
			'vrij' => [],
			'raw' => 'not a definition',
			'soort' => ['type' => ['string', 'null']],
			'met-streep' => ['type' => 'string'],
			'1begin' => ['type' => 'string'],
			'id' => ['type' => 'string'],
		]);
		$this->assertSame(self::HEAD.self::META.'</EntityType>', $xml);
	}//end testNonScalarUntypedOrUnnameableAndIdPropertiesAreLeftOut()

	public function testAPropertyNamedLikeMetadataReplacesTheMetadataProperty(): void {
		$xml = self::type(['owner' => ['type' => 'integer'], 'created' => ['type' => 'object']]);
		$this->assertStringContainsString('<Property Name="owner" Type="Edm.Int64"/>', $xml);
		$this->assertStringNotContainsString('<Property Name="owner" Type="Edm.String"/>', $xml);
		$this->assertStringNotContainsString('Name="created"', $xml, 'a declared but unmappable created is neither typed nor metadata');
		$this->assertStringContainsString('<Property Name="updated" Type="Edm.DateTimeOffset"/>', $xml);
	}//end testAPropertyNamedLikeMetadataReplacesTheMetadataProperty()
}//end class
