<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-in-an-objects-folder-can-carry-a-read-restriction-req-pfrr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Files\Service\File\FileReaders;
use OCA\OpenRegister\Files\Service\File\FileRestriction;
use OCA\OpenRegister\Files\Service\File\RestrictionNote;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuard;
use OCA\OpenRegister\Files\Service\File\FileRestrictionService;
use OCA\OpenRegister\Files\Service\File\FileRestrictionRecords;
use OCA\OpenRegister\Files\Service\File\FileRestrictionRequest;
use OCA\OpenRegister\Files\Service\File\FileRestrictionStore;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Setting, changing and lifting a restriction.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-in-an-objects-folder-can-carry-a-read-restriction-req-pfrr-001
 */
class FileRestrictionServiceTest extends TestCase {

	private FileRestrictionStore&MockObject $store;

	private FileRestrictionService $service;

	private FileMapper&MockObject $fileMapper;

	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(FileRestrictionStore::class);
		$this->fileMapper = $this->createMock(FileMapper::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->service = new FileRestrictionService(
			records: new FileRestrictionRecords(
				store: $this->store,
				guard: $this->createMock(FileRestrictionGuard::class)
			),
			userSession: $session,
			logger: new NullLogger(),
			fileMapper: $this->fileMapper
		);
	}//end setUp()

	public function testARestrictionIsStoredWithWhoSetIt(): void {
		$this->store->expects($this->once())->method('save')->with(
			42,
			$this->equalTo(new FileRestriction(new FileReaders(['pieter', '1001'], ['woo-team']), new RestrictionNote('Commercially sensitive prices', 'pieter'))),
			$this->isInstanceOf(\DateTimeImmutable::class)
		);
		$this->store->method('find')->willReturn(['fileId' => 42]);

		$stored = $this->service->restrict(new FileRestrictionRequest(fileId: 42, users: [' pieter ', 'pieter', '1001', ''], groups: ['woo-team'], reason: ' Commercially sensitive prices '));

		$this->assertSame(['fileId' => 42], $stored);
	}//end testARestrictionIsStoredWithWhoSetIt()

	public function testRestrictingRevokesTheFilesPublicLinks(): void {
		$this->store->method('find')->willReturn(['fileId' => 42]);
		$this->fileMapper->expects($this->once())->method('depublishFile')->with(42)->willReturn(['deleted_shares' => 1, 'file_id' => 42]);

		$this->service->restrict(new FileRestrictionRequest(fileId: 42, users: ['pieter'], groups: [], reason: 'Prices'));
	}//end testRestrictingRevokesTheFilesPublicLinks()

	public function testARefusedRestrictionRevokesNothing(): void {
		$this->fileMapper->expects($this->never())->method('depublishFile');
		$this->expectException(InvalidArgumentException::class);
		$this->service->restrict(new FileRestrictionRequest(fileId: 42, users: [], groups: [], reason: 'Prices'));
	}//end testARefusedRestrictionRevokesNothing()

	public function testARestrictionWithoutPrincipalsIsRefused(): void {
		$this->store->expects($this->never())->method('save');
		$this->expectException(InvalidArgumentException::class);
		$this->service->restrict(new FileRestrictionRequest(fileId: 42, users: [], groups: [' '], reason: 'Prices'));
	}//end testARestrictionWithoutPrincipalsIsRefused()

	public function testARestrictionWithoutReasonIsRefused(): void {
		$this->store->expects($this->never())->method('save');
		$this->expectException(InvalidArgumentException::class);
		$this->service->restrict(new FileRestrictionRequest(fileId: 42, users: ['pieter'], groups: [], reason: '  '));
	}//end testARestrictionWithoutReasonIsRefused()

	public function testLiftingAnswersWhatWasThereAndRemovesIt(): void {
		$previous = ['fileId' => 42, 'users' => ['pieter']];
		$this->store->method('find')->willReturn($previous);
		$this->store->expects($this->once())->method('delete')->with(42);

		$this->assertSame($previous, $this->service->lift(42));
	}//end testLiftingAnswersWhatWasThereAndRemovesIt()

	public function testLiftingAnUnrestrictedFileDoesNothing(): void {
		$this->store->method('find')->willReturn(null);
		$this->store->expects($this->never())->method('delete');

		$this->assertNull($this->service->lift(42));
	}//end testLiftingAnUnrestrictedFileDoesNothing()
}//end class
