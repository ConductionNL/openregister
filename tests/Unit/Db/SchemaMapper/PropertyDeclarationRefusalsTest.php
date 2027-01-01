<?php

/**
 * The save-time check of an app's form declaration, with a schema as an import carries it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals;
use OCA\OpenRegister\Service\Schemas\ExtendingFormDeclaration;
use OCA\OpenRegister\Service\Schemas\PropertyVocabularyException;
use OCA\OpenRegister\Service\Schemas\SchemaDeclarationValidators;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A schema carrying a form declaration passes the save check, or is refused naming the role.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class PropertyDeclarationRefusalsTest extends TestCase {

	/**
	 * A case type schema whose `caseType` property carries the declaration, as dossiq ships it.
	 *
	 * @param array<string, string> $extraRoles Roles mapped beside the shipped six.
	 *
	 * @return Schema The schema.
	 */
	private function caseTypeSchema(array $extraRoles): Schema {
		$declaration = [
			'app' => 'dossiq',
			'form' => 'property-definition-management',
			'definitions' => 'caseTypeFieldDefinition',
			'map' => array_merge(
				[
					'title' => 'name',
					'description' => 'description',
					'type' => 'propertyType',
					'enum' => 'enumValues',
					'required' => 'isRequired',
					'default' => 'defaultValue',
				],
				$extraRoles
			),
		];

		$schema = new Schema();
		$schema->setTitle('Zaaktype');
		$schema->setProperties(
			[
				'naam' => ['type' => 'string'],
				'caseType' => ['type' => 'string', ExtendingFormDeclaration::ANNOTATION => $declaration],
			]
		);

		return $schema;
	}//end caseTypeSchema()

	/**
	 * The forwarded keys of the declaration the saved schema still carries.
	 *
	 * @param Schema $schema The schema after the check.
	 *
	 * @return array<int, string> The forwarded keys.
	 */
	private function forwardsOf(Schema $schema): array {
		$declaration = $schema->getProperties()['caseType'][ExtendingFormDeclaration::ANNOTATION];

		return SchemaDeclarationValidators::extendingForm()->forwards(annotation: $declaration);
	}//end forwardsOf()

	/**
	 * A declaration that maps hideOnCreate passes the save check and keeps the declaration.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-a-declaration-that-maps-hideoncreate-is-accepted
	 *
	 * @return void
	 */
	public function testADeclarationThatMapsHideOnCreateIsAccepted(): void {
		$schema = $this->caseTypeSchema(extraRoles: ['hideOnCreate' => 'hideOnCreate']);

		(new PropertyDeclarationRefusals())->checkExtendingForm(schema: $schema);

		$kept = $schema->getProperties()['caseType'][ExtendingFormDeclaration::ANNOTATION];
		$this->assertSame('hideOnCreate', $kept['map']['hideOnCreate']);
		$this->assertSame([], SchemaDeclarationValidators::extendingForm()->validate(annotation: $kept));
		$this->assertNotContains('hideOnCreate', $this->forwardsOf(schema: $schema));
	}//end testADeclarationThatMapsHideOnCreateIsAccepted()

	/**
	 * A declaration that maps sort, group and placeholder passes the save check and forwards none of them.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#scenario-a-declaration-that-maps-the-layout-roles-is-accepted
	 *
	 * @return void
	 */
	public function testADeclarationThatMapsTheLayoutRolesIsAccepted(): void {
		$schema = $this->caseTypeSchema(extraRoles: ['sort' => 'order', 'group' => 'group', 'placeholder' => 'placeholder']);

		(new PropertyDeclarationRefusals())->checkExtendingForm(schema: $schema);

		$kept = $schema->getProperties()['caseType'][ExtendingFormDeclaration::ANNOTATION];
		$this->assertSame([], SchemaDeclarationValidators::extendingForm()->validate(annotation: $kept));
		$forwards = $this->forwardsOf(schema: $schema);
		foreach (['sort', 'group', 'placeholder'] as $role) {
			$this->assertArrayHasKey($role, $kept['map']);
			$this->assertNotContains($role, $forwards);
		}

		$this->assertCount(6, $forwards);
	}//end testADeclarationThatMapsTheLayoutRolesIsAccepted()

	/**
	 * The same check refuses a role nobody defines and names it, so the two passes above are not vacuous.
	 *
	 * @return void
	 */
	public function testARoleNobodyDefinesIsRefusedAtSaveNamingIt(): void {
		$schema = $this->caseTypeSchema(extraRoles: ['hideOnEdit' => 'hideOnEdit']);

		$this->expectException(PropertyVocabularyException::class);
		$this->expectExceptionMessage("'hideOnEdit'");

		(new PropertyDeclarationRefusals())->checkExtendingForm(schema: $schema);
	}//end testARoleNobodyDefinesIsRefusedAtSaveNamingIt()
}//end class
