<?php

/**
 * Unit tests for AnonymizationPlanner.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller\Support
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

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Files\Controller\Support\AnonymizationPlanner;
use OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileTextDomain;
use OCA\OpenRegister\Files\Controller\Support\FileTextMappers;
use OCA\OpenRegister\Files\Controller\Support\FileTextPlatform;
use OCA\OpenRegister\Files\Controller\Support\PolicyContextParam;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Kernel\Contracts\RedactionProfileApplierInterface;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Planning an anonymisation: refusals for a missing, already anonymised or closed file, then the detected
 * entities, deduplicated by value and filtered through the redaction profile when one is installed.
 */
#[CoversClass(AnonymizationPlanner::class)]
#[UsesClass(CallerFileAccess::class)]
#[UsesClass(ControllerSession::class)]
#[UsesClass(FileTextControllerServices::class)]
#[UsesClass(FileTextDomain::class)]
#[UsesClass(FileTextMappers::class)]
#[UsesClass(FileTextPlatform::class)]
#[UsesClass(PolicyContextParam::class)]
final class AnonymizationPlannerTest extends TestCase {

	/**
	 * The signed-in user.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The detected entities.
	 *
	 * @var EntityRelationMapperInterface&MockObject
	 */
	private EntityRelationMapperInterface&MockObject $relations;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Set up the mocks every test shares, with `alice` signed in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->userSession = $this->createMock(IUserSession::class);
		$this->relations = $this->createMock(EntityRelationMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->request = $this->createMock(IRequest::class);
	}

