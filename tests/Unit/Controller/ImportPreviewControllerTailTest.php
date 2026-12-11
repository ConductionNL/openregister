<?php

/**
 * Tail test for ImportPreviewController: a session gone at the manage check is refused 403.
 *
 * Taking a preview reads the session for the caller's uid and again to decide
 * whether they may manage the target register. A session that is gone by the
 * manage check may not manage it, and no preview is taken.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ImportPreviewController;
use OCA\OpenRegister\Db\ImportPreviewMapper;
use OCA\OpenRegister\Db\ImportPreviewRowMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Service\Import\ImportPreviewService;
use OCA\OpenRegister\Service\Import\SourceRowReader;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ImportPreviewControllerFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(ImportPreviewController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ImportPreviewPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SessionPrincipal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(SourceRowReader::class)]
final class ImportPreviewControllerTailTest extends TestCase {

	public function testASessionGoneAtTheManageCheckIsRefused403(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);

		$request = $this->createMock(IRequest::class);
		$request->method('getUploadedFile')->willReturn(['name' => 'rows.csv', 'tmp_name' => '/tmp/rows.csv', 'error' => 0, 'size' => 10]);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ['register' => '7'][$key] ?? $default);

		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturn(new Register());
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');
		$service = $this->createMock(ImportPreviewService::class);
		$service->expects($this->never())->method($this->anything());

		$controller = ImportPreviewControllerFactory::create(
			'openregister',
			$request,
			$service,
			$this->createMock(ImportPreviewMapper::class),
			$this->createMock(ImportPreviewRowMapper::class),
			new SourceRowReader(),
			$registers,
			$this->createMock(IJobList::class),
			$session,
			$groups
		);

		$response = $controller->create();

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'User does not have permission to manage this register'], $response->getData());
	}
}
