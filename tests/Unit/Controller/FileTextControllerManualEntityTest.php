<?php

/**
 * Unit tests for `FileTextController::addManualEntity`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests\Unit\Controller
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\FileTextControllerFactory;
use OCA\OpenRegister\Files\Controller\FileTextController;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCP\AppFramework\Http;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;

/**
 * Targets each HTTP-mapping branch in `addManualEntity` +
 * `mapManualEntityException` + `formatManualEntityResponse`.
 *
 * Lives in its own sibling file (alongside `Coverage`, `Deep`) so the
 * core controller test stays focused on the legacy endpoints.
 */
class FileTextControllerManualEntityTest extends TestCase {

	/**
	 * SUT under test.
	 *
	 * @var FileTextController
	 */
	private FileTextController $controller;

	/**
	 * Request mock used for content-type + body parsing.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Logger mock used to assert PII-redacted request logging.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Orchestration service mock — the controller's delegate.
	 *
	 * @var ManualEntityService&MockObject
	 */
	private ManualEntityService&MockObject $manualEntityService;

	/**
	 * Session-user lookup mock.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Boot the SUT with all dependencies mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->manualEntityService = $this->createMock(ManualEntityService::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$rootFolder = $this->createMock(IRootFolder::class);
		$groupManager = $this->createMock(IGroupManager::class);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$this->createMock(Node::class)]);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);
		$groupManager->method('isAdmin')->willReturn(true);

		$this->controller = FileTextControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(TextExtractionService::class),
			$this->createMock(FileService::class),
			$this->createMockForIntersectionOfInterfaces([EntityRelationMapperInterface::class, EntityRelationRedactionReadsInterface::class]),
			$this->logger,
			$this->manualEntityService,
			$this->userSession,
			$rootFolder,
			$groupManager
		);

	}//end setUp()

	/**
	 * Configure the request mock to report a JSON content-type and
	 * return the given parsed body.
	 *
	 * @param array<string,mixed> $body Parsed body the controller will read.
	 * @param string $contentType Override the Content-Type header (default JSON).
	 *
	 * @return void
	 */
	private function setupRequest(array $body, string $contentType = 'application/json'): void {
		$this->request->method('getHeader')
			->with('Content-Type')
			->willReturn($contentType);

		$this->request->method('getParams')->willReturn($body);

	}//end setupRequest()

	/**
	 * Wire an authenticated user into the session mock.
	 *
	 * @return IUser&MockObject
	 */
	private function setupAuthenticatedUser(): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('op1');
		$this->userSession->method('getUser')->willReturn($user);

