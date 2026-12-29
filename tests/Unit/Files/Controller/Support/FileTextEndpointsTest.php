<?php

/**
 * FileTextEndpoints: the file-text controller's helpers, wired from one services bundle.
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
 * @spec exclude Unit test of the file-text endpoint helper wiring (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Files\Controller\Support\AnonymizeRequestOptions;
use OCA\OpenRegister\Files\Controller\Support\FileTextControllerServices;
use OCA\OpenRegister\Files\Controller\Support\FileTextDomain;
use OCA\OpenRegister\Files\Controller\Support\FileTextEndpoints;
use OCA\OpenRegister\Files\Controller\Support\FileTextMappers;
use OCA\OpenRegister\Files\Controller\Support\FileTextPlatform;
use OCA\OpenRegister\Files\Controller\Support\ManualEntityEndpoint;
use OCA\OpenRegister\Files\Controller\Support\PdfAnonymisationFailure;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\IRootFolder;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionProperty;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;

/**
 * Tests for FileTextEndpoints.
 */
class FileTextEndpointsTest extends TestCase {

	/**
	 * The request every helper reads.
	 *
	 * @var IRequest
	 */
	private IRequest $request;

	/**
	 * The logger in the session bundle.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * The unit under test.
	 *
	 * @var FileTextEndpoints
	 */
	private FileTextEndpoints $endpoints;

	/**
	 * Wire the helpers from a services bundle.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$blank         = static fn (string $class): object => (new ReflectionClass($class))->newInstanceWithoutConstructor();
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($key === 'scope') ? 'dossier' : $default
		);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->endpoints = new FileTextEndpoints(
			request: $this->request,
			services: new FileTextControllerServices(
				session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->logger
				),
				mappers: new FileTextMappers(entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class), entityRelationReads: $this->createMock(EntityRelationRedactionReadsInterface::class)),
				domain: new FileTextDomain(
					textExtractor: $blank(TextExtractionService::class),
					fileService: $this->createMock(FileServiceInterface::class),
					manualEntityService: $blank(ManualEntityService::class)
				),
				platform: new FileTextPlatform(rootFolder: $this->createMock(IRootFolder::class))
			)
		);
	}

	/**
	 * Each helper is built once and exposed.
	 *
	 * @return void
	 */
	public function testEveryHelperIsBuilt(): void {
		$this->assertInstanceOf(ManualEntityEndpoint::class, $this->endpoints->manualEntities);
		$this->assertInstanceOf(PdfAnonymisationFailure::class, $this->endpoints->pdfFailures);
		$this->assertInstanceOf(AnonymizeRequestOptions::class, $this->endpoints->anonymizeOptions);
	}

	/**
	 * The anonymise options read this request.
	 *
	 * @return void
	 */
	public function testTheOptionsReadTheRequest(): void {
		$this->assertSame('dossier', $this->endpoints->anonymizeOptions->scope());
	}

	/**
	 * The PDF failure helper and the manual entity endpoint log to the session's logger.
	 *
	 * @return void
	 */
	public function testTheHelpersShareTheSessionLogger(): void {
		$this->assertSame($this->logger, (new ReflectionProperty(PdfAnonymisationFailure::class, 'logger'))->getValue($this->endpoints->pdfFailures));
		$this->assertSame($this->logger, (new ReflectionProperty(ManualEntityEndpoint::class, 'logger'))->getValue($this->endpoints->manualEntities));
		$this->assertSame($this->request, (new ReflectionProperty(ManualEntityEndpoint::class, 'request'))->getValue($this->endpoints->manualEntities));
	}
}
