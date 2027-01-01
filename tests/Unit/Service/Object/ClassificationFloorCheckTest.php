<?php

/**
 * ClassificationFloorCheck unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Listener\CodedValueValidationListener;
use OCA\OpenRegister\Listener\DependentValueListener;
use OCA\OpenRegister\Service\Object\ClassificationFloorCheck;
use OCA\OpenRegister\Service\Object\ObjectSaveChecks;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A validate-only call refuses a label below the declared floor, read on the object or behind its reference.
 *
 * @spec openspec/specs/classification-clearance/spec.md#requirement-a-write-may-raise-a-classification-and-not-lower-it-below-its-floor
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\ClassificationFloorCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectSaveChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationLimits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ClassificationFloorCheckTest extends TestCase {

	/**
	 * A document schema whose floor is the type's level, behind the `type` reference.
	 *
	 * @return Schema
	 */
	private static function documentSchema(): Schema {
		$schema = new Schema();
		$schema->setSlug('document');
		$schema->setProperties(['label' => ['type' => 'string'], 'type' => ['type' => 'string']]);
		$schema->setConfiguration([
			ClassificationScale::ANNOTATION => [
				'property' => 'label',
				'levels' => ['openbaar', 'intern', 'vertrouwelijk', 'geheim'],
				'floor' => ['property' => 'label', 'sourceRelation' => 'type'],
			],
		]);

		return $schema;
	}//end documentSchema()

	/**
	 * The check, with the referenced type at the given level.
	 *
	 * @param string|null $typeLevel The type's label, or null when the type cannot be read.
	 *
	 * @return ClassificationFloorCheck
	 */
	private function check(?string $typeLevel): ClassificationFloorCheck {
		$objects = $this->createMock(MagicMapperInterface::class);
		if ($typeLevel === null) {
			$objects->method('find')->willThrowException(new DoesNotExistException('gone'));
			return new ClassificationFloorCheck(objects: $objects);
		}

		$type = new ObjectEntity();
		$type->setObject(['label' => $typeLevel]);
		$objects->method('find')->with('type-1', null, null, false, false, false)->willReturn($type);

		return new ClassificationFloorCheck(objects: $objects);
	}//end check()

	public function testALabelBelowTheTypesFloorIsRefusedNamingBothLevels(): void {
		$violations = $this->check('vertrouwelijk')->check(['label' => 'intern', 'type' => 'type-1'], self::documentSchema(), null);

		$this->assertCount(1, $violations);
		$this->assertSame('label', $violations[0]['property']);
		$this->assertSame(ClassificationFloorCheck::RULE, $violations[0]['rule']);
		$this->assertStringContainsString('"intern"', $violations[0]['message']);
		$this->assertStringContainsString('"vertrouwelijk"', $violations[0]['message']);
	}//end testALabelBelowTheTypesFloorIsRefusedNamingBothLevels()

	public function testALabelAtOrAboveTheFloorPasses(): void {
		foreach (['vertrouwelijk', 'geheim'] as $label) {
			$this->assertSame([], $this->check('vertrouwelijk')->check(['label' => $label, 'type' => 'type-1'], self::documentSchema(), null), $label);
		}
	}//end testALabelAtOrAboveTheFloorPasses()

	public function testAFloorThatCannotBeReadRefusesNothing(): void {
		$this->assertSame([], $this->check(null)->check(['label' => 'openbaar', 'type' => 'type-1'], self::documentSchema(), null));
	}//end testAFloorThatCannotBeReadRefusesNothing()

	public function testASchemaWithoutABlockRefusesNothing(): void {
		$this->assertSame([], $this->check('geheim')->check(['label' => 'openbaar'], new Schema(), null));
	}//end testASchemaWithoutABlockRefusesNothing()

	public function testTheValidateOnlyChecksRunTheFloorAfterTheOthers(): void {
		$coded = $this->createMock(CodedValueValidationListener::class);
		$coded->method('check')->willReturn([]);
		$dependent = $this->createMock(DependentValueListener::class);
		$dependent->method('check')->willReturn([]);
		$floor = $this->check('vertrouwelijk');

		$checks = new ObjectSaveChecks($coded, $dependent, $floor);

		$this->assertSame([$coded, $dependent, $floor], $checks->all());
		$this->assertSame(
			[ClassificationFloorCheck::RULE],
			array_column($checks->violations(['label' => 'intern', 'type' => 'type-1'], self::documentSchema(), null), 'rule')
		);
	}//end testTheValidateOnlyChecksRunTheFloorAfterTheOthers()
}//end class
