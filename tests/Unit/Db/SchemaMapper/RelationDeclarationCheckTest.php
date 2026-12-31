<?php

/**
 * Direct tests for the relation-declaration check a schema save runs.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck;
use OCA\OpenRegister\Service\Relation\RelationDeclarationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationDeclarationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\LinkExposure::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationTypeResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationAnnotationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DeclaredProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\DescribeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\ExposureDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationValueReader::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class RelationDeclarationCheckTest extends TestCase {

	/**
	 * The identifiers the far-schema lookup was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * A schema with one link property and one vocabulary entry.
	 *
	 * @param array<string, mixed> $property The link property.
	 * @param array<string, mixed> $type     The vocabulary entry.
	 *
	 * @return Schema
	 */
	private function schemaWith(array $property, array $type): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setTitle('Zaak');
		$schema->setProperties(['link' => $property]);
		$schema->setConfiguration(['x-openregister-relation-types' => [$type]]);

		return $schema;
	}//end schemaWith()

	/**
	 * A check whose lookup returns the far schema, or throws when given null.
	 *
	 * @param Schema|null $far The far schema.
	 *
	 * @return RelationDeclarationCheck
	 */
	private function check(?Schema $far): RelationDeclarationCheck {
		return new RelationDeclarationCheck(
			findSchema: function (string $identifier) use ($far): Schema {
				$this->asked[] = $identifier;
				if ($far === null) {
					throw new RuntimeException('no schema '.$identifier);
				}

				return $far;
			}
		);
	}//end check()

	/**
	 * The far schema, declaring only `zaaknummer`.
	 *
	 * @return Schema
	 */
	private function far(): Schema {
		$far = new Schema();
		$far->setId(9);
		$far->setSlug('besluit');
		$far->setProperties(['zaaknummer' => ['type' => 'string']]);

		return $far;
	}//end far()

	/**
	 * An exposed property the far schema lacks is refused, with the type's name.
	 *
	 * @return void
	 */
	public function testExposingAnUnknownPropertyIsRefused(): void {
		$schema = $this->schemaWith(
			['type' => 'string', '$ref' => '#/components/schemas/besluit', 'x-openregister-relation' => ['type' => 'gerelateerd']],
			['key' => 'gerelateerd', 'label' => 'related to', 'exposes' => ['zaaknummer', 'zaknummer']]
		);

		$refusals = $this->check($this->far())->exposureRefusals($schema);

		$this->assertSame(['besluit'], $this->asked);
		$this->assertCount(1, $refusals);
		$this->assertSame('relation-exposes-unknown-property', $refusals[0]['code']);
		$this->assertStringContainsString('"zaknummer"', $refusals[0]['message']);
		$this->assertStringContainsString('"gerelateerd"', $refusals[0]['message']);
	}//end testExposingAnUnknownPropertyIsRefused()

	/**
	 * check() throws the refusals the exposure check found.
	 *
	 * @return void
	 */
	public function testCheckThrowsTheExposureRefusal(): void {
		$schema = $this->schemaWith(
			['type' => 'string', '$ref' => 'besluit', 'x-openregister-relation' => ['type' => 'gerelateerd']],
			['key' => 'gerelateerd', 'label' => 'related to', 'exposes' => ['zaknummer']]
		);

		try {
			$this->check($this->far())->check($schema);
			$this->fail('Expected a RelationDeclarationException.');
		} catch (RelationDeclarationException $e) {
			$this->assertSame('relation-exposes-unknown-property', $e->getErrors()[0]['code']);
		}
	}//end testCheckThrowsTheExposureRefusal()

	/**
	 * A sound declaration passes check() without a throw.
	 *
	 * @return void
	 */
	public function testCheckPassesASoundDeclaration(): void {
		$schema = $this->schemaWith(
			['type' => 'string', '$ref' => 'besluit', 'x-openregister-relation' => ['type' => 'gerelateerd']],
			['key' => 'gerelateerd', 'label' => 'related to', 'exposes' => ['zaaknummer']]
		);

		$this->check($this->far())->check($schema);

		$this->assertSame(['besluit'], $this->asked);
	}//end testCheckPassesASoundDeclaration()

	/**
	 * The `$ref` of the items is read, also when the items are an object.
	 *
	 * @return void
	 */
	public function testItemsReferenceIsResolvedForArrayAndObjectItems(): void {
		foreach ([['$ref' => 'schemas/besluit'], (object) ['$ref' => 'schemas/besluit']] as $items) {
			$this->asked = [];
			$schema = $this->schemaWith(
				['type' => 'array', 'items' => $items, 'x-openregister-relation' => ['type' => 'gerelateerd']],
				['key' => 'gerelateerd', 'label' => 'related to', 'exposes' => ['nope']]
			);

			$refusals = $this->check($this->far())->exposureRefusals($schema);

			$this->assertSame(['besluit'], $this->asked);
			$this->assertCount(1, $refusals);
		}
	}//end testItemsReferenceIsResolvedForArrayAndObjectItems()

	/**
	 * An unresolvable far schema, a non-string or empty reference: no refusal.
	 *
	 * @return void
	 */
	public function testUnresolvableOrEmptyReferenceIsNotARefusal(): void {
		$type = ['key' => 'gerelateerd', 'label' => 'related to', 'exposes' => ['nope']];
		$relation = ['x-openregister-relation' => ['type' => 'gerelateerd']];

		$missing = $this->schemaWith(['type' => 'string', '$ref' => 'besluit'] + $relation, $type);
		$this->assertSame([], $this->check(null)->exposureRefusals($missing));
		$this->assertSame(['besluit'], $this->asked);

		$this->asked = [];
		$trailing = $this->schemaWith(['type' => 'string', '$ref' => 'schemas/'] + $relation, $type);
		$this->assertSame([], $this->check($this->far())->exposureRefusals($trailing));
		$notString = $this->schemaWith(['type' => 'string', '$ref' => 5, 'items' => 'nope'] + $relation, $type);
		$this->assertSame([], $this->check($this->far())->exposureRefusals($notString));
		$inversed = $this->schemaWith(['type' => 'string', 'inversedBy' => 'zaak'] + $relation, $type);
		$this->assertSame([], $this->check($this->far())->exposureRefusals($inversed));
		$this->assertSame([], $this->asked);
	}//end testUnresolvableOrEmptyReferenceIsNotARefusal()

	/**
	 * A type that declares no `exposes` never asks for the far schema.
	 *
	 * @return void
	 */
	public function testTypeWithoutExposesSkipsTheLookup(): void {
		$schema = $this->schemaWith(
			['type' => 'string', '$ref' => 'besluit', 'x-openregister-relation' => ['type' => 'gerelateerd']],
			['key' => 'gerelateerd', 'label' => 'related to']
		);

		$this->assertSame([], $this->check($this->far())->exposureRefusals($schema));
		$this->assertSame([], $this->asked);
	}//end testTypeWithoutExposesSkipsTheLookup()
}//end class
