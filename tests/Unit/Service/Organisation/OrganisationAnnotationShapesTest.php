<?php

/**
 * The shapes `x-openregister-organisation` and its target property may take.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Organisation\OrganisationAnnotation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * A decoded-JSON object reads like an array; a blank or non-string target is no declaration.
 */
#[CoversClass(\OCA\OpenRegister\Service\Organisation\OrganisationAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\AnnotationVocabulary::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationPropertyShape::class)]
final class OrganisationAnnotationShapesTest extends TestCase {

	/**
	 * A schema whose configuration carries the given declaration.
	 *
	 * @param mixed $declaration The annotation's value.
	 *
	 * @return Schema The schema.
	 */
	private function schemaDeclaring(mixed $declaration): Schema {
		$schema = new Schema();
		$schema->setConfiguration([OrganisationAnnotation::ANNOTATION => $declaration]);

		return $schema;
	}//end schemaDeclaring()

	/**
	 * A declaration given as an object (decoded JSON) names its property like an array does.
	 *
	 * @return void
	 */
	public function testAnObjectDeclarationNamesItsProperty(): void {
		$declaration = new stdClass();
		$declaration->fromProperty = 'organization';

		$this->assertSame('organization', OrganisationAnnotation::propertyOf(schema: $this->schemaDeclaring(declaration: $declaration)));
	}//end testAnObjectDeclarationNamesItsProperty()

	/**
	 * A blank or non-string target names no property, so the schema declares none.
	 *
	 * @return void
	 */
	public function testABlankOrNonStringTargetIsNoDeclaration(): void {
		$this->assertNull(OrganisationAnnotation::propertyOf(schema: $this->schemaDeclaring(declaration: ['fromProperty' => '   '])));
		$this->assertNull(OrganisationAnnotation::propertyOf(schema: $this->schemaDeclaring(declaration: ['fromProperty' => 7])));
		$this->assertNull(OrganisationAnnotation::propertyOf(schema: $this->schemaDeclaring(declaration: 'organization')));
		$this->assertNull(OrganisationAnnotation::propertyOf(schema: null));
	}//end testABlankOrNonStringTargetIsNoDeclaration()

	/**
	 * An object declaration is checked like an array: a sound one has no refusals.
	 *
	 * @return void
	 */
	public function testAnObjectDeclarationIsCheckedLikeAnArray(): void {
		$declaration = new stdClass();
		$declaration->fromProperty = 'organization';

		$this->assertSame([], OrganisationAnnotation::refusals($declaration, ['organization' => ['type' => 'string']]));
	}//end testAnObjectDeclarationIsCheckedLikeAnArray()

	/**
	 * A target defined as an object with a string type can carry an organisation.
	 *
	 * @return void
	 */
	public function testAnObjectPropertyDefinitionOfTypeStringIsAccepted(): void {
		$definition = new stdClass();
		$definition->type = 'string';

		$this->assertSame([], OrganisationAnnotation::refusals(['fromProperty' => 'organization'], ['organization' => $definition]));
	}//end testAnObjectPropertyDefinitionOfTypeStringIsAccepted()

	/**
	 * A nullable string (`["null", "string"]`) can carry an organisation; a nullable integer cannot.
	 *
	 * @return void
	 */
	public function testANullableStringTypeIsAcceptedAndANullableIntegerRefused(): void {
		$this->assertSame(
			[],
			OrganisationAnnotation::refusals(['fromProperty' => 'organization'], ['organization' => ['type' => ['null', 'string']]])
		);
		$this->assertSame(
			['"organization" must be a string or a reference, so it can name an organisation.'],
			OrganisationAnnotation::refusals(['fromProperty' => 'organization'], ['organization' => ['type' => ['null', 'integer']]])
		);
	}//end testANullableStringTypeIsAcceptedAndANullableIntegerRefused()

	/**
	 * A target whose definition is not an array or object (a bare string) cannot carry an organisation.
	 *
	 * @return void
	 */
	public function testANonArrayPropertyDefinitionIsRefused(): void {
		$this->assertSame(
			['"organization" must be a string or a reference, so it can name an organisation.'],
			OrganisationAnnotation::refusals(['fromProperty' => 'organization'], ['organization' => 'string'])
		);
	}//end testANonArrayPropertyDefinitionIsRefused()

	/**
	 * A reference property can carry an organisation.
	 *
	 * @return void
	 */
	public function testAReferencePropertyIsAccepted(): void {
		$this->assertSame(
			[],
			OrganisationAnnotation::refusals(['fromProperty' => 'unit'], ['unit' => ['type' => 'object', '$ref' => 'organisation']])
		);
	}//end testAReferencePropertyIsAccepted()
}//end class
