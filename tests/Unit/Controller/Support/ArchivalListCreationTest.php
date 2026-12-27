<?php

/**
 * Unit tests for ArchivalListCreation.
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.


use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ArchivalListCreation;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A list is drawn up from 1 to 1000 object uuids; a bad body is a 400, a refused draw-up a 409, nothing destroyable a 422.
 */
#[CoversClass(ArchivalListCreation::class)]
final class ArchivalListCreationTest extends ArchivalSupportTestCase {

	/**
	 * Bodies that are not a list of 1 to 1000 non-empty uuid strings.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function badBodies(): array {
		return [
			'not a list'     => ['obj-1'],
			'null'           => [null],
			'empty'          => [[]],
			'a number'       => [['obj-1', 7]],
			'a blank uuid'   => [['obj-1', '   ']],
			'too many'       => [array_fill(0, ArchivalListCreation::CREATE_LIST_LIMIT + 1, 'obj')],
		];
	}//end badBodies()

	/**
	 * A bad body is refused before the creator is asked.
	 *
	 * @param mixed $uuids The body.
	 *
	 * @return void
	 */
	#[DataProvider('badBodies')]
	public function testABadBodyIsA400(mixed $uuids): void {
		$this->creator->expects($this->never())->method('createFor');

		$response = (new ArchivalListCreation(services: $this->services()))->createFrom(uuids: $uuids);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Send "objects" as a list of 1 to 1000 object uuids.'], $response->getData());
	}//end testABadBodyIsA400()

	/**
	 * Keyed uuids reach the creator as a plain list.
	 *
	 * @return void
	 */
	public function testKeyedUuidsReachTheCreatorAsAList(): void {
		$this->creator->expects($this->once())->method('createFor')->with(['a', 'b'])
			->willReturn(['list' => ['uuid' => 'dl-1', 'status' => 'in_review', 'objects' => ['a', 'b']], 'refused' => []]);

		$response = (new ArchivalListCreation(services: $this->services()))->createFrom(uuids: ['x' => 'a', 'y' => 'b']);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}//end testKeyedUuidsReachTheCreatorAsAList()

	/**
	 * Exactly the limit of uuids is accepted.
	 *
	 * @return void
	 */
	public function testExactlyTheLimitIsAccepted(): void {
		$this->creator->expects($this->once())->method('createFor')->willReturn(['list' => ['uuid' => 'dl-2'], 'refused' => []]);

		$uuids    = array_fill(0, ArchivalListCreation::CREATE_LIST_LIMIT, 'obj');
		$response = (new ArchivalListCreation(services: $this->services()))->createFrom(uuids: $uuids);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
	}//end testExactlyTheLimitIsAccepted()

	/**
	 * A created list answers 201 with its uuid, status, entry count and the refused objects.
	 *
	 * @return void
	 */
	public function testACreatedListIsA201WithItsSummary(): void {
		$refused = [['uuid' => 'obj-3', 'reason' => 'on legal hold']];
		$this->creator->method('createFor')->willReturn(
			['list' => ['uuid' => 'dl-1', 'status' => 'in_review', 'objects' => ['obj-1', 'obj-2']], 'refused' => $refused]
		);

		$response = (new ArchivalListCreation(services: $this->services()))->createFrom(uuids: ['obj-1', 'obj-2', 'obj-3']);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(
			['uuid' => 'dl-1', 'status' => 'in_review', 'entryCount' => 2, 'refused' => $refused],
			$response->getData()
		);
	}//end testACreatedListIsA201WithItsSummary()

	/**
	 * A list without uuid, status or objects answers nulls and a count of zero.
	 *
	 * @return void
	 */
	public function testASparseListAnswersNullsAndZero(): void {
		$this->creator->method('createFor')->willReturn(['list' => [], 'refused' => []]);

		$response = (new ArchivalListCreation(services: $this->services()))->createFrom(uuids: ['obj-1']);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(['uuid' => null, 'status' => null, 'entryCount' => 0, 'refused' => []], $response->getData());
	}//end testASparseListAnswersNullsAndZero()

	/**
	 * When no object may be destroyed, no list is made and the refusals come back as a 422.
	 *
	 * @return void
	 */
	public function testNothingDestroyableIsA422WithTheRefusals(): void {
		$refused = [['uuid' => 'obj-1', 'reason' => 'retention not passed']];
		$this->creator->method('createFor')->willReturn(['list' => null, 'refused' => $refused]);

		$response = (new ArchivalListCreation(services: $this->services()))->createFrom(uuids: ['obj-1']);

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(
			['error' => 'None of the objects may be destroyed now, so no list was created.', 'refused' => $refused],
			$response->getData()
		);
	}//end testNothingDestroyableIsA422WithTheRefusals()

	/**
	 * A creator that refuses the draw-up (no register configured) answers 409 with its message.
	 *
	 * @return void
	 */
	public function testARefusedDrawUpIsA409(): void {
		$this->creator->method('createFor')->willThrowException(new InvalidArgumentException('No destruction list schema'));

		$response = (new ArchivalListCreation(services: $this->services()))->createFrom(uuids: ['obj-1']);

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['error' => 'No destruction list schema', 'configured' => false], $response->getData());
	}//end testARefusedDrawUpIsA409()
}//end class
