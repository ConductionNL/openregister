<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of UploadSession part arithmetic (count, inclusive range, length,
 * missing parts), FileTransfer copy/move semantics (audit action, success and
 * failure statuses) and the FileAccessCheck builder.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\UploadSession;
use OCA\OpenRegister\Exception\FileActionRefusedException;
use OCA\OpenRegister\Files\Controller\Support\FileAccessCheck;
use OCA\OpenRegister\Files\Controller\Support\FileObjectRoute;
use OCA\OpenRegister\Files\Controller\Support\FileTransfer;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\UploadSession::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\FileTransfer::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessCheck::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileObjectRoute::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FileActionRefusedException::class)]
final class UploadPartsAndFileTransferTest extends TestCase {

	private function session(int $size, int $partSize): UploadSession {
		$session = new UploadSession();
		$session->setSize($size);
		$session->setPartSize($partSize);
		return $session;
	}//end session()

	public function testPartCountRoundsUpAndNeverDropsBelowOne(): void {
		$this->assertSame(3, $this->session(25, 10)->partCount());
		$this->assertSame(2, $this->session(20, 10)->partCount());
		$this->assertSame(3, $this->session(21, 10)->partCount());
		$this->assertSame(1, $this->session(0, 10)->partCount());
		$this->assertSame(1, $this->session(25, 0)->partCount());
		$this->assertSame(1, $this->session(25, -4)->partCount());
	}//end testPartCountRoundsUpAndNeverDropsBelowOne()

	public function testPartRangeIsInclusiveAndTheLastPartIsShort(): void {
		$session = $this->session(25, 10);

		$this->assertSame(['n' => 1, 'start' => 0, 'end' => 9], $session->partRange(1));
		$this->assertSame(['n' => 2, 'start' => 10, 'end' => 19], $session->partRange(2));
		$this->assertSame(['n' => 3, 'start' => 20, 'end' => 24], $session->partRange(3));
		$this->assertSame(10, $session->partLength(1));
		$this->assertSame(5, $session->partLength(3));
		$this->assertSame(10, $this->session(20, 10)->partLength(2));
	}//end testPartRangeIsInclusiveAndTheLastPartIsShort()

	public function testMissingPartsFollowTheReceivedOnes(): void {
		$session = $this->session(25, 10);
		$this->assertSame([1, 2, 3], $session->missingParts());

		$session->markReceived(3);
		$session->markReceived(1);
		$session->markReceived(3);
		$this->assertSame([1, 3], $session->receivedParts());
		$this->assertSame('[1,3]', $session->getReceived());
		$this->assertSame([2], $session->missingParts());

		$session->markReceived(2);
		$this->assertSame([], $session->missingParts());
	}//end testMissingPartsFollowTheReceivedOnes()

	public function testCopyAndMoveDifferInActionAndStatus(): void {
		$copy = new FileTransfer(new FileObjectRoute('r', 's', 'o'), 42);
		$move = $copy->asMove();

		$this->assertNotSame($copy, $move);
		$this->assertFalse($copy->isMove());
		$this->assertTrue($move->isMove());
		$this->assertSame(42, $move->fileId);
		$this->assertSame($copy->route, $move->route);
		$this->assertSame('file.copied', $copy->auditAction());
		$this->assertSame('file.moved', $move->auditAction());
		$this->assertSame(201, $copy->successStatus());
		$this->assertSame(200, $move->successStatus());
	}//end testCopyAndMoveDifferInActionAndStatus()

	public function testFailureStatusReadsTheRefusalType(): void {
		$copy = new FileTransfer(new FileObjectRoute('r', 's', 'o'), 42);
		$move = $copy->asMove();

		$this->assertSame(404, $copy->failureStatus(new FileActionRefusedException('Target object not found', FileActionRefusedException::NOT_FOUND)));
		$this->assertSame(423, $move->failureStatus(new FileActionRefusedException('file is locked', FileActionRefusedException::LOCKED)));
		$this->assertSame(403, $move->failureStatus(new FileActionRefusedException('no', FileActionRefusedException::FORBIDDEN)));
		$this->assertSame(400, $copy->failureStatus(new FileActionRefusedException('bad name')));
		// The message text no longer decides: a plain exception is a bad request, whatever it says.
		$this->assertSame(400, $copy->failureStatus(new Exception('Target object not found')));
		$this->assertSame(400, $move->failureStatus(new Exception('file is locked')));
		$this->assertSame(400, $move->failureStatus(new Exception('disk full')));
	}//end testFailureStatusReadsTheRefusalType()

	public function testAccessCheckDefaultsAndBuilders(): void {
		$route = new FileObjectRoute('r', 's', 'o');
		$check = new FileAccessCheck($route);

		$this->assertFalse($check->allowAnonymous);
		$this->assertTrue($check->change);
		$this->assertSame(ObjectFileAccess::ADD_FILES, $check->verb);
		$this->assertNull($check->fileId);

		$this->assertSame($check, $check->forReading());
		$this->assertSame($check, $check->forAnyone());
		$this->assertSame($check, $check->forRemoving());
		$this->assertSame($check, $check->onFile(7));
		$this->assertFalse($check->change);
		$this->assertTrue($check->allowAnonymous);
		$this->assertSame(ObjectFileAccess::DELETE_FILES, $check->verb);
		$this->assertSame(7, $check->fileId);
		$this->assertSame($route, $check->route);
	}//end testAccessCheckDefaultsAndBuilders()
}//end class
