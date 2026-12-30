<?php

/**
 * FacetableFieldDiscovery: the searchable fields come from the injected search profile.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use OCA\OpenRegister\Service\Object\FacetableFieldDiscovery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Discovery asks the profile it was given, once per advertised property, and reports its answer.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\FacetableFieldDiscovery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AggregateVisibility::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Search\PropertySearchProfile::class)]
final class FacetableFieldDiscoveryTest extends TestCase {

	/**
	 * A schema with one plain and one facetable property.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setId(4);
		$schema->setProperties(
			[
				'title' => ['type' => 'string', 'title' => 'Title'],
				'status' => ['type' => 'string', 'facetable' => true],
			]
		);

		return $schema;
	}//end schema()

	/**
	 * The searchable fields carry exactly what the injected profile declared.
	 *
	 * @return void
	 */
	public function testTheSearchableFieldsComeFromTheInjectedProfile(): void {
		$asked   = [];
		$profile = $this->createMock(PropertySearchProfileInterface::class);
		$profile->method('declaredBy')->willReturnCallback(
			static function (array $property) use (&$asked): array {
				$asked[] = $property['type'];
				return ['matchType' => 'exact', 'inputControl' => 'select', 'declared' => true];
			}
		);

		$fields = (new FacetableFieldDiscovery(logger: new NullLogger(), searchProfile: $profile, propertyRbac: null))->fieldsOf(schemas: [self::schema()]);

		$this->assertSame(['string', 'string'], $asked);
		$this->assertSame(
			['matchType' => 'exact', 'inputControl' => 'select', 'declared' => true, 'title' => 'Title'],
			$fields['searchable_fields']['title']
		);
	}//end testTheSearchableFieldsComeFromTheInjectedProfile()

	/**
	 * With the Search area's own profile, the answer is what that profile declares for the property.
	 *
	 * @return void
	 */
	public function testTheSearchProfileGivesTheSameAnswerAsBefore(): void {
		$profile = new PropertySearchProfile();
		$fields  = (new FacetableFieldDiscovery(logger: new NullLogger(), searchProfile: $profile, propertyRbac: null))
			->fieldsOf(schemas: [self::schema()]);

		$this->assertSame(
			$profile->declaredBy(property: ['type' => 'string', 'facetable' => true]) + ['title' => null],
			$fields['searchable_fields']['status']
		);
	}//end testTheSearchProfileGivesTheSameAnswerAsBefore()

	/**
	 * One schema's facetable fields: a term facet, a monthly date histogram, and nothing for a plain property.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#scenario-discover-facetable-fields-for-a-single-schema
	 */
	public function testDiscoverFacetableFieldsForASingleSchema(): void {
		$meldingen = new Schema();
		$meldingen->setId(1);
		$meldingen->setProperties(
			[
				'status' => ['type' => 'string', 'facetable' => true],
				'aanmaakdatum' => ['type' => 'string', 'format' => 'date', 'facetable' => true],
				'description' => ['type' => 'string'],
			]
		);

		$discovery = new FacetableFieldDiscovery(logger: new NullLogger(), searchProfile: new PropertySearchProfile(), propertyRbac: null);
		$fields    = $discovery->fieldsOf(schemas: [$meldingen]);

		$this->assertSame(['status', 'aanmaakdatum'], array_keys($fields['object_fields']));
		$this->assertSame('terms', $fields['object_fields']['status']['type']);
		$this->assertArrayNotHasKey('default_interval', $fields['object_fields']['status']);
		$this->assertSame('date_histogram', $fields['object_fields']['aanmaakdatum']['type']);
		$this->assertSame('month', $fields['object_fields']['aanmaakdatum']['default_interval']);
		$this->assertArrayNotHasKey('description', $fields['object_fields']);
		$this->assertSame([], $fields['non_aggregated_fields']);
	}//end testDiscoverFacetableFieldsForASingleSchema()

	/**
	 * A schema that cannot be read is logged under its own id, not 'unknown'.
	 *
	 * @return void
	 */
	public function testAFailureIsLoggedWithTheSchemaId(): void {
		$profile = $this->createMock(originalClassName: PropertySearchProfileInterface::class);
		$profile->method('declaredBy')->willThrowException(exception: new \RuntimeException(message: 'unreadable'));

		$logged = [];
		$logger = $this->createMock(originalClassName: \Psr\Log\LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			static function (string|\Stringable $message, array $context = []) use (&$logged): void {
				$logged[] = $context;
			}
		);

		(new FacetableFieldDiscovery(logger: $logger, searchProfile: $profile, propertyRbac: null))->fieldsOf(schemas: [self::schema()]);

		$this->assertCount(expectedCount: 1, haystack: $logged);
		$this->assertSame(expected: 4, actual: $logged[0]['schemaId']);
		$this->assertSame(expected: 'unreadable', actual: $logged[0]['error']);
	}//end testAFailureIsLoggedWithTheSchemaId()
}//end class