		return $user;
	}//end setupAuthenticatedUser()

	/**
	 * Non-JSON content-type → 415.
	 *
	 * @return void
	 */
	public function testWrongContentTypeReturns415(): void {
		$this->request->method('getHeader')->willReturn('text/plain');

		$this->manualEntityService->expects($this->never())->method('addManualEntity');

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_UNSUPPORTED_MEDIA_TYPE, $response->getStatus());
		$this->assertSame('unsupported_media_type', $response->getData()['error']);

	}//end testWrongContentTypeReturns415()

	/**
	 * The wholeWord and caseSensitive flags of the body reach the service, defaulting to true.
	 *
	 * @return void
	 */
	public function testMatchFlagsReachTheService(): void {
		$this->setupRequest(body: ['value' => 'Jan', 'type' => 'PERSON', 'wholeWord' => false, 'caseSensitive' => 0]);
		$this->setupAuthenticatedUser();

		$this->manualEntityService->expects($this->once())
			->method('addManualEntity')
			->with(
				$this->callback(
					static fn (ManualEntityRequest $request): bool => [$request->fileId, $request->value, $request->type, $request->wholeWord(), $request->caseSensitive()] === [42, 'Jan', 'PERSON', false, false]
				)
			)
			->willThrowException(new \RuntimeException('stop'));

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $this->controller->addManualEntity(fileId: 42)->getStatus());
	}//end testMatchFlagsReachTheService()

	/**
	 * No session user → 401.
	 *
	 * @return void
	 */
	public function testUnauthenticatedReturns401(): void {
		$this->request->method('getHeader')->willReturn('application/json');
		$this->userSession->method('getUser')->willReturn(null);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('unauthenticated', $response->getData()['error']);

	}//end testUnauthenticatedReturns401()

	/**
	 * Missing `value` → 400 with `invalid_request` + field hint.
	 *
	 * @return void
	 */
	public function testMissingValueReturns400(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['type' => 'PERSON']);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('invalid_request', $response->getData()['error']);
		$this->assertSame('value', $response->getData()['field']);

	}//end testMissingValueReturns400()

	/**
	 * Missing `type` → 400 with `invalid_request` + field hint.
	 *
	 * @return void
	 */
	public function testMissingTypeReturns400(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'Jan Jansen']);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('type', $response->getData()['field']);

	}//end testMissingTypeReturns400()

	/**
	 * Both `value` and `type` missing → the hint names `value`, the first required field.
	 *
	 * @return void
	 */
	public function testMissingValueAndTypeNamesValue(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: []);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('value', $response->getData()['field']);

	}//end testMissingValueAndTypeNamesValue()

	/**
	 * The request log carries the file, type, matching flags, value length and actor.
	 *
	 * @return void
	 */
	public function testRequestLogCarriesTheRequestShape(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'Jan', 'type' => 'PERSON', 'wholeWord' => false]);

		$logged = [];
		$this->logger->method('info')->willReturnCallback(
			callback: function (string $message, array $context) use (&$logged): void {
				if ($message === '[FileTextController] addManualEntity request') {
					$logged = $context;
				}
			}
		);
		$this->manualEntityService->method('addManualEntity')->willThrowException(
			exception: new ManualEntityException(reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED, message: 'x')
		);

		$this->controller->addManualEntity(fileId: 42);

		$this->assertSame(42, $logged['fileId']);
		$this->assertSame('PERSON', $logged['type']);
		$this->assertFalse($logged['wholeWord']);
		$this->assertTrue($logged['caseSensitive']);
		$this->assertSame(3, $logged['valueLength']);
		$this->assertSame('op1', $logged['actor']);

	}//end testRequestLogCarriesTheRequestShape()

	/**
	 * ADR-005: the request log MUST NOT contain the operator-supplied
	 * `value`. Confirm via spy on the logger.
	 *
	 * @return void
	 */
	public function testRequestLogRedactsValue(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'SECRETIDENTITY', 'type' => 'PERSON']);

		$this->logger->expects($this->atLeastOnce())
			->method('info')
			->willReturnCallback(
				callback: function (string $message, array $context): void {
					// The `value` itself must not appear in the message or context.
					$this->assertStringNotContainsString('SECRETIDENTITY', $message);
					foreach ($context as $v) {
						$this->assertNotSame('SECRETIDENTITY', $v);
					}

					if (array_key_exists(key: 'valueLength', array: $context) === true) {
						$this->assertSame(14, $context['valueLength']);
					}
				}
			);

		// Have the service throw any reason so the call short-circuits
		// without needing to fabricate a full result.
		$this->manualEntityService->method('addManualEntity')->willThrowException(
			exception: new ManualEntityException(
				reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
				message: 'nothing here'
			)
		);

		$this->controller->addManualEntity(fileId: 42);

	}//end testRequestLogRedactsValue()

	/**
	 * Both required fields empty: the 400 names `value`, the first one checked.
	 *
	 * @return void
	 */
	public function testBothFieldsMissingNamesValue(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: []);

		$this->assertSame(['error' => 'invalid_request', 'field' => 'value'], $this->controller->addManualEntity(fileId: 42)->getData());

	}//end testBothFieldsMissingNamesValue()

	/**
	 * The request log carries the request's shape in a fixed order, the actor last.
	 *
	 * @return void
	 */
	public function testRequestLogShape(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'Jan', 'type' => 'PERSON', 'wholeWord' => false]);
		$contexts = [];
		$this->logger->method('info')->willReturnCallback(
			callback: function (string $message, array $context) use (&$contexts): void {
				$contexts[$message] = $context;
			}
		);
		$this->manualEntityService->method('addManualEntity')->willThrowException(
			exception: new ManualEntityException(reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED, message: 'x')
		);

		$this->controller->addManualEntity(fileId: 42);

		$context = $contexts['[FileTextController] addManualEntity request'];
		$this->assertSame(['file', 'line', 'fileId', 'type', 'wholeWord', 'caseSensitive', 'valueLength', 'actor'], array_keys($context));
		$this->assertSame([42, 'PERSON', false, true, 3, 'op1'], [$context['fileId'], $context['type'], $context['wholeWord'], $context['caseSensitive'], $context['valueLength'], $context['actor']]);
		$this->assertSame(
			['fileId' => 42, 'reason' => ManualEntityException::REASON_FILE_NOT_EXTRACTED, 'status' => Http::STATUS_UNPROCESSABLE_ENTITY],
			array_slice($contexts['[FileTextController] addManualEntity translated exception'], 2)
		);

	}//end testRequestLogShape()

	/**
	 * Service throws `REASON_FORBIDDEN` → 403.
	 *
	 * @return void
	 */
	public function testForbiddenMapsTo403(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'Jan', 'type' => 'PERSON']);

		$this->manualEntityService->method('addManualEntity')->willThrowException(
			exception: new ManualEntityException(
				reason: ManualEntityException::REASON_FORBIDDEN,
				message: 'write access to file required'
			)
		);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame('forbidden', $response->getData()['error']);

	}//end testForbiddenMapsTo403()

	/**
	 * REASON_FILE_NOT_EXTRACTED → 422.
	 *
	 * @return void
	 */
	public function testFileNotExtractedMapsTo422(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'Jan', 'type' => 'PERSON']);

		$this->manualEntityService->method('addManualEntity')->willThrowException(
			exception: new ManualEntityException(
				reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
				message: 'no chunks'
			)
		);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());

	}//end testFileNotExtractedMapsTo422()

	/**
	 * REASON_REGEX_COMPILE_FAILURE → 400 (catches both compile errors
	 * and value-too-long upstream).
	 *
	 * @return void
	 */
	public function testRegexCompileFailureMapsTo400(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => str_repeat(string: 'A', times: 300), 'type' => 'PERSON']);

		$this->manualEntityService->method('addManualEntity')->willThrowException(
			exception: new ManualEntityException(
				reason: ManualEntityException::REASON_REGEX_COMPILE_FAILURE,
				message: 'too long'
			)
		);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());

	}//end testRegexCompileFailureMapsTo400()

	/**
	 * Unknown `Throwable` from the service → 500 with a generic
	 * `internal_error` body (never leaks the raw message).
	 *
	 * @return void
	 */
	public function testUnexpectedThrowableMapsTo500(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'Jan', 'type' => 'PERSON']);

		$this->manualEntityService->method('addManualEntity')->willThrowException(
			exception: new RuntimeException(message: 'unexpected database explosion')
		);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame('internal_error', $response->getData()['error']);
		// The raw exception message MUST NOT leak in the response.
		$body = json_encode($response->getData());
		$this->assertStringNotContainsString('unexpected database explosion', (string)$body);

	}//end testUnexpectedThrowableMapsTo500()

	/**
	 * Happy path: service returns a result with one match → 201 with
	 * the documented response shape.
	 *
	 * @return void
	 */
	public function testSuccessReturns201WithBody(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'Jan Jansen', 'type' => 'PERSON']);

		$entity = new GdprEntity();
		$entity->setId(7);
		$entity->setUuid('uuid-7');
		$entity->setValue('Jan Jansen');
		$entity->setType('PERSON');

		$relation = new EntityRelation();
		$relation->setId(200);
		$relation->setChunkId(10);
		$relation->setPositionStart(13);
		$relation->setPositionEnd(23);
		$relation->setContext('... Jan Jansen ...');

		$this->manualEntityService->method('addManualEntity')->willReturn(
			value: new ManualEntityResult(
				entity: $entity,
				entityWasNew: true,
				relations: [$relation],
				matchesSkipped: 0
			)
		);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(7, $data['entity']['id']);
		$this->assertSame('uuid-7', $data['entity']['uuid']);
		$this->assertFalse($data['entity']['reused']);
		$this->assertCount(1, $data['relations']);
		$this->assertSame(200, $data['relations'][0]['id']);
		$this->assertSame(1, $data['matchCount']);
		$this->assertSame(0, $data['matchesSkipped']);
		// No `uuid` on relation rows (table has no uuid column).
		$this->assertArrayNotHasKey('uuid', $data['relations'][0]);
		$this->assertSame(
			['id' => 200, 'chunkId' => 10, 'positionStart' => 13, 'positionEnd' => 23, 'context' => '... Jan Jansen ...'],
			$data['relations'][0]
		);
		$this->assertSame(['id' => 7, 'uuid' => 'uuid-7', 'value' => 'Jan Jansen', 'type' => 'PERSON', 'reused' => false], $data['entity']);

	}//end testSuccessReturns201WithBody()

	/**
	 * Zero-match path: service returns matchCount=0 → 200 + `message`
	 * field plus the entity payload.
	 *
	 * @return void
	 */
	public function testZeroMatchReturns200WithMessage(): void {
		$this->setupAuthenticatedUser();
		$this->setupRequest(body: ['value' => 'NotInFile', 'type' => 'PERSON']);

		$entity = new GdprEntity();
		$entity->setId(9);
		$entity->setUuid('uuid-9');
		$entity->setValue('NotInFile');
		$entity->setType('PERSON');

		$this->manualEntityService->method('addManualEntity')->willReturn(
			value: new ManualEntityResult(
				entity: $entity,
				entityWasNew: false,
				relations: [],
				matchesSkipped: 0
			)
		);

		$response = $this->controller->addManualEntity(fileId: 42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(0, $data['matchCount']);
		$this->assertTrue($data['entity']['reused']);
		$this->assertArrayHasKey('message', $data);
		$this->assertStringContainsString('not found', $data['message']);

	}//end testZeroMatchReturns200WithMessage()
}//end class
