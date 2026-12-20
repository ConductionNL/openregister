<?php

/**
 * A schema's inline allOf/oneOf/anyOf subschemas reach the validator (openregister#2579).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-validation/spec.md#requirement-a-schemas-inline-composition-subschemas-are-enforced
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\Object\ValidationSchemaSource;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Conditional-required, discriminated unions and "at least one of" are enforced on save.
 */
class SchemaInlineCompositionTest extends TestCase {

	/**
	 * The URL generator.
	 *
	 * @var IURLGenerator
	 */
	private IURLGenerator $urls;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->urls = $this->createMock(originalClassName: IURLGenerator::class);
		$this->urls->method('getBaseUrl')->willReturn('http://localhost:8080');
	}//end setUp()

	/**
	 * An asset schema with the given composition.
	 *
	 * @param array<string, array<mixed>> $composition Keyword => entries.
	 *
	 * @return Schema
	 */
	private function asset(array $composition): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setUuid('00000000-0000-4000-8000-000000002579');
		$schema->setSlug('asset');
		$schema->setTitle('Asset');
		$schema->setProperties(
			[
				'category'  => ['type' => 'string'],
				'listPrice' => ['type' => 'number'],
				'fuelType'  => ['type' => 'string'],
				'email'     => ['type' => 'string'],
				'phone'     => ['type' => 'string'],
			]
		);
		$schema->setAllOf(($composition['allOf'] ?? null));
		$schema->setOneOf(($composition['oneOf'] ?? null));
		$schema->setAnyOf(($composition['anyOf'] ?? null));

		return $schema;
	}//end asset()

	/**
	 * The save path's verdict on a record.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $record The record.
	 *
	 * @return bool True when the save path accepts it.
	 */
	private function accepts(Schema $schema, array $record): bool {
		$handler = new ValidateObject(
			schemas: new ValidationSchemaSource(
				config: $this->createMock(originalClassName: IAppConfig::class),
				schemaMapper: $this->createMock(originalClassName: SchemaMapper::class),
				urlGenerator: $this->urls
			),
			lookups: new ValidationLookups(
				objectMapper: $this->createMock(originalClassName: MagicMapper::class),
				userManager: $this->createMock(originalClassName: IUserManager::class)
			),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		return $handler->validateObject($record, $schema)->isValid();
	}//end accepts()

	/**
	 * Fields required only when the category is vehicle (`allOf` + `if`/`then`, stored `then: {}` style included).
	 *
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function vehicles(): array {
		return [
			'an incomplete vehicle is refused'   => [['category' => 'vehicle', 'listPrice' => 30000], false],
			'a complete vehicle is accepted'     => [['category' => 'vehicle', 'listPrice' => 30000, 'fuelType' => 'electric'], true],
			'another category needs neither'     => [['category' => 'laptop'], true],
		];
	}//end vehicles()

	/**
	 * A conditional-required block in allOf is enforced.
	 *
	 * @param array<string, mixed> $record   The record.
	 * @param bool                 $accepted Whether it should be accepted.
	 *
	 * @return void
	 */
	#[DataProvider('vehicles')]
	/**
	 * @spec openspec/specs/object-validation/spec.md#requirement-a-schemas-inline-composition-subschemas-are-enforced
	 */
	public function testAConditionalRequiredInAllOfIsEnforced(array $record, bool $accepted): void {
		$schema = $this->asset(
			composition: [
				'allOf' => [
					[
						'if'   => ['properties' => ['category' => ['const' => 'vehicle']], 'required' => ['category']],
						'then' => ['required' => ['listPrice', 'fuelType']],
						'else' => [],
					],
				],
			]
		);

		$this->assertSame(expected: $accepted, actual: $this->accepts(schema: $schema, record: $record));
	}//end testAConditionalRequiredInAllOfIsEnforced()

	/**
	 * A discriminated union in oneOf is enforced: exactly one branch must hold.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-validation/spec.md#requirement-a-schemas-inline-composition-subschemas-are-enforced
	 */
	public function testADiscriminatedUnionInOneOfIsEnforced(): void {
		$schema = $this->asset(
			composition: [
				'oneOf' => [
					['properties' => ['category' => ['const' => 'vehicle']], 'required' => ['fuelType']],
					['properties' => ['category' => ['const' => 'laptop']], 'required' => ['listPrice']],
				],
			]
		);

		$this->assertTrue(condition: $this->accepts(schema: $schema, record: ['category' => 'vehicle', 'fuelType' => 'diesel']));
		$this->assertFalse(condition: $this->accepts(schema: $schema, record: ['category' => 'vehicle', 'listPrice' => 1]));
	}//end testADiscriminatedUnionInOneOfIsEnforced()

	/**
	 * "At least one of" in anyOf is enforced.
	 *
	 * @return void
	 */
	public function testAtLeastOneOfInAnyOfIsEnforced(): void {
		$schema = $this->asset(composition: ['anyOf' => [['required' => ['email']], ['required' => ['phone']]]]);

		$this->assertTrue(condition: $this->accepts(schema: $schema, record: ['phone' => '0612345678']));
		$this->assertFalse(condition: $this->accepts(schema: $schema, record: ['category' => 'contact']));
	}//end testAtLeastOneOfInAnyOfIsEnforced()

	/**
	 * Entries that name another schema stay with SchemaComposition and are not handed to the validator.
	 *
	 * @return void
	 */
	public function testReferencesToOtherSchemasAreLeftOut(): void {
		$schema = $this->asset(
			composition: [
				'allOf' => ['person', ['$ref' => '#/components/schemas/Party'], ['required' => ['category']]],
				'oneOf' => ['person', ['required' => ['email']]],
				'anyOf' => [42],
			]
		);

		$document = $schema->getSchemaObject($this->urls);

		$this->assertCount(expectedCount: 1, haystack: $document->allOf);
		$this->assertSame(expected: ['category'], actual: $document->allOf[0]->required);
		$this->assertObjectNotHasProperty(propertyName: 'oneOf', object: $document);
		$this->assertObjectNotHasProperty(propertyName: 'anyOf', object: $document);
	}//end testReferencesToOtherSchemasAreLeftOut()

	/**
	 * A schema without composition keeps the document it had.
	 *
	 * @return void
	 */
	public function testASchemaWithoutCompositionGetsNoKeywords(): void {
		$document = $this->asset(composition: [])->getSchemaObject($this->urls);

		$this->assertObjectNotHasProperty(propertyName: 'allOf', object: $document);
		$this->assertObjectNotHasProperty(propertyName: 'oneOf', object: $document);
		$this->assertObjectNotHasProperty(propertyName: 'anyOf', object: $document);
	}//end testASchemaWithoutCompositionGetsNoKeywords()
}//end class
