<?php

/**
 * Tail test for ExportRunsController::download(): an export file that cannot be opened is gone.
 *
 * The run is found and readable to the caller, but its file does not open:
 * the answer is 410 and the download is not counted.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-downloads-are-counted-on-the-run
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ExportRunsController;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCP\Files\File;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(ExportRunsController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunFile::class)]
#[UsesClass(DateTimeNormalizer::class)]
final class ExportRunsControllerTailTest extends TestCase {

	public function testAnExportFileThatCannotBeOpenedIsGoneAndNotCounted(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$file = $this->createMock(File::class);
		$file->method('fopen')->with('r')->willReturn(false);
		$runs = $this->createMock(ExportRunRecorder::class);
		$runs->method('openForDownload')->willReturn(['status' => 200, 'file' => $file]);
		$runs->expects($this->never())->method('countDownload');

		$request    = $this->createMock(IRequest::class);
		$controller = new ExportRunsController($request, $runs, $session, $this->createMock(ExportRightService::class), new \OCA\OpenRegister\Controller\Support\ExportRunFilters($request, new DateTimeNormalizer($this->createMock(LoggerInterface::class))));

		$response = $controller->download(uuid: 'run-1');

		$this->assertSame(410, $response->getStatus());
		$this->assertSame(['error' => 'The file of this export could not be opened.'], $response->getData());
	}
}
