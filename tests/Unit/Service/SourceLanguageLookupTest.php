<?php

/**
 * SourceLanguageLookup: what the translation projection reads to find a property's source language.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PropertySourceLanguage;
use OCA\OpenRegister\Service\SourceLanguageLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The lookup answers with the object's override, then the schema's declaration, then the register default, then `nl`.
 */
#[CoversClass(SourceLanguageLookup::class)]
#[UsesClass(PropertySourceLanguage::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ObjectEntity::class)]
final class SourceLanguageLookupTest extends TestCase {

	/**
	 * A schema whose `title` property declares German as its source language.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setProperties(['title' => ['type' => 'string', 'sourceLanguage' => 'de'], 'summary' => ['type' => 'string']]);

		return $schema;
	}//end schema()

	/**
	 * An object body with the given data.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private static function object(array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject($data);

		return $object;
	}//end object()

	/**
	 * The object's own `_translationMeta` wins over the schema and the register.
	 *
	 * @return void
	 */
	public function testTheObjectOverrideWins(): void {
		$object = self::object(data: ['_translationMeta' => ['title' => ['sourceLanguage' => 'fr']]]);

		$lookup = new SourceLanguageLookup(schema: self::schema(), object: $object, property: 'title', registerDefault: 'en');

		$this->assertSame(expected: 'fr', actual: $lookup->sourceLanguage());
	}//end testTheObjectOverrideWins()

	/**
	 * Without an override the schema property's declaration answers.
	 *
	 * @return void
	 */
	public function testTheSchemaDeclarationAnswersWithoutAnOverride(): void {
		$lookup = new SourceLanguageLookup(schema: self::schema(), object: self::object(data: []), property: 'title', registerDefault: 'en');

		$this->assertSame(expected: 'de', actual: $lookup->sourceLanguage());
	}//end testTheSchemaDeclarationAnswersWithoutAnOverride()

	/**
	 * A property that declares nothing falls back to the register default.
	 *
	 * @return void
	 */
	public function testTheRegisterDefaultAnswersForAnUndeclaredProperty(): void {
		$lookup = new SourceLanguageLookup(schema: self::schema(), object: self::object(data: []), property: 'summary', registerDefault: 'en');

		$this->assertSame(expected: 'en', actual: $lookup->sourceLanguage());
	}//end testTheRegisterDefaultAnswersForAnUndeclaredProperty()

	/**
	 * With no override, declaration or register default the answer is Dutch.
	 *
	 * @return void
	 */
	public function testDutchAnswersWhenNothingIsDeclared(): void {
		$lookup = new SourceLanguageLookup(schema: self::schema(), object: self::object(data: []), property: 'summary', registerDefault: '');

		$this->assertSame(expected: 'nl', actual: $lookup->sourceLanguage());
	}//end testDutchAnswersWhenNothingIsDeclared()

	/**
	 * An empty override string is ignored, so the schema declaration still answers.
	 *
	 * @return void
	 */
	public function testAnEmptyOverrideIsIgnored(): void {
		$object = self::object(data: ['_translationMeta' => ['title' => ['sourceLanguage' => '']]]);

		$lookup = new SourceLanguageLookup(schema: self::schema(), object: $object, property: 'title', registerDefault: 'en');

		$this->assertSame(expected: 'de', actual: $lookup->sourceLanguage());
	}//end testAnEmptyOverrideIsIgnored()

	/**
	 * The lookup keeps what it was given, read-only.
	 *
	 * @return void
	 */
	public function testTheLookupHoldsItsInputs(): void {
		$schema = self::schema();
		$object = self::object(data: []);

		$lookup = new SourceLanguageLookup(schema: $schema, object: $object, property: 'title', registerDefault: 'en');

		$this->assertSame(expected: $schema, actual: $lookup->schema);
		$this->assertSame(expected: $object, actual: $lookup->object);
		$this->assertSame(expected: 'title', actual: $lookup->property);
		$this->assertSame(expected: 'en', actual: $lookup->registerDefault);
	}//end testTheLookupHoldsItsInputs()
}//end class