	/**
	 * Sign in `alice`.
	 *
	 * @return void
	 */
	private function signIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
	}

	/**
	 * The planner, with or without a redaction profile applier.
	 *
	 * @param RedactionProfileApplierInterface|null $profiles The profile applier.
	 *
	 * @return AnonymizationPlanner
	 */
	private function planner(?RedactionProfileApplierInterface $profiles = null): AnonymizationPlanner {
		$blank = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();

		return new AnonymizationPlanner(
			$this->request,
			new FileTextControllerServices(
				session: new ControllerSession(
					userSession: $this->userSession,
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->logger
				),
				mappers: new FileTextMappers(entityRelationMapper: $this->relations),
				domain: new FileTextDomain(
					textExtractor: $blank(TextExtractionService::class),
					fileService: $this->createMock(FileServiceInterface::class),
					manualEntityService: $blank(ManualEntityService::class),
					profiles: $profiles
				),
				platform: new FileTextPlatform(rootFolder: $this->createMock(IRootFolder::class))
			)
		);
	}

	/**
	 * A file node with a name.
	 *
	 * @param string $name The file name.
	 *
	 * @return File
	 */
	private function file(string $name): File {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn($name);

		return $file;
	}

	/**
	 * Assert a failure answer.
	 *
	 * @param mixed $result The planner's result.
	 * @param int $status The expected status.
	 * @param string $message The expected message.
	 *
	 * @return void
	 */
	private function assertFailure(mixed $result, int $status, string $message): void {
		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame($status, $result->getStatus());
		$this->assertSame(['success' => false, 'message' => $message], $result->getData());
	}

	/**
	 * A missing file is a 404 and nothing is read.
	 *
	 * @return void
	 */
	public function testMissingFileIsNotFound(): void {
		$this->signIn();
		$this->relations->expects($this->never())->method('findEntitiesForAnonymization');

		$this->assertFailure($this->planner()->plan(5, null), 404, 'File not found');
	}

	/**
	 * A file whose name says it is already anonymised is a 400.
	 *
	 * @return void
	 */
	public function testAnonymizedFileIsRefused(): void {
		$this->signIn();
		$this->relations->expects($this->never())->method('findEntitiesForAnonymization');

		$this->assertFailure($this->planner()->plan(5, $this->file('report_anonymized.pdf')), 400, 'File is already anonymized');
	}

	/**
	 * Without a signed-in user nobody may add beside the file: 403.
	 *
	 * @return void
	 */
	public function testAnonymousMayNotAddBeside(): void {
		$this->relations->expects($this->never())->method('findEntitiesForAnonymization');

		$this->assertFailure(
			$this->planner()->plan(5, $this->file('report.pdf')),
			403,
			'You may not add files to this file\'s folder'
		);
	}

	/**
	 * A file without detected entities is a 400 asking for extraction first, and nothing is logged.
	 *
	 * @return void
	 */
	public function testNoEntitiesIsRefused(): void {
		$this->signIn();
		$this->relations->method('findEntitiesForAnonymization')->with(5)->willReturn([]);
		$this->logger->expects($this->never())->method('debug');

		$this->assertFailure(
			$this->planner()->plan(5, $this->file('report.pdf')),
			400,
			'No entities detected in this file. Run text extraction first.'
		);
	}

	/**
	 * Without a profile, the entities are deduplicated by value and keyed; the profile is null.
	 *
	 * @return void
	 */
	public function testEntitiesAreDeduplicatedAndKeyed(): void {
		$this->signIn();
		$this->relations->method('findEntitiesForAnonymization')->with(5)->willReturn(
			[
				['entity_value' => 'Jan', 'entity_type' => 'person', 'policy_match' => 'bsn-rule'],
				['entity_value' => 'Jan', 'entity_type' => 'person'],
				['entity_value' => 'Utrecht', 'entity_type' => 'location'],
			]
		);
		$this->logger->expects($this->once())->method('debug')->with(
			'[FileTextController] Found entities to anonymize',
			$this->callback(static fn (array $c): bool => $c['file_id'] === 5 && $c['entity_count'] === 2)
		);

		$result = $this->planner()->plan(5, $this->file('report.pdf'));

		$this->assertSame(
			[
				[
					['text' => 'Jan', 'entityType' => 'person', 'policyMatch' => 'bsn-rule', 'key' => substr(md5('Janperson'), 0, 8)],
					['text' => 'Utrecht', 'entityType' => 'location', 'policyMatch' => null, 'key' => substr(md5('Utrechtlocation'), 0, 8)],
				],
				null,
			],
			$result
		);
	}

	/**
	 * A profile filters the entities with the request's policy context and names itself in the plan.
	 *
	 * @return void
	 */
	public function testProfileFiltersWithThePolicyContext(): void {
		$this->signIn();
		$this->request->method('getParam')->with('policyContext', [])->willReturn('{"audience":"public"}');
		$this->relations->method('findEntitiesForAnonymization')->willReturn([['entity_value' => 'Jan', 'entity_type' => 'person']]);
		$profiles = $this->createMock(RedactionProfileApplierInterface::class);
		$profiles->expects($this->once())->method('apply')->with(
			$this->callback(static fn (array $e): bool => count($e) === 1 && $e[0]['text'] === 'Jan'),
			['audience' => 'public']
		)->willReturn(['entities' => [['text' => 'Jan']], 'profile' => 'woo']);

		$this->assertSame([[['text' => 'Jan']], 'woo'], $this->planner($profiles)->plan(5, $this->file('report.pdf')));
	}

	/**
	 * A profile that keeps everything visible leaves nothing to replace: 400.
	 *
	 * @return void
	 */
	public function testProfileKeepingEverythingIsRefused(): void {
		$this->signIn();
		$this->relations->method('findEntitiesForAnonymization')->willReturn([['entity_value' => 'Jan', 'entity_type' => 'person']]);
		$profiles = $this->createMock(RedactionProfileApplierInterface::class);
		$profiles->method('apply')->willReturn(['entities' => [], 'profile' => 'open']);

		$this->assertFailure(
			$this->planner($profiles)->plan(5, $this->file('report.pdf')),
			400,
			'The redaction profile keeps every entity in this file visible; nothing to replace.'
		);
	}

	/**
	 * An unknown profile is a 422 with the applier's message.
	 *
	 * @return void
	 */
	public function testUnknownProfileIsUnprocessable(): void {
		$this->signIn();
		$this->relations->method('findEntitiesForAnonymization')->willReturn([['entity_value' => 'Jan', 'entity_type' => 'person']]);
		$profiles = $this->createMock(RedactionProfileApplierInterface::class);
		$profiles->method('apply')->willThrowException(new InvalidArgumentException('Unknown redaction profile "x"'));

		$this->assertFailure($this->planner($profiles)->plan(5, $this->file('report.pdf')), 422, 'Unknown redaction profile "x"');
	}

	/**
	 * The failure answer carries success false, the message and the status.
	 *
	 * @return void
	 */
	public function testAnonymizeFailureShape(): void {
		$this->assertFailure($this->planner()->anonymizeFailure('Nope', 409), 409, 'Nope');
	}
}
