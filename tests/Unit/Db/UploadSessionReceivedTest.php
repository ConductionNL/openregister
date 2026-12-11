<?php

/**
 * A new upload session writes its empty received list, and a row without one still reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-an-interrupted-upload-resumes-and-states-its-completeness-req-lfh-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\UploadSession;
use PHPUnit\Framework\TestCase;

/**
 * The received list of an upload session.
 */
class UploadSessionReceivedTest extends TestCase {

	/**
	 * Setting the empty list on a new session marks it for the insert.
	 *
	 * Entity's setter skips a value equal to the current one; with a '[]' default the column was
	 * left out of the insert, stored NULL, and the next part answered 500.
	 *
	 * @return void
	 */
	public function testTheEmptyListOfANewSessionReachesTheInsert(): void {
		$session = new UploadSession();
		$session->setReceived('[]');

		$this->assertArrayHasKey('received', $session->getUpdatedFields());
		$this->assertSame('[]', $session->getReceived());
	}//end testTheEmptyListOfANewSessionReachesTheInsert()

	/**
	 * A row stored without a received list reads as no parts instead of failing to hydrate.
	 *
	 * @return void
	 */
	public function testARowWithoutAReceivedListReadsAsNoParts(): void {
		$session = UploadSession::fromRow(row: ['upload_id' => 'u-1', 'received' => null]);

		$this->assertSame([], $session->receivedParts());
	}//end testARowWithoutAReceivedListReadsAsNoParts()

	/**
	 * Marking parts keeps them ascending and unique.
	 *
	 * @return void
	 */
	public function testMarkedPartsReadBackAscending(): void {
		$session = UploadSession::fromRow(row: ['upload_id' => 'u-2', 'received' => '[3,1,3]']);

		$this->assertSame([1, 3], $session->receivedParts());
	}//end testMarkedPartsReadBackAscending()

	/**
	 * A received list that is not a JSON array reads as no parts.
	 *
	 * @return void
	 */
	public function testAReceivedListThatIsNotAnArrayReadsAsNoParts(): void {
		$this->assertSame([], UploadSession::fromRow(row: ['upload_id' => 'u-3', 'received' => '"3"'])->receivedParts());
		$this->assertSame([], UploadSession::fromRow(row: ['upload_id' => 'u-4', 'received' => 'not json'])->receivedParts());
	}//end testAReceivedListThatIsNotAnArrayReadsAsNoParts()
}//end class
