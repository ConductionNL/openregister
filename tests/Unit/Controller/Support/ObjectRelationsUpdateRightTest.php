<?php

/**
 * Unit test for ObjectRelationsUpdateRight.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectRelationsUpdateRight;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Reading an object is not enough to change what hangs off it.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectRelationsUpdateRight::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
class ObjectRelationsUpdateRightTest extends TestCase {
	public function testASchemaThatDoesNotResolveRefuses(): void {
		$access = $this->createMock(ObjectReadAccessInterface::class);
		$access->method('schemaOf')->willReturn(null);
		$permissions = $this->createMock(PermissionCheckInterface::class);
		$permissions->expects($this->never())->method('hasPermission');

		$this->assertFalse((new ObjectRelationsUpdateRight(access: $access, permissions: $permissions))->allows(object: new ObjectEntity()));
	}

	public function testTheAnswerIsThePermissionCheckForTheUpdateAction(): void {
		$access = $this->createMock(ObjectReadAccessInterface::class);
		$access->method('schemaOf')->willReturn(new Schema());
		$asked = [];
		$permissions = $this->createMock(PermissionCheckInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(
			static function (PermissionAsk $ask) use (&$asked): bool {
				$asked[] = $ask;
				return count($asked) === 1;
			}
		);
		$right = new ObjectRelationsUpdateRight(access: $access, permissions: $permissions);

		$this->assertTrue($right->allows(object: new ObjectEntity()));
		$this->assertFalse($right->allows(object: new ObjectEntity()));
		$this->assertCount(2, $asked);
	}
}
