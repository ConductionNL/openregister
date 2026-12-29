<?php

/**
 * NearDuplicateSearch: the near-duplicate text groups endpoint reads its scope from the request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the near-duplicate search helper.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Search\FileScopeInterface;
use OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices;
use OCA\OpenRegister\Search\Controller\Support\DuplicateDetection;
use OCA\OpenRegister\Search\Controller\Support\NearDuplicateSearch;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairStore;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionServiceInterface;
use OCA\OpenRegister\Search\Service\Quality\NearDuplicateScope;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The refusals, each parameter shape, and what reaches the duplicate finder.
 */
class NearDuplicateSearchTest extends TestCase {

	private IRequest&MockObject $request;

	private IUserSession&MockObject $userSession;

	private FileScopeInterface&MockObject $files;

	private DuplicateDetectionServiceInterface&MockObject $duplicates;

	/**
	 * The request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * The file ids and threshold the finder was asked about.
	 *
	 * @var array<int, mixed>
	 */
	private array $asked = [];

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default=null): mixed => ($this->params[$key] ?? $default)
		);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->files = $this->createMock(FileScopeInterface::class);
		$this->files->method('mayReadFile')->willReturnCallback(static fn (int $fileId): bool => $fileId !== 13);
		$this->duplicates = $this->createMock(DuplicateDetectionServiceInterface::class);
		$this->duplicates->method('findTextGroups')->willReturnCallback(
			function (array $fileIds, ?float $threshold=null): array {
				$this->asked = [$fileIds, $threshold];
				return ['groups' => [['files' => $fileIds]], 'notCompared' => [99], 'extra' => 'dropped'];
			}
		);
	}

	private function search(bool $withScope=true): NearDuplicateSearch {
		$scope = null;
		if ($withScope === true) {
			$scope = new NearDuplicateScope(files: $this->files);
		}

		return new NearDuplicateSearch(
			request: $this->request,
			services: new DuplicateControllerServices(
				new DuplicateDetection(duplicates: $this->duplicates, nearDuplicates: $scope),
				$this->createMock(DismissedPairStore::class),
				$this->createMock(ObjectOperationsInterface::class),
				new ControllerSession($this->userSession, $this->createMock(IGroupManager::class), new NullLogger())
			)
		);
	}

	public function testAnAnonymousCallerIsRefused(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn(null);
		$this->duplicates->expects($this->never())->method('findTextGroups');

		$response = $this->search()->groups(null);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}

	public function testWithoutAScopeServiceTheSearchIsUnavailable(): void {
		$response = $this->search(withScope: false)->groups(null);

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
	}

	public function testFileIdsAsACommaListAreCheckedForReadAccessAndGrouped(): void {
		$this->params = ['fileIds' => ' 12, 13 ,12,,11 '];

		$response = $this->search()->groups(0.8);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame([[11, 12], 0.8], $this->asked);
		$this->assertSame(['groups' => [['files' => [11, 12]]], 'notCompared' => [99]], $response->getData());
	}

	public function testObjectIdsAreReadAsAList(): void {
		$this->params = ['objectIds' => ['obj-a', ' ', 'obj-b']];
		$this->files->expects($this->once())->method('fileIdsOfObjects')->with(['obj-a', 'obj-b'])->willReturn([[3], [2, 3]]);

		$this->search()->groups(null);

		$this->assertSame([[2, 3], null], $this->asked);
	}

	public function testAFolderIdIsReadAsANumber(): void {
		$this->params = ['folderId' => ' 40 '];
		$this->files->expects($this->once())->method('fileIdsInFolder')->with(40)->willReturn([5]);

		$this->search()->groups(null);

		$this->assertSame([[5], null], $this->asked);
	}

	public function testABlankFolderIdIsAbsent(): void {
		$this->params = ['folderId' => '  ', 'fileIds' => '7'];
		$this->files->expects($this->never())->method('fileIdsInFolder');

		$this->search()->groups(null);

		$this->assertSame([[7], null], $this->asked);
	}

	/**
	 * Each malformed request and the message it is refused with.
	 *
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function badRequests(): array {
		return [
			'file id not a number' => [['fileIds' => '12,abc'], 'fileIds must hold file ids'],
			'file id zero' => [['fileIds' => '0'], 'fileIds must hold file ids'],
			'object ids not a list' => [['objectIds' => 5], 'objectIds must be a list'],
			'folder id not a number' => [['folderId' => 'docs'], 'folderId must be a folder id'],
			'folder id zero' => [['folderId' => '0'], 'folderId must be a folder id'],
			'no scope' => [[], 'Give exactly one scope: objectIds, folderId or fileIds'],
			'two scopes' => [['fileIds' => '1', 'folderId' => '2'], 'Give exactly one scope: objectIds, folderId or fileIds'],
		];
	}

	/**
	 * @param array<string, mixed> $params  The request parameters.
	 * @param string               $message The refusal.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('badRequests')]
	public function testAMalformedScopeIsA400(array $params, string $message): void {
		$this->params = $params;
		$this->duplicates->expects($this->never())->method('findTextGroups');

		$response = $this->search()->groups(null);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => $message], $response->getData());
	}
}
