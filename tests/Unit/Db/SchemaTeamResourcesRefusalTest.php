<?php

/**
 * A schema save refuses a team-page declaration that names no property, or one the schema does not have.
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
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\TeamResourcesDeclarationCheckListener;
use OCA\OpenRegister\Reference\TeamResourceDeclaration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the save-time refusal of a team-page declaration.
 */
#[CoversClass(\OCA\OpenRegister\Listener\TeamResourcesDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
final class SchemaTeamResourcesRefusalTest extends TestCase {

	/**
	 * A schema with one property and the given declaration.
	 *
	 * @param mixed $block The declared block, or null to declare none.
	 *
	 * @return Schema The schema.
	 */
	private static function schemaWith(mixed $block): Schema {
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setProperties(['afdeling' => ['type' => 'string']]);
		if ($block !== null) {
			$schema->setConfiguration([TeamResourceDeclaration::ANNOTATION => $block]);
		}

		return $schema;
	}//end schemaWith()

	/**
	 * The refusals.
	 *
	 * @return TeamResourcesDeclarationCheckListener The checks.
	 */
	private function checks(): TeamResourcesDeclarationCheckListener {
		return new TeamResourcesDeclarationCheckListener();
	}//end checks()

	/**
	 * A declaration naming a property the schema does not have fails the save, naming it.
	 *
	 * @return void
	 */
	public function testADeclarationNamingAnAbsentPropertyFailsTheSave(): void {
		try {
			$this->checks()->checkTeamResources(schema: self::schemaWith(['teamProperty' => 'team']));
			$this->fail('The save went through.');
		} catch (Exception $refusal) {
			$this->assertStringContainsString('x-openregister-team-resources.teamProperty', $refusal->getMessage());
			$this->assertStringContainsString('team', $refusal->getMessage());
		}
	}//end testADeclarationNamingAnAbsentPropertyFailsTheSave()

	/**
	 * A declaration that is not an object, or names no property, fails the save.
	 *
	 * @return void
	 */
	public function testAMalformedDeclarationFailsTheSave(): void {
		foreach (['afdeling', ['teamProperty' => '']] as $block) {
			try {
				$this->checks()->checkTeamResources(schema: self::schemaWith($block));
				$this->fail('The save went through.');
			} catch (Exception $refusal) {
				$this->assertStringContainsString('x-openregister-team-resources', $refusal->getMessage());
			}
		}
	}//end testAMalformedDeclarationFailsTheSave()

	/**
	 * A valid declaration, and a schema declaring none, save.
	 *
	 * @return void
	 */
	public function testAValidOrAbsentDeclarationSaves(): void {
		$this->checks()->checkTeamResources(schema: self::schemaWith(['teamProperty' => 'afdeling']));
		$this->checks()->checkTeamResources(schema: self::schemaWith(null));

		$this->assertTrue(true, 'Neither save was refused.');
	}//end testAValidOrAbsentDeclarationSaves()
}//end class
