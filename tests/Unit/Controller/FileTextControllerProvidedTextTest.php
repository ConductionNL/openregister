<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Controller\FileTextController;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\ProvidedTextRequest;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Service\File\OcrWords;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FileTextControllerFactory;
use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\Files\Folder;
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

/**
 * `PUT /api/files/{id}/text` stores text a caller already extracted, with its OCR word boxes.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
 */
#[CoversClass(\OCA\OpenRegister\Files\Controller\FileTextController::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextBody::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\CallerFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextDomain::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextMappers::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\PolicyContextParam::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\ProvidedTextRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWords::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationPlanner::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizationReport::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\AnonymizeRequestOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessScopes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTextEndpoints::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ManualEntityEndpoint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\PdfAnonymisationFailure::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Controller\Support\ProvidedTextReader::class)]
final class FileTextControllerProvidedTextTest extends TestCase {

	private const WORDS = [
		['text' => 'Jan', 'page' => 1, 'box' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.1, 'h' => 0.05]],
		['text' => 'Jansen', 'page' => 1, 'box' => ['x' => 0.22, 'y' => 0.2, 'w' => 0.15, 'h' => 0.05]],
	];

	/** @var TextExtractionService&MockObject */
	private TextExtractionService $extractor;

	protected function setUp(): void {
		$this->extractor = $this->createMock(TextExtractionService::class);
		$this->extractor->method('readExtractedText')->willReturn(
			['text' => 'Brief aan Jan Jansen', 'chunkCount' => 2, 'extractedAt' => '2026-12-05T16:00:00+00:00']
		);
	}//end setUp()

	/**
	 * The controller under a caller whose own tree holds the given nodes.
	 *
	 * @param array<string, mixed> $body        The request body.
	 * @param list<File>           $nodes       What the caller's own tree holds under the id.
	 * @param string               $contentType The request's Content-Type.
	 *
	 * @return FileTextController The controller.
	 */
	private function controller(array $body, array $nodes, string $contentType='application/json'): FileTextController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static function (string $name) use ($contentType): string {
				if (strtolower($name) === 'content-type') {
					return $contentType;
				}

				return '';
			}
		);
		$request->method('getParams')->willReturn($body);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default=null): mixed => $body[$key] ?? $default);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn($nodes);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);

		return FileTextControllerFactory::create(
			'openregister',
			$request,
			$this->extractor,
			$this->createMock(FileService::class),
			$this->createMock(EntityRelationMapper::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(ManualEntityService::class),
			$session,
			$rootFolder,
			$this->createMock(IGroupManager::class)
		);
	}//end controller()

	private function file(bool $updateable): File {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn($updateable);

		return $file;
	}//end file()

	public function testTheTextAndItsWordBoxesAreStored(): void {
		$stored = null;
		$this->extractor->expects($this->once())->method('extractFromProvidedText')
			->willReturnCallback(static function (ProvidedTextRequest $request) use (&$stored): void {
				$stored = $request;
			});

		$response = $this->controller(['text' => 'Brief aan Jan Jansen', 'words' => self::WORDS, 'entityTypes' => ['PERSON']], [$this->file(true)])
			->provideFileText(42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(42, $data['fileId']);
		$this->assertSame('Brief aan Jan Jansen', $data['text']);
		$this->assertSame(2, $data['chunkCount']);
		$this->assertInstanceOf(ProvidedTextRequest::class, $stored);
		$this->assertSame(42, $stored->fileId);
		$this->assertSame(['PERSON'], $stored->entityTypes);
		$this->assertSame('ocr', $stored->method);
		$this->assertCount(2, $stored->words);
		$this->assertSame(['x' => 0.22, 'y' => 0.2, 'w' => 0.15, 'h' => 0.05], $stored->words[1]['box']);
	}//end testTheTextAndItsWordBoxesAreStored()

	public function testTextWithoutWordsIsStoredToo(): void {
		$this->extractor->expects($this->once())->method('extractFromProvidedText')
			->with($this->callback(static fn (ProvidedTextRequest $request): bool => $request->words === null && $request->entityTypes === null));

		$response = $this->controller(['text' => 'Brief aan Jan Jansen'], [$this->file(true)])->provideFileText(42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testTextWithoutWordsIsStoredToo()

	public function testAReadOnlyShareMayNotRewriteTheText(): void {
		$this->extractor->expects($this->never())->method('extractFromProvidedText');

		$response = $this->controller(['text' => 'Iets anders'], [$this->file(false)])->provideFileText(42);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'message' => 'You may not change this file.', 'fileId' => 42], actual: $response->getData());
	}//end testAReadOnlyShareMayNotRewriteTheText()

	public function testAFileTheCallerCannotOpenIsNotFound(): void {
		$this->extractor->expects($this->never())->method('extractFromProvidedText');

		$response = $this->controller(['text' => 'Iets'], [])->provideFileText(42);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(expected: ['success' => false, 'message' => 'File not found.', 'fileId' => 42], actual: $response->getData());
	}//end testAFileTheCallerCannotOpenIsNotFound()

	public function testABoxOutsideTheImageIsRefusedBeforeAnythingIsStored(): void {
		// The service validates the words before it stores anything, as the real one does.
		$this->extractor->expects($this->once())->method('extractFromProvidedText')
			->willReturnCallback(static function (ProvidedTextRequest $request): void {
				OcrWords::normalise(words: (array)$request->words);
			});
		$words = self::WORDS;
		$words[0]['box']['x'] = 1.4;

		$response = $this->controller(['text' => 'Brief aan Jan Jansen', 'words' => $words], [$this->file(true)])->provideFileText(42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('words[0].box', $response->getData()['message']);
	}//end testABoxOutsideTheImageIsRefusedBeforeAnythingIsStored()

	public function testMissingTextIsRefused(): void {
		$this->extractor->expects($this->never())->method('extractFromProvidedText');

		$response = $this->controller(['words' => self::WORDS], [$this->file(true)])->provideFileText(42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('text is required', $response->getData()['message']);
	}//end testMissingTextIsRefused()

	public function testEntityTypesMustBeNames(): void {
		$this->extractor->expects($this->never())->method('extractFromProvidedText');

		$response = $this->controller(['text' => 'Brief', 'entityTypes' => 'PERSON'], [$this->file(true)])->provideFileText(42);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testEntityTypesMustBeNames()

	public function testAFormBodyIsRefused(): void {
		$this->extractor->expects($this->never())->method('extractFromProvidedText');

		$response = $this->controller(['text' => 'Brief'], [$this->file(true)], 'application/x-www-form-urlencoded')->provideFileText(42);

		$this->assertSame(Http::STATUS_UNSUPPORTED_MEDIA_TYPE, $response->getStatus());
	}//end testAFormBodyIsRefused()
}//end class
