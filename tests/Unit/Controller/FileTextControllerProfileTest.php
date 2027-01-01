<?php

/**
 * The anonymise endpoint runs under the redaction profile its policyContext
 * chooses: only the entities the profile replaces reach anonymizeDocument(),
 * the profile is in the answer, and an unknown profile is a 422.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-006
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Controller\FileTextController;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileApplier;
use OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver;
use OCA\OpenRegister\Service\RedactionPolicy\RedactionProfileSourceInterface;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FileTextControllerFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Files\Controller\FileTextController::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\ProfileApplier::class)]
#[UsesClass(\OCA\OpenRegister\Service\RedactionPolicy\ProfileResolver::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextDomain::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextMappers::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\PolicyContextParam::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\CallerFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentAnonymization::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\FileExtractionOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationPlanner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationReport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizeRequestOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessScopes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextEndpoints::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ManualEntityEndpoint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\PdfAnonymisationFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextReader::class)]
class FileTextControllerProfileTest extends TestCase {

	/**
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * @var FileService&MockObject
	 */
	private FileService&MockObject $fileService;

	/**
	 * @var FileTextController
	 */
	private FileTextController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->request     = $this->createMock(IRequest::class);
		$this->fileService = $this->createMock(FileService::class);
		$relations         = $this->createMock(EntityRelationMapper::class);
		$relations->method('findEntitiesForAnonymization')->willReturn(
			[
				['entity_value' => 'Jan Jansen', 'entity_type' => 'PERSON', 'policy_match' => null],
				['entity_value' => 'NL91ABNA0417164300', 'entity_type' => 'IBAN', 'policy_match' => null],
				['entity_value' => 'Piet Klokkenluider', 'entity_type' => 'PERSON', 'policy_match' => 'uuid-always'],
			]
		);

		$userSession = $this->createMock(IUserSession::class);
		$admin       = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$userSession->method('getUser')->willReturn($admin);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$this->createMock(Node::class)]);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(true);

		$profiles = $this->createMock(RedactionProfileSourceInterface::class);
		$finance  = ['@self' => ['slug' => 'finance', 'uuid' => 'u1'], 'name' => 'Finance', 'redact' => ['IBAN'], 'method' => 'mask'];
		$profiles->method('redactionProfileObjects')->willReturn([$finance + ['active' => true, 'layer' => 'local']]);

		$this->controller = FileTextControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(TextExtractionService::class),
			$this->fileService,
			$relations,
			$this->createMock(LoggerInterface::class),
			$this->createMock(ManualEntityService::class),
			$userSession,
			$rootFolder,
			$groupManager,
			null,
			new ProfileApplier($profiles, new ProfileResolver())
		);

		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('besluit.pdf');
		$file->method('getId')->willReturn(10);
		$this->fileService->method('getFileById')->willReturn($file);
	}

	private function withContext(mixed $context): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($context): mixed {
				if ($key === 'policyContext') {
					return $context;
				}

				return $default;
			}
		);
	}

	public function testTheNamedProfileDecidesWhatIsReplaced(): void {
		$this->withContext(['profile' => 'finance']);
		$out = $this->createMock(File::class);
		$out->method('getId')->willReturn(20);
		$out->method('getPath')->willReturn('/admin/files/besluit_anonymized.pdf');

		$this->fileService->expects($this->once())->method('anonymizeDocument')->with(
			$this->anything(),
			$this->callback(
				static fn (DocumentAnonymization $run): bool => array_column($run->entities, 'text') === ['NL91ABNA0417164300', 'Piet Klokkenluider']
					&& ($run->profile['slug'] ?? null) === 'finance'
			)
		)->willReturn($out);

		$data = $this->controller->anonymizeFile(10)->getData();

		$this->assertSame(2, $data['entities_replaced']);
		$this->assertSame(['slug' => 'finance', 'name' => 'Finance', 'chosenBy' => 'named', 'method' => 'mask'], $data['profile']);
	}

	public function testAPolicyContextSentAsJsonIsRead(): void {
		$this->withContext('{"profile":"finance"}');
		$out = $this->createMock(File::class);
		$out->method('getId')->willReturn(20);
		$out->method('getPath')->willReturn('/admin/files/besluit_anonymized.pdf');
		$this->fileService->method('anonymizeDocument')->willReturn($out);

		$this->assertSame('finance', $this->controller->anonymizeFile(10)->getData()['profile']['slug']);
	}

	public function testAnUnknownProfileIsA422AndNothingIsWritten(): void {
		$this->withContext(['profile' => 'nope']);
		$this->fileService->expects($this->never())->method('anonymizeDocument');

		$response = $this->controller->anonymizeFile(10);

		$this->assertSame(422, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}
}
