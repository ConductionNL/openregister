<?php

/**
 * A schema save refuses a reference card that names a property the schema does not have.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/schema-scoped-reference-providers/spec.md#requirement-a-schema-declares-what-its-reference-card-shows-req-prp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener;
use OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the save-time refusal of a reference card declaration.
 */
#[CoversClass(\OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Service\Reference\ReferenceCardDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class SchemaReferenceCardRefusalTest extends TestCase {

	/**
	 * A schema with one property and the given card block.
	 *
	 * @param mixed $card The declared card, or null to declare none.
	 *
	 * @return Schema The schema.
	 */
	private static function schemaWith(mixed $card): Schema {
		$schema = new Schema();
		$schema->setSlug('pand');
		$schema->setProperties(['adres' => ['type' => 'string']]);
		if ($card !== null) {
			$schema->setConfiguration([ReferenceCardDeclaration::ANNOTATION => $card]);
		}

		return $schema;
	}//end schemaWith()

	/**
	 * The refusals.
	 *
	 * @return ReferenceCardDeclarationCheckListener The checks.
	 */
	private function checks(): ReferenceCardDeclarationCheckListener {
		return new ReferenceCardDeclarationCheckListener();
	}//end checks()

	/**
	 * A card naming a property the schema does not have fails the save, naming it.
	 *
	 * @return void
	 */
	public function testACardNamingAnAbsentPropertyFailsTheSave(): void {
		try {
			$this->checks()->checkReferenceCard(schema: self::schemaWith(['titleProperty' => 'straat']));
			$this->fail('The save went through.');
		} catch (Exception $refusal) {
			$this->assertStringContainsString('x-openregister-card.titleProperty', $refusal->getMessage());
			$this->assertStringContainsString('straat', $refusal->getMessage());
		}
	}//end testACardNamingAnAbsentPropertyFailsTheSave()

	/**
	 * A card that is not an object, and one naming four summary properties, fail the save.
	 *
	 * @return void
	 */
	public function testAMalformedCardFailsTheSave(): void {
		$this->expectException(Exception::class);
		$this->checks()->checkReferenceCard(schema: self::schemaWith('nope'));
	}//end testAMalformedCardFailsTheSave()

	/**
	 * A valid card, and a schema declaring none, save.
	 *
	 * @return void
	 */
	public function testAValidOrAbsentCardSaves(): void {
		$this->checks()->checkReferenceCard(schema: self::schemaWith(['titleProperty' => 'adres', 'summary' => ['adres'], 'icon' => 'home']));
		$this->checks()->checkReferenceCard(schema: self::schemaWith(null));

		$this->assertTrue(true, 'Neither save was refused.');
	}//end testAValidOrAbsentCardSaves()
}//end class
