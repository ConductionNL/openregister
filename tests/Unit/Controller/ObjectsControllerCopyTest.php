<?php

/**
 * Copying an object reads it under the caller's rights, asks create on the schema and creates a new object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Deletion\DeletionWindowService;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\CopyObject;
use OCA\OpenRegister\Service\Object\ObjectCopyLinks;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileCopierInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Service\Object\PermissionAsk;

#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\CopyPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\CopyObject::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CopyRun::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectCreate::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectCreateControls::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WriteCaller::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WriteFailureAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Exception\DatabaseErrorChain::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ClientWrite::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectCopyLinks::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
class ObjectsControllerCopyTest extends TestCase {

	/**
	 * The bodies the object service was asked to save.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * With create on the schema the copy is a new object from the source and the overrides.
	 *
	 * @return void
	 */
	public function testACopyIsCreatedFromTheSourceAndTheOverrides(): void {
		$response = $this->controller(params: ['overrides' => ['naam' => 'Zaaksysteem B']], rights: ['create'])->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame([['naam' => 'Zaaksysteem B', 'leverancier' => 'Conduction']], $this->saved);
		$this->assertSame('u-2', $response->getData()['object']['id']);
		$this->assertSame(['relationRows' => [], 'incoming' => [], 'files' => []], $response->getData()['links']);
	}//end testACopyIsCreatedFromTheSourceAndTheOverrides()

	/**
	 * Without create on the schema nothing is saved.
	 *
	 * @return void
	 */
	public function testWithoutCreateTheCopyIsForbidden(): void {
		$response = $this->controller(params: [], rights: [])->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame([], $this->saved);
	}//end testWithoutCreateTheCopyIsForbidden()

	/**
	 * A source the caller cannot read answers 404 and nothing is saved.
	 *
	 * @return void
	 */
	public function testAnUnreadableSourceIsNotFound(): void {
		$response = $this->controller(params: [], rights: ['create'], readable: false)->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame([], $this->saved);
	}//end testAnUnreadableSourceIsNotFound()

	/**
	 * Asking for files, an unknown link kind or an upsert is refused before anything is read or saved.
	 *
	 * @return void
	 */
	public function testUnknownKindsAndUpsertsAreRefusedNotIgnored(): void {
		$unknown = $this->controller(params: ['include' => ['notes']], rights: ['create'])->copy('1', '10', 'u-1', $this->objectService);
		$scalar  = $this->controller(params: ['include' => 'relationRows'], rights: ['create'])->copy('1', '10', 'u-1', $this->objectService);
		$upsert  = $this->controller(params: ['_upsertOn' => 'naam'], rights: ['create'])->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(422, $unknown->getStatus());
		$this->assertSame(['error' => 'Unknown link kind: notes.'], $unknown->getData());
		$this->assertSame(422, $scalar->getStatus());
		$this->assertSame(422, $upsert->getStatus());
		$this->assertSame([], $this->saved);
	}//end testUnknownKindsAndUpsertsAreRefusedNotIgnored()

	/**
	 * With include the links are copied onto the new object inside one committed transaction.
	 *
	 * @return void
	 */
	public function testLinksAreCopiedInOneTransaction(): void {
		$links      = ['relationRows' => [['id' => 'r1', 'title' => 'Conduction', 'outcome' => 'copied', 'reason' => null]], 'incoming' => []];
		$controller = $this->controller(params: ['include' => ['relationRows', 'incoming']], rights: ['create'], links: $links);
		$this->copyObject->expects($this->once())->method('links')->with(
			$this->callback(
				static fn (ObjectCopyLinks $pair): bool => $pair->source->getUuid() === 'u-1' && $pair->copy->getUuid() === 'u-2'
			),
			['relationRows', 'incoming']
		);

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame($links + ['files' => []], $response->getData()['links']);
		$this->assertSame(['begin', 'commit'], $this->transaction);
	}//end testLinksAreCopiedInOneTransaction()

	/**
	 * A refused create with links rolls back and copies no link.
	 *
	 * @return void
	 */
	public function testFilesAreCopiedAfterTheCommitAndReportedEach(): void {
		$files      = [['id' => '11', 'title' => 'besluit.pdf', 'outcome' => 'copied', 'reason' => null], ['id' => '12', 'title' => 'bijlage.docx', 'outcome' => 'failed', 'reason' => 'The file could not be copied.']];
		$controller = $this->controller(params: ['include' => ['relationRows', 'files']], rights: ['create']);
		$this->copyFiles->expects($this->once())->method('copy')->with(
			$this->callback(static fn (ObjectEntity $source): bool => $source->getUuid() === 'u-1'),
			$this->callback(static fn (ObjectEntity $copy): bool => $copy->getUuid() === 'u-2')
		)->willReturnCallback(
			function () use ($files): array {
				// Files are copied once the copy and its links are committed.
				$this->assertSame(['begin', 'commit'], $this->transaction);
				return $files;
			}
		);

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['relationRows' => [], 'incoming' => [], 'files' => $files], $response->getData()['links']);
	}//end testFilesAreCopiedAfterTheCommitAndReportedEach()

	public function testWithoutFilesInIncludeNoFileIsCopied(): void {
		$controller = $this->controller(params: ['include' => ['relationRows']], rights: ['create']);
		$this->copyFiles->expects($this->never())->method('copy');

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame([], $response->getData()['links']['files']);
	}//end testWithoutFilesInIncludeNoFileIsCopied()

	public function testARefusedCreateWithFilesCopiesNoFile(): void {
		$controller = $this->controller(params: ['include' => ['files']], rights: ['create'], saveFails: true);
		$this->copyFiles->expects($this->never())->method('copy');

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertNotSame(201, $response->getStatus());
		$this->assertSame(['begin', 'rollBack'], $this->transaction);
	}//end testARefusedCreateWithFilesCopiesNoFile()

	public function testARefusedCreateWithLinksRollsBack(): void {
		$controller = $this->controller(params: ['include' => ['incoming']], rights: ['create'], saveFails: true);
		$this->copyObject->expects($this->never())->method('links');

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertNotSame(201, $response->getStatus());
		$this->assertSame(['begin', 'rollBack'], $this->transaction);
	}//end testARefusedCreateWithLinksRollsBack()

	/**
	 * A link step that fails rolls the copy back and says nothing was written.
	 *
	 * @return void
	 */
	public function testAFailingLinkStepRollsTheCopyBack(): void {
		$controller = $this->controller(params: ['include' => ['relationRows']], rights: ['create']);
		$this->copyObject->method('links')->willThrowException(new RuntimeException('db gone'));

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The copy could not be made; nothing was written.'], $response->getData());
		$this->assertSame(['begin', 'rollBack'], $this->transaction);
	}//end testAFailingLinkStepRollsTheCopyBack()

	/**
	 * A create the save path refuses is answered as that refusal, without the copy envelope.
	 *
	 * @return void
	 */
	public function testARefusedCreateIsNotACopy(): void {
		$response = $this->controller(params: [], rights: ['create'], saveFails: true)->copy('1', '10', 'u-1', $this->objectService);

		$this->assertNotSame(201, $response->getStatus());
		$this->assertArrayNotHasKey('links', (array) $response->getData());
	}//end testARefusedCreateIsNotACopy()

	/**
	 * Overrides the schema refuses are answered as the create path answers them,
	 * 400 with the validation errors, and the copy writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function testOverridesTheSchemaRefusesAnswer400AndWriteNothing(): void {
		$refusal    = new ValidationException(message: 'naam must be a string');
		$params     = ['overrides' => ['naam' => 42], 'include' => ['relationRows', 'incoming', 'files']];
		$controller = $this->controller(params: $params, rights: ['create'], saveFails: $refusal);
		$this->objectService->expects($this->once())->method('handleValidationException')->with($refusal)
			->willReturn(new JSONResponse(data: ['status' => 'error', 'errors' => [['property' => 'naam']]], statusCode: 400));
		$this->copyObject->expects($this->never())->method('links');
		$this->copyFiles->expects($this->never())->method('copy');

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['status' => 'error', 'errors' => [['property' => 'naam']]], $response->getData());
		$this->assertSame(['begin', 'rollBack'], $this->transaction);
		$this->assertSame([], $this->saved);
	}//end testOverridesTheSchemaRefusesAnswer400AndWriteNothing()

	/**
	 * Without a session the copy answers 401.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$response = $this->controller(params: [], rights: ['create'], signedIn: false)->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(401, $response->getStatus());
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * Overrides that are not a map are ignored: the copy is the source as it stands.
	 *
	 * @return void
	 */
	public function testNonMapOverridesAreIgnored(): void {
		$response = $this->controller(params: ['overrides' => 'naam=B'], rights: ['create'])->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame([['naam' => 'Zaaksysteem A', 'leverancier' => 'Conduction']], $this->saved);
	}//end testNonMapOverridesAreIgnored()

	/**
	 * A copy with links that cannot be read back after the create rolls back and links nothing.
	 *
	 * @return void
	 */
	public function testACopyThatCannotBeReadBackRollsBack(): void {
		$controller = $this->controller(params: ['include' => ['relationRows']], rights: ['create'], readBack: false);
		$this->copyObject->expects($this->never())->method('links');

		$response = $controller->copy('1', '10', 'u-1', $this->objectService);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The copy could not be made; nothing was written.'], $response->getData());
		$this->assertSame(['begin', 'rollBack'], $this->transaction);
	}//end testACopyThatCannotBeReadBackRollsBack()

	/**
	 * The object service of the controller under test.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The link copier of the controller under test.
	 *
	 * @var CopyObject&MockObject
	 */
	private CopyObject&MockObject $copyObject;

	private ObjectFileCopierInterface&MockObject $copyFiles;

	/**
	 * The transaction calls made, in order.
	 *
	 * @var list<string>
	 */
	private array $transaction = [];

	/**
	 * A controller over one readable source object `u-1`.
	 *
	 * @param array<string, mixed> $params    The request parameters.
	 * @param list<string>         $rights    The actions the caller holds on the schema.
	 * @param bool                 $readable  Whether the caller can read the source.
	 * @param bool|\Exception      $saveFails Whether the save refuses; an exception is the refusal it throws.
	 * @param bool                 $signedIn  Whether a user is signed in.
	 * @param array<string, mixed> $links     What the link copier answers.
	 *
	 * @return ObjectsController
	 */
	private function controller(array $params, array $rights, bool $readable = true, bool|\Exception $saveFails = false, bool $signedIn = true, array $links = ['relationRows' => [], 'incoming' => []], bool $readBack = true): ObjectsController {
		$source = new ObjectEntity();
		$source->setUuid('u-1');
		$source->setOwner('anna');
		$source->setObject(['naam' => 'Zaaksysteem A', 'leverancier' => 'Conduction', 'id' => 'u-1']);

		$schema = new Schema();
		$schema->setId(10);
		$schema->setProperties(['naam' => ['type' => 'string'], 'leverancier' => ['type' => 'string']]);
		$register = new Register();
		$register->setId(1);

		$this->objectService = $this->createMock(ObjectService::class);
		if ($readable === true) {
			$this->objectService->method('find')->willReturnCallback(
				function (int|string $id) use ($source, $readBack): ?ObjectEntity {
					if ($id !== 'u-2') {
						return $source;
					}

					if ($readBack === false) {
						return null;
					}

					$copy = new ObjectEntity();
					$copy->setUuid('u-2');
					return $copy;
				}
			);
		} else {
			$this->objectService->method('find')->willThrowException(new RuntimeException('not readable'));
		}

		$this->objectService->method('getRegister')->willReturn(1);
		$this->objectService->method('getSchema')->willReturn(10);
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn($schema);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use ($saveFails): ObjectEntity {
				if ($saveFails instanceof \Exception) {
					throw $saveFails;
				}

				if ($saveFails === true) {
					throw new RuntimeException('refused');
				}

				$this->saved[] = $object;
				$copy = new ObjectEntity();
				$copy->setUuid('u-2');
				$copy->setObject($object);
				return $copy;
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(($signedIn === true) ? $user : null);

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$request->method('getParams')->willReturn($params);

		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('hasPermission')->willReturnCallback(
			static fn (PermissionAsk $ask): bool => in_array($ask->action, $rights, true)
		);
		$this->copyObject = $this->createMock(CopyObject::class);
		$this->copyObject->method('links')->willReturn($links);
		$this->copyFiles = $this->createMock(ObjectFileCopierInterface::class);
		$this->transaction = [];
		$db = $this->createMock(IDBConnection::class);
		foreach (['beginTransaction' => 'begin', 'commit' => 'commit', 'rollBack' => 'rollBack'] as $method => $label) {
			$db->method($method)->willReturnCallback(
				function () use ($label): bool {
					$this->transaction[] = $label;
					return true;
				}
			);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				IDBConnection::class => $db,
				CopyObject::class => $this->copyObject,
				ObjectFileCopierInterface::class => $this->copyFiles,
				default => $permissions,
			}
		);

		return ObjectsControllerFactory::create(
			'openregister',
			$request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$container,
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$session,
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class),
			windowService: $this->createMock(DeletionWindowService::class)
		);
	}//end controller()
}//end class
