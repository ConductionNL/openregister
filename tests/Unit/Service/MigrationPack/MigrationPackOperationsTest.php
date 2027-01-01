<?php

/**
 * The migration-pack controller's operations: each passes the request through to the service and turns a missing pack, a refusal or an unexpected failure into its error response.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\MigrationPack;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\MigrationPacksControllerServices;
use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Exception\MigrationPackRequestException;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackErrorResponderInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackImportResult;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackOperations;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\PackRevision;
use OCA\OpenRegister\Service\MigrationPackServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Controller\Support\MigrationPacksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\MigrationPack\PackRevision::class)]
#[UsesClass(\OCA\OpenRegister\Service\MigrationPack\MigrationPackImportResult::class)]
#[UsesClass(\OCA\OpenRegister\Exception\MigrationPackRequestException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\MigrationPackRefusedException::class)]
#[CoversClass(\OCA\OpenRegister\Service\MigrationPack\MigrationPackOperations::class)]
#[UsesClass(\OCA\OpenRegister\Db\MigrationPack::class)]
final class MigrationPackOperationsTest extends TestCase {

	/**
	 * The pack service.
	 *
	 * @var MigrationPackServiceInterface&MockObject
	 */
	private MigrationPackServiceInterface&MockObject $service;

	/**
	 * The request reader.
	 *
	 * @var MigrationPackRequestReaderInterface&MockObject
	 */
	private MigrationPackRequestReaderInterface&MockObject $reader;

	/**
	 * The error responder.
	 *
	 * @var MigrationPackErrorResponderInterface&MockObject
	 */
	private MigrationPackErrorResponderInterface&MockObject $errors;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	private MigrationPackOperations $operations;

	private JSONResponse $notFound;

	private JSONResponse $refused;

	private JSONResponse $unexpected;

	/**
	 * Build the operations over mocked services; each error response is a distinct object.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service = $this->createMock(MigrationPackServiceInterface::class);
		$this->reader = $this->createMock(MigrationPackRequestReaderInterface::class);
		$this->errors = $this->createMock(MigrationPackErrorResponderInterface::class);
		$this->request = $this->createMock(IRequest::class);

		$this->notFound = new JSONResponse(data: ['error' => 'not found'], statusCode: 404);
		$this->refused = new JSONResponse(data: ['error' => 'refused'], statusCode: 400);
		$this->unexpected = new JSONResponse(data: ['error' => 'unexpected'], statusCode: 500);
		$this->errors->method('notFound')->willReturn($this->notFound);
		$this->errors->method('refused')->willReturn($this->refused);
		$this->errors->method('unexpected')->willReturn($this->unexpected);

		$session = new ControllerSession(
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->operations = new MigrationPackOperations(
			services: new MigrationPacksControllerServices(service: $this->service, session: $session, requestReader: $this->reader, errors: $this->errors)
		);
	}//end setUp()

	/**
	 * A refusal the reader or service may throw.
	 *
	 * @return MigrationPackRequestException
	 */
	private function refusal(): MigrationPackRequestException {
		return new MigrationPackRequestException(errorCode: 'bad_definition', userMessage: 'The definition is not valid.');
	}//end refusal()

	/**
	 * Find returns the pack, or not-found for a missing one.
	 *
	 * @return void
	 */
	public function testFindReturnsThePackOrNotFound(): void {
		$pack = new MigrationPack();
		$this->service->method('find')->willReturnCallback(fn (int $id): MigrationPack => $id === 1 ? $pack : throw new DoesNotExistException('none'));

		$this->assertSame($pack, $this->operations->find(id: 1));
		$this->assertSame($this->notFound, $this->operations->find(id: 2));
	}//end testFindReturnsThePackOrNotFound()

	/**
	 * Import reads the uploaded definition and imports it for the user.
	 *
	 * @return void
	 */
	public function testImportPassesUploadedDefinitionAndOwner(): void {
		$result = new MigrationPackImportResult(pack: new MigrationPack(), created: true);
		$this->reader->method('uploadedDefinition')->with($this->request)->willReturn(['name' => 'p']);
		$this->service->expects($this->once())->method('importDefinition')->with(['name' => 'p'], 'alice')->willReturn($result);

		$this->assertSame($result, $this->operations->import(request: $this->request, userId: 'alice'));
	}//end testImportPassesUploadedDefinitionAndOwner()

	/**
	 * Import turns a refusal and any other failure into their responses, naming the action.
	 *
	 * @return void
	 */
	public function testImportErrors(): void {
		$refusal = $this->refusal();
		$failure = new RuntimeException('disk');
		$this->reader->method('uploadedDefinition')->willReturnOnConsecutiveCalls(
			$this->throwException($refusal),
			$this->throwException($failure)
		);
		$this->errors->expects($this->once())->method('refused')->with($refusal);
		$this->errors->expects($this->once())->method('unexpected')->with('import', $failure);

		$this->assertSame($this->refused, $this->operations->import(request: $this->request, userId: 'alice'));
		$this->assertSame($this->unexpected, $this->operations->import(request: $this->request, userId: 'alice'));
	}//end testImportErrors()

	/**
	 * Create reads the definition and creates the pack for the user; failures map like import's, named `create`.
	 *
	 * @return void
	 */
	public function testCreateMakesThePackForTheUser(): void {
		$pack = new MigrationPack();
		$failure = new RuntimeException('db');
		$this->reader->method('definition')->willReturn(['name' => 'p']);
		$this->service->method('create')->willReturnOnConsecutiveCalls(
			$pack,
			$this->throwException($this->refusal()),
			$this->throwException($failure)
		);
		$this->service->expects($this->exactly(3))->method('create')->with(['name' => 'p'], 'bob');
		$this->errors->expects($this->once())->method('unexpected')->with('create', $failure);

		$this->assertSame($pack, $this->operations->create(request: $this->request, userId: 'bob'));
		$this->assertSame($this->refused, $this->operations->create(request: $this->request, userId: 'bob'));
		$this->assertSame($this->unexpected, $this->operations->create(request: $this->request, userId: 'bob'));
	}//end testCreateMakesThePackForTheUser()

	/**
	 * Revise sends the definition with the expected update time as a timestamp, or none.
	 *
	 * @return void
	 */
	public function testReviseBuildsTheRevision(): void {
		$pack = new MigrationPack();
		$revisions = [];
		$this->reader->method('definition')->willReturn(['name' => 'p2']);
		$this->reader->method('expectedUpdatedAt')->willReturnOnConsecutiveCalls(new DateTimeImmutable('@1766750400'), null);
		$this->service->method('revise')->willReturnCallback(
			function (int $id, PackRevision $revision) use (&$revisions, $pack): MigrationPack {
				$revisions[] = [$id, $revision->definition, $revision->expectedUpdatedAt];
				return $pack;
			}
		);

		$this->assertSame($pack, $this->operations->revise(request: $this->request, id: 4));
		$this->assertSame($pack, $this->operations->revise(request: $this->request, id: 5));
		$this->assertSame([[4, ['name' => 'p2'], 1766750400], [5, ['name' => 'p2'], null]], $revisions);
	}//end testReviseBuildsTheRevision()

	/**
	 * Revise maps a missing pack, a refusal and any other failure, naming `update` with the pack id.
	 *
	 * @return void
	 */
	public function testReviseErrors(): void {
		$failure = new RuntimeException('db');
		$this->reader->method('definition')->willReturn([]);
		$this->service->method('revise')->willReturnOnConsecutiveCalls(
			$this->throwException(new DoesNotExistException('none')),
			$this->throwException($this->refusal()),
			$this->throwException($failure)
		);
		$this->errors->expects($this->once())->method('unexpected')->with('update', $failure, ['id' => 9]);

		$this->assertSame($this->notFound, $this->operations->revise(request: $this->request, id: 9));
		$this->assertSame($this->refused, $this->operations->revise(request: $this->request, id: 9));
		$this->assertSame($this->unexpected, $this->operations->revise(request: $this->request, id: 9));
	}//end testReviseErrors()

	/**
	 * Delete returns the deleted pack, not-found for a missing one, and names `delete` with the id on failure.
	 *
	 * @return void
	 */
	public function testDeleteReturnsTheDeletedPack(): void {
		$pack = new MigrationPack();
		$failure = new RuntimeException('db');
		$this->service->method('delete')->willReturnOnConsecutiveCalls(
			$pack,
			$this->throwException(new DoesNotExistException('none')),
			$this->throwException($failure)
		);
		$this->errors->expects($this->once())->method('unexpected')->with('delete', $failure, ['id' => 3]);

		$this->assertSame($pack, $this->operations->delete(id: 3));
		$this->assertSame($this->notFound, $this->operations->delete(id: 3));
		$this->assertSame($this->unexpected, $this->operations->delete(id: 3));
	}//end testDeleteReturnsTheDeletedPack()

	/**
	 * Preview runs the rows through the definition and returns them under `rows`.
	 *
	 * @return void
	 */
	public function testPreviewReturnsTheRows(): void {
		$this->reader->method('previewInput')->willReturn(['definition' => ['name' => 'p'], 'rows' => [['a' => 1]]]);
		$this->service->expects($this->once())->method('previewRows')->with(['name' => 'p'], [['a' => 1]])->willReturn([['b' => 2]]);

		$response = $this->operations->preview(request: $this->request);

		$this->assertSame(['rows' => [['b' => 2]]], $response->getData());
		$this->assertSame(200, $response->getStatus());
	}//end testPreviewReturnsTheRows()

	/**
	 * Preview maps a refusal and any other failure, naming `preview`.
	 *
	 * @return void
	 */
	public function testPreviewErrors(): void {
		$failure = new RuntimeException('boom');
		$this->reader->method('previewInput')->willReturnOnConsecutiveCalls(
			$this->throwException($this->refusal()),
			$this->throwException($failure)
		);
		$this->errors->expects($this->once())->method('unexpected')->with('preview', $failure);

		$this->assertSame($this->refused, $this->operations->preview(request: $this->request));
		$this->assertSame($this->unexpected, $this->operations->preview(request: $this->request));
	}//end testPreviewErrors()
}//end class
