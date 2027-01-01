<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\ClassifiedObject;
use PHPUnit\Framework\TestCase;

/**
 * An object read against its scale: its uuid and the label in the scale's property.
 *
 * @covers \OCA\OpenRegister\Service\Rbac\ClassifiedObject
 * @uses   \OCA\OpenRegister\Service\Rbac\ClassificationScale
 */
final class ClassifiedObjectTest extends TestCase {

	/**
	 * An entity with the given data and uuid u9.
	 *
	 * @param array<string, mixed>|null $data The object's data.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(?array $data): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('u9');
		$object->setObject($data);
		return $object;
	}

	public function testItReadsTheLabelFromTheScalesProperty(): void {
		$scale      = ClassificationScaleTest::zgw();
		$classified = new ClassifiedObject($scale, self::entity(['titel' => 'x', 'vertrouwelijkheidaanduiding' => 'geheim']));
		$this->assertSame('geheim', $classified->label());
		$this->assertSame('u9', $classified->objectId());
		$this->assertSame($scale, $classified->scale);
	}

	public function testAnAbsentLabelOrNoDataIsNull(): void {
		$this->assertNull((new ClassifiedObject(ClassificationScaleTest::zgw(), self::entity(['titel' => 'x'])))->label());
		$this->assertNull((new ClassifiedObject(ClassificationScaleTest::zgw(), self::entity(null)))->label());
	}
}
