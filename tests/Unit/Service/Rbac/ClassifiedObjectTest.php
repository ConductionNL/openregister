<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\ClassifiedObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An object read against its scale: its uuid and the label in the scale's property.
 */
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ClassifiedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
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
		$classified = new ClassifiedObject(scale: $scale, object: self::entity(data: ['titel' => 'x', 'vertrouwelijkheidaanduiding' => 'geheim']));
		$this->assertSame(expected: 'geheim', actual: $classified->label());
		$this->assertSame(expected: 'u9', actual: $classified->objectId());
		$this->assertSame(expected: $scale, actual: $classified->scale);
	}

	public function testAnAbsentLabelOrNoDataIsNull(): void {
		$this->assertNull(actual: (new ClassifiedObject(scale: ClassificationScaleTest::zgw(), object: self::entity(data: ['titel' => 'x'])))->label());
		$this->assertNull(actual: (new ClassifiedObject(scale: ClassificationScaleTest::zgw(), object: self::entity(data: null)))->label());
	}
}
