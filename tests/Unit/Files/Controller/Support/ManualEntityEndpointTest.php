<?php

/**
 * ManualEntityEndpoint: adding a manually marked entity to a file's text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the manual entity endpoint.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileTextDomain;
use OCA\OpenRegister\Files\Controller\Support\FileTextMappers;
use OCA\OpenRegister\Files\Controller\Support\FileTextPlatform;
use OCA\OpenRegister\Files\Controller\Support\ManualEntityEndpoint;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\AppFramework\Http;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;

/**
 * Tests for ManualEntityEndpoint.
 */
class ManualEntityEndpointTest extends TestCase {

	/**
	 * The manual entity service.
	 *
	 * @var ManualEntityService&MockObject
	 */
	private ManualEntityService&MockObject $service;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Mock the service; alice is logged in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->service     = $this->createMock(ManualEntityService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$user              = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
	}

	/**
	 * The endpoint over a request body.
	 *
	 * @param array $body The request parameters.
	 *
	 * @return ManualEntityEndpoint
	 */
	private function endpoint(array $body): ManualEntityEndpoint {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($body);
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		return new ManualEntityEndpoint(
			request: $request,
			services: new FileTextControllerServices(
				session: new ControllerSession(
					userSession: $this->userSession,
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->createMock(LoggerInterface::class)
				),
				mappers: new FileTextMappers(entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class), entityRelationReads: $this->createMock(EntityRelationRedactionReadsInterface::class)),
				domain: new FileTextDomain(
					textExtractor: $blank(TextExtractionService::class),
					fileService: $this->createMock(FileServiceInterface::class),
					manualEntityService: $this->service
				),
				platform: new FileTextPlatform(rootFolder: $this->createMock(IRootFolder::class))
			)
		);
	}

	/**
	 * A result for entity 7 ("Jan", person) with these relations and skipped matches.
	 *
	 * @param array $relations The relations.
	 * @param int   $skipped   The skipped matches.
	 * @param bool  $new       Whether the entity was new.
	 *
	 * @return ManualEntityResult
	 */
	private function entityResult(array $relations, int $skipped, bool $new): ManualEntityResult {
		$entity = new GdprEntity();
		$entity->setId(7);
		$entity->setUuid('e-7');
		$entity->setValue('Jan');
		$entity->setType('person');
		return new ManualEntityResult(entity: $entity, entityWasNew: $new, relations: $relations, matchesSkipped: $skipped);
	}

	/**
	 * A found entity is 201 with its relations; the request carries the file, user and matching flags.
	 *
	 * @return void
	 */
	public function testAFoundEntityIsCreated(): void {
		$relation = new EntityRelation();
		$relation->setId(3);
		$relation->setChunkId(11);
		$relation->setPositionStart(4);
		$relation->setPositionEnd(7);
		$relation->setContext('... Jan ...');
		$this->service->expects($this->once())->method('addManualEntity')->willReturnCallback(
			function (ManualEntityRequest $request) use ($relation): ManualEntityResult {
				$this->assertSame([42, 'Jan', 'person', false, true, 'alice'], [
					$request->fileId,
					$request->value,
					$request->type,
					$request->wholeWord(),
					$request->caseSensitive(),
					$request->actor->getUID(),
				]);
				return $this->entityResult([$relation], 1, true);
			}
		);
		$response = $this->endpoint(['value' => 'Jan', 'type' => 'person', 'wholeWord' => 0])->add(42);
		$this->assertSame(Http::STATUS_CREATED, $response->getStatus());
		$this->assertSame(
			[
				'entity' => ['id' => 7, 'uuid' => 'e-7', 'value' => 'Jan', 'type' => 'person', 'reused' => false],
				'relations' => [['id' => 3, 'chunkId' => 11, 'positionStart' => 4, 'positionEnd' => 7, 'context' => '... Jan ...']],
				'matchCount' => 2,
				'matchesSkipped' => 1,
			],
			$response->getData()
		);
	}

	/**
	 * No match is 200 with an explanation, and a reused entity says so.
	 *
	 * @return void
	 */
	public function testNoMatchIsOkWithAMessage(): void {
		$this->service->method('addManualEntity')->willReturn($this->entityResult([], 0, false));
		$response = $this->endpoint(['value' => 'Jan', 'type' => 'person'])->add(1);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['entity']['reused']);
		$this->assertStringStartsWith('Text not found in file.', $response->getData()['message']);
	}

	/**
	 * Without a user it is 401; without a value or type, 400 naming the field.
	 *
	 * @return void
	 */
	public function testRefusalsBeforeTheService(): void {
		$this->service->expects($this->never())->method('addManualEntity');
		$this->assertSame(['error' => 'invalid_request', 'field' => 'value'], $this->endpoint(['type' => 'person'])->add(1)->getData());
		$this->assertSame(['error' => 'invalid_request', 'field' => 'value'], $this->endpoint([])->add(1)->getData());
		$this->assertSame(['error' => 'invalid_request', 'field' => 'type'], $this->endpoint(['value' => 'Jan', 'type' => ''])->add(1)->getData());
		$anonymous = $this->createMock(IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);
		$this->userSession = $anonymous;
		$response = $this->endpoint(['value' => 'Jan', 'type' => 'person'])->add(1);
		$this->assertSame([Http::STATUS_UNAUTHORIZED, ['error' => 'unauthenticated']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * Each service refusal maps to its status; anything unexpected is a 500.
	 *
	 * @return void
	 */
	public function testServiceFailuresAreMapped(): void {
		$cases = [
			[new ManualEntityException(ManualEntityException::REASON_FORBIDDEN), Http::STATUS_FORBIDDEN, ['error' => 'forbidden', 'reason' => 'write access to file required']],
			[new ManualEntityException(ManualEntityException::REASON_FILE_NOT_EXTRACTED), Http::STATUS_UNPROCESSABLE_ENTITY, ['error' => 'file_not_extracted']],
			[new ManualEntityException(ManualEntityException::REASON_REGEX_COMPILE_FAILURE), Http::STATUS_BAD_REQUEST, ['error' => 'regex_compile_failure']],
			[new ManualEntityException(ManualEntityException::REASON_UNSUPPORTED_ENTITY_TYPE), Http::STATUS_BAD_REQUEST, ['error' => 'unsupported_entity_type']],
			[new ManualEntityException('something_new'), Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'something_new']],
			[new RuntimeException('db'), Http::STATUS_INTERNAL_SERVER_ERROR, ['error' => 'internal_error']],
		];
		$this->service->method('addManualEntity')->willReturnOnConsecutiveCalls(
			...array_map(fn (array $case) => $this->throwException($case[0]), $cases)
		);
		foreach ($cases as [$exception, $status, $data]) {
			$response = $this->endpoint(['value' => 'Jan', 'type' => 'person'])->add(1);
			$this->assertSame([$status, $data], [$response->getStatus(), $response->getData()], get_class($exception));
		}
	}
}
