<?php

/**
 * FileTextController edges: the anonymise refusals before any write, a partial result, and provided text that fails.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Controller\FileTextController;
use OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileAccessScopes;
use OCA\OpenRegister\Files\Controller\Support\FileTextDomain;
use OCA\OpenRegister\Files\Controller\Support\FileTextOptions;
use OCA\OpenRegister\Files\Controller\Support\FileTextMappers;
use OCA\OpenRegister\Files\Controller\Support\FileTextPlatform;
use OCA\OpenRegister\Files\Service\File\FileChangeScope;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileApplier;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use OCA\OpenRegister\Service\RedactionPolicy\RedactionProfileSourceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The branches of anonymizeFile and provideFileText the other FileTextController tests leave unrun.
 */
#[CoversClass(\OCA\OpenRegister\Files\Controller\FileTextController::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\FileChangeScope::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextDomain::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextMappers::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\PolicyContextParam::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\CallerFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\ProvidedTextRequest::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentAnonymization::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\ProfileApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessScopes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationPlanner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationReport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizeRequestOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextEndpoints::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ManualEntityEndpoint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\PdfAnonymisationFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextReader::class)]
class FileTextControllerAnonymizeEdgesTest extends TestCase {

	/**
	 * The request double; its body and parameters are set per test.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * The file service double.
	 *
	 * @var FileService&MockObject
	 */
	private FileService $fileService;

	/**
	 * The text extraction double.
	 *
	 * @var TextExtractionService&MockObject
	 */
	private TextExtractionService $extractor;

