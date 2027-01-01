<?php

/**
 * Unit test for FileTransfer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Exception\FileActionRefusedException;
use OCA\OpenRegister\Files\Controller\Support\FileObjectRoute;
use OCA\OpenRegister\Files\Controller\Support\FileTransfer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\FileTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FileActionRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileObjectRoute::class)]
class FileTransferTest extends TestCase {

	private function transfer(): FileTransfer {
		return new FileTransfer(route: new FileObjectRoute(register: 'reg', schema: 'sch', id: 'obj-1'), fileId: 42);
	}

	public function testACopyIsAuditedAsCopiedAndAnswersCreated(): void {
		$copy = $this->transfer();

		$this->assertFalse(condition: $copy->isMove());
		$this->assertSame(expected: 'file.copied', actual: $copy->auditAction());
		$this->assertSame(expected: 201, actual: $copy->successStatus());
	}

	public function testAMoveIsAuditedAsMovedAndAnswersOk(): void {
		$move = $this->transfer()->asMove();

		$this->assertTrue(condition: $move->isMove());
		$this->assertSame(expected: 'file.moved', actual: $move->auditAction());
		$this->assertSame(expected: 200, actual: $move->successStatus());
	}

	public function testAsMoveLeavesTheOriginalACopyAndKeepsTheRequest(): void {
		$copy = $this->transfer();
		$copy->targetRegister = 'other';

		$move = $copy->asMove();

		$this->assertNotSame(expected: $copy, actual: $move);
		$this->assertFalse(condition: $copy->isMove());
		$this->assertSame(expected: 42, actual: $move->fileId);
		$this->assertSame(expected: 'obj-1', actual: $move->route->id);
		$this->assertSame(expected: 'other', actual: $move->targetRegister);
	}

	public function testARefusalAnswersWithItsOwnStatus(): void {
		$refusal = new FileActionRefusedException(message: 'locked', httpStatus: 423);

		$this->assertSame(expected: 423, actual: $this->transfer()->failureStatus(e: $refusal));
	}

	public function testAnyOtherFailureAnswersBadRequest(): void {
		$this->assertSame(expected: 400, actual: $this->transfer()->asMove()->failureStatus(e: new RuntimeException(message: 'disk full')));
	}
}//end class
