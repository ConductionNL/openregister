<?php

/**
 * InboundMessageController: only a reader who may open the file sees the message or allows its remote content.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\InboundMessageController;
use OCA\OpenRegister\Controller\Support\InboundMessageAccess;
use OCA\OpenRegister\Controller\Support\InboundMessageReader;
use OCA\OpenRegister\Controller\Support\InboundMessageServices;
use OCA\OpenRegister\Controller\Support\InboundMessageViewing;
use OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Kernel\Contracts\OperatorActionAuditInterface;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Controller\InboundMessageController::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\CallerFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlParser::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageReader::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageViewing::class)]
class InboundMessageControllerTest extends TestCase {

	/**
	 * The controller for a signed-in reader whose own folder holds the given file ids.
	 *
	 * @param list<int>                    $readable The file ids the reader may open.
	 * @param OperatorActionAuditInterface $audit    The audit trail.
	 * @param bool                         $signedIn Whether anyone is signed in.
	 *
	 * @return InboundMessageController
	 */
	private function controller(array $readable, OperatorActionAuditInterface $audit, bool $signedIn=true): InboundMessageController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturnCallback(fn (int $id): array => in_array($id, $readable, true) === true ? [$this->createMock(Folder::class)] : []);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($userFolder);
		$root->method('getById')->willReturn([]);

		$view = new InboundMessageView(
			$root,
			new EmlParser($this->createMock(LoggerInterface::class)),
			new RemoteReferenceHold(),
			new RemoteContentConsent($this->createMock(IConfig::class), $audit, $this->createMock(LoggerInterface::class))
		);

		return new InboundMessageController(
			request: $this->createMock(IRequest::class),
			services: new InboundMessageServices(
				viewing: new InboundMessageViewing(
					view: $view,
					logger: $this->createMock(LoggerInterface::class)
				),
				access: new InboundMessageAccess(
					reader: new InboundMessageReader(
						userSession: $session,
						rootFolder: $root
					)
				)
			)
		);
	}//end controller()

	/**
	 * A file the reader cannot open answers 404 and records nothing.
	 *
	 * @return void
	 */
	public function testAFileTheReaderCannotOpenIsNotFound(): void {
		$audit = $this->createMock(OperatorActionAuditInterface::class);
		$audit->expects($this->never())->method('record');
		$controller = $this->controller(readable: [], audit: $audit);

		$this->assertSame(404, $controller->show(fileId: 5)->getStatus());
		$this->assertSame(404, $controller->allowRemote(fileId: 5)->getStatus());
	}//end testAFileTheReaderCannotOpenIsNotFound()

	/**
	 * Nobody signed in answers 404.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsNotFound(): void {
		$controller = $this->controller(readable: [5], audit: $this->createMock(OperatorActionAuditInterface::class), signedIn: false);

		$this->assertSame(404, $controller->show(fileId: 5)->getStatus());
	}//end testNobodySignedInIsNotFound()

	/**
	 * A readable file that is no message answers 404 naming that, and records nothing.
	 *
	 * @return void
	 */
	public function testAFileThatIsNoMessageIsNotFound(): void {
		$audit = $this->createMock(OperatorActionAuditInterface::class);
		$audit->expects($this->never())->method('record');
		$response = $this->controller(readable: [5], audit: $audit)->allowRemote(fileId: 5);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'This file is not a message'], $response->getData());
	}//end testAFileThatIsNoMessageIsNotFound()
}//end class