	/**
	 * Set up the doubles every controller shares.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request     = $this->createMock(IRequest::class);
		$this->fileService = $this->createMock(FileService::class);
		$this->extractor   = $this->createMock(TextExtractionService::class);

		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('besluit.pdf');
		$file->method('getId')->willReturn(10);
		$file->method('isUpdateable')->willReturn(true);
		$this->fileService->method('getFileById')->willReturn($file);
	}//end setUp()

	/**
	 * The controller, the caller able to open file 10.
	 *
	 * @param array<int, array<string, mixed>> $entities   The detected entities.
	 * @param FileChangeScope|null             $changes    The object rule for adding a file beside it.
	 * @param bool                             $withFinance Whether a 'finance' profile that redacts IBAN exists.
	 *
	 * @return FileTextController
	 */
	private function controller(array $entities, ?FileChangeScope $changes=null, bool $withFinance=false): FileTextController {
		$relations = $this->createMock(EntityRelationMapper::class);
		$relations->method('findEntitiesForAnonymization')->willReturn($entities);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$this->fileService->getFileById(10)]);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		$profiles = null;
		if ($withFinance === true) {
			$source = $this->createMock(RedactionProfileSourceInterface::class);
			$source->method('redactionProfileObjects')->willReturn(
				[
					[
						'@self' => ['slug' => 'finance', 'uuid' => 'u1'],
						'name' => 'Finance',
						'redact' => ['IBAN'],
						'method' => 'mask',
						'active' => true,
						'layer' => 'local',
					],
				]
			);
			$profiles = new ProfileApplier($source, new ProfileResolver());
		}

		return new FileTextController(
			$this->request,
			new FileTextControllerServices(
				session: new ControllerSession(userSession: $session, groupManager: $this->createMock(IGroupManager::class), logger: new NullLogger()),
				mappers: new FileTextMappers(entityRelationMapper: $relations),
				domain: new FileTextDomain(
					textExtractor: $this->extractor,
					fileService: $this->fileService,
					manualEntityService: $this->createMock(ManualEntityService::class),
					options: new FileTextOptions(profiles: $profiles, scopes: new FileAccessScopes(change: $changes))
				),
				platform: new FileTextPlatform(rootFolder: $rootFolder)
			)
		);
	}//end controller()

	/**
	 * Request parameters by name.
	 *
	 * @param array<string, mixed> $params The parameters.
	 * @param string               $type   The Content-Type header.
	 *
	 * @return void
	 */
	private function params(array $params, string $type='application/json'): void {
		$this->request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default));
		$this->request->method('getParams')->willReturn($params);
		$this->request->method('getHeader')->willReturnCallback(
			static function (string $name) use ($type): string {
				if (strtolower($name) === 'content-type') {
					return $type;
				}

				return '';
			}
		);
	}//end params()

	/**
	 * A change scope whose object lookup fails, which refuses adding beside the file.
	 *
	 * @return FileChangeScope
	 */
	private function refusingChangeScope(): FileChangeScope {
		$serviceRoot = $this->createMock(IRootFolder::class);
		$serviceRoot->method('getUserFolder')->willThrowException(new RuntimeException('no service account folder'));

		return new FileChangeScope(
			fileOwners: new ReviewPolicyFileOwners(rootFolder: $serviceRoot, owners: $this->createMock(ManagedFileOwnerLookup::class)),
			objectFileAccess: $this->createMock(ObjectFileAccess::class)
		);
	}//end refusingChangeScope()

	/**
	 * Without the object's right to add files, nothing is anonymised and the answer is 403.
	 *
	 * @return void
	 */
	public function testNoRightToAddBesideTheFileIsA403(): void {
		$this->params([]);
		$this->fileService->expects($this->never())->method('anonymizeDocument');

		$response = $this->controller(entities: [['entity_value' => 'Jan Jansen', 'entity_type' => 'PERSON']], changes: $this->refusingChangeScope())
			->anonymizeFile(10);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame('You may not add files to this file\'s folder', $response->getData()['message']);
		$this->assertFalse($response->getData()['success']);
	}//end testNoRightToAddBesideTheFileIsA403()

	/**
	 * A profile that redacts none of the detected types leaves nothing to replace: 400, no write.
	 *
	 * @return void
	 */
	public function testAProfileThatKeepsEveryEntityVisibleIsA400(): void {
		$this->params(['policyContext' => ['profile' => 'finance']]);
		$this->fileService->expects($this->never())->method('anonymizeDocument');

		$response = $this->controller(
			entities: [['entity_value' => 'Jan Jansen', 'entity_type' => 'PERSON', 'policy_match' => null]],
			withFinance: true
		)->anonymizeFile(10);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			'The redaction profile keeps every entity in this file visible; nothing to replace.',
			$response->getData()['message']
		);
	}//end testAProfileThatKeepsEveryEntityVisibleIsA400()

	/**
	 * Entities that survive in the output make the answer incomplete, with the review hint.
	 *
	 * @return void
	 */
	public function testResidualEntitiesMakeTheAnswerIncomplete(): void {
		$this->params([]);
		$out = $this->createMock(File::class);
		$out->method('getId')->willReturn(20);
		$out->method('getPath')->willReturn('/behandelaar/files/besluit_anonymized.pdf');
		$this->fileService->method('anonymizeDocument')->willReturn($out);
		$this->fileService->method('getLastResidualEntities')->willReturn([['text' => 'Jan Jansen', 'type' => 'PERSON']]);

		$data = $this->controller(entities: [['entity_value' => 'Jan Jansen', 'entity_type' => 'PERSON', 'policy_match' => null]])
			->anonymizeFile(10)
			->getData();

		$this->assertTrue($data['success']);
		$this->assertFalse($data['complete']);
		$this->assertSame(1, $data['residual_count']);
		$this->assertSame(
			'File anonymized, but some entities could not be fully removed — review the output'
			.' and refine the entities (manual entities, skip unselected occurrences).',
			$data['message']
		);
	}//end testResidualEntitiesMakeTheAnswerIncomplete()

	/**
	 * Provided text for a file the extractor cannot find answers the same 404 as a file the caller cannot open.
	 *
	 * @return void
	 */
	public function testProvidedTextForAFileTheExtractorCannotFindIsA404(): void {
		$this->params(['text' => 'Brief aan Jan Jansen']);
		$this->extractor->method('extractFromProvidedText')->willThrowException(new NotFoundException('gone'));

		$response = $this->controller(entities: [])->provideFileText(10);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => 'File not found.', 'fileId' => 10], $response->getData());
	}//end testProvidedTextForAFileTheExtractorCannotFindIsA404()

	/**
	 * Provided text the store fails on is a 500 that names the failure.
	 *
	 * @return void
	 */
	public function testProvidedTextTheStoreFailsOnIsA500(): void {
		$this->params(['text' => 'Brief aan Jan Jansen']);
		$this->extractor->method('extractFromProvidedText')->willThrowException(new RuntimeException('chunk table locked'));

		$response = $this->controller(entities: [])->provideFileText(10);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => 'Failed to store the provided text: chunk table locked'], $response->getData());
	}//end testProvidedTextTheStoreFailsOnIsA500()
}//end class
