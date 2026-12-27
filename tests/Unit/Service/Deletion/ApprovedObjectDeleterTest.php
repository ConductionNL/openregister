<?php

/**
 * ApprovedObjectDeleterTest — the approved-destruction delete on its own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Deletion
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use LogicException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;

namespace OCA\OpenRegister\Tests\Unit\Service\Deletion;

use LogicException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Deletion\ApprovedObjectDeleter;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\DeletionRequest;
use OCA\OpenRegister\Service\Object\RetentionDestructionInterface;
use PHPUnit\Framework\TestCase;

/**
 * The delete runs once, as the system, inside the given scope, and refuses without a deleter.
 */
final class ApprovedObjectDeleterTest extends TestCase {

	public function testDeleteRunsInsideTheScopeAsTheSystem(): void {
		$frame = $this->createMock(RetentionDestructionInterface::class);
		$frame->expects($this->once())->method('run')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$deleter = $this->createMock(DeleteObject::class);
		$deleter->expects($this->once())->method('deleteObject')->willReturnCallback(
			function (DeletionRequest $request, bool $rbac, bool $multitenancy): bool {
				$this->assertSame(['5', '7', 'u-1', false], [$request->register, $request->schema, $request->uuid, $request->options->permanent]);
				$this->assertFalse($rbac);
				$this->assertFalse($multitenancy);
				return false;
			}
		);

		$deleted = (new ApprovedObjectDeleter(deleter: $deleter, retentionDestruction: $frame))->delete(
			new ObjectDeletion(uuid: 'u-1', target: new ObjectFindTarget(register: '5', schema: '7'), permanent: false)
		);

		$this->assertFalse($deleted);
	}

	public function testWithoutADeleterItIsALogicError(): void {
		$this->expectException(LogicException::class);
		(new ApprovedObjectDeleter())->delete(new ObjectDeletion(uuid: 'u-1'));
	}
}//end class
