<?php

/**
 * ReferencingObject carries the uuid, register, schema and data unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

use OCA\OpenRegister\Service\Merge\ReferencingObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ReferencingObject carries the uuid, register, schema and data unchanged.
 */
#[CoversClass(ReferencingObject::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Merge\ReferenceMove::class)]
final class ReferencingObjectTest extends TestCase {
	public function testCarriesEveryPart(): void {
		$object = new ReferencingObject(uuid: 'u-1', register: '3', schema: null, data: ['a' => 1]);

		self::assertSame('u-1', $object->uuid);
		self::assertSame('3', $object->register);
		self::assertNull($object->schema);
		self::assertSame(['a' => 1], $object->data);
	}

	public function testMoveOfCarriesTheObjectsIdentityAndTheFieldChange(): void {
		$object = new ReferencingObject(uuid: 'u-1', register: '3', schema: '7', data: ['ref' => 'old']);

		$move = $object->moveOf(path: 'ref', before: 'old', after: ['new']);

		self::assertSame('u-1', $move->objectUuid);
		self::assertSame('3', $move->register);
		self::assertSame('7', $move->schema);
		self::assertSame('ref', $move->path);
		self::assertSame('old', $move->before);
		self::assertSame(['new'], $move->after);
	}
}
