<?php

/**
 * The cache ids of a delete's resolved object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DeletionTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(DeletionTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class DeletionTargetTest extends TestCase {

	private function target(?string $register, ?string $schema): DeletionTarget {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);

		return new DeletionTarget(object: $object, register: null, schema: null);
	}

	public function testANumericRegisterAndSchemaBecomeIntegers(): void {
		$target = $this->target(register: '12', schema: '7');

		$this->assertSame(12, $target->registerCacheId());
		$this->assertSame(7, $target->schemaCacheId());
	}

	public function testASlugIsNotACacheId(): void {
		$target = $this->target(register: 'persons', schema: 'person');

		$this->assertNull($target->registerCacheId());
		$this->assertNull($target->schemaCacheId());
	}

	public function testMissingIdsGiveNull(): void {
		$target = $this->target(register: null, schema: null);

		$this->assertNull($target->registerCacheId());
		$this->assertNull($target->schemaCacheId());
	}

	public function testTheTwoIdsAreJudgedSeparately(): void {
		$target = $this->target(register: '3', schema: 'person');

		$this->assertSame(3, $target->registerCacheId());
		$this->assertNull($target->schemaCacheId());
	}
}
