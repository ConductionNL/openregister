<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectSaveCheck;
use OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorCheck;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * A validate-only call answers the classification floor before the write.
 *
 * @covers \OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorCheck
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\Schema\AnnotationVocabulary
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses   \OCA\OpenRegister\Service\Rbac\ClassificationLimits
 * @uses   \OCA\OpenRegister\Service\Rbac\ClassificationScale
 * @uses   \OCA\OpenRegister\Exception\ValidationException
 */
final class ClassificationFloorCheckTest extends TestCase {

	private const LEVELS = ['openbaar', 'intern', 'zaakvertrouwelijk', 'geheim'];

	/**
	 * A document schema whose floor sits on the document type it references.
	 *
	 * @param bool $withBlock Whether the schema carries the classification block.
	 *
	 * @return Schema
	 */
	private static function schema(bool $withBlock=true): Schema {
		$schema = new Schema();
		$schema->setSlug('document');
		$schema->setProperties(
			[
				'vertrouwelijkheidaanduiding' => ['type' => 'string'],
				'documentType' => ['type' => 'string'],
			]
		);
		if ($withBlock === true) {
			$schema->setConfiguration(
				[
					ClassificationScale::ANNOTATION => [
						'property' => 'vertrouwelijkheidaanduiding',
						'levels' => self::LEVELS,
						'floor' => ['property' => 'vertrouwelijkheidaanduiding', 'sourceRelation' => 'documentType'],
					],
				]
			);
		}

		return $schema;
	}

	/**
	 * A check whose mapper resolves `type-1` to a `zaakvertrouwelijk` document type.
	 *
	 * @return ClassificationFloorCheck
	 */
	private function check(): ClassificationFloorCheck {
		$type = new ObjectEntity();
		$type->setObject(['vertrouwelijkheidaanduiding' => 'zaakvertrouwelijk']);
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('find')->willReturnCallback(
			static function (string|int $identifier) use ($type): ObjectEntity {
				if ($identifier === 'type-1') {
					return $type;
				}

				throw new DoesNotExistException('not found');
			}
		);

		return new ClassificationFloorCheck($mapper);
	}

	public function testItIsASaveCheck(): void {
		$this->assertTrue(is_a(ClassificationFloorCheck::class, ObjectSaveCheck::class, true));
	}

	public function testALabelBelowTheFloorIsOneViolationOnTheLabelProperty(): void {
		$violations = $this->check()->check(['vertrouwelijkheidaanduiding' => 'openbaar', 'documentType' => 'type-1'], self::schema(), null);

		$this->assertSame(
			[[
				'property' => 'vertrouwelijkheidaanduiding',
				'message' => 'Classification "openbaar" is below the floor "zaakvertrouwelijk" for this object',
				'rule' => ClassificationFloorCheck::RULE,
			]],
			$violations
		);
	}

	public function testALabelAtOrAboveTheFloorPasses(): void {
		$check = $this->check();

		$this->assertSame([], $check->check(['vertrouwelijkheidaanduiding' => 'zaakvertrouwelijk', 'documentType' => 'type-1'], self::schema(), null));
		$this->assertSame([], $check->check(['vertrouwelijkheidaanduiding' => 'geheim', 'documentType' => 'type-1'], self::schema(), null));
	}

	public function testAFloorThatCannotBeReadOrASchemaWithoutABlockPasses(): void {
		$check = $this->check();

		$this->assertSame([], $check->check(['vertrouwelijkheidaanduiding' => 'openbaar', 'documentType' => 'missing'], self::schema(), null));
		$this->assertSame([], $check->check(['vertrouwelijkheidaanduiding' => 'openbaar', 'documentType' => 'type-1'], self::schema(false), null));
	}
}//end class
