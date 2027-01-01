<?php

/**
 * InboundMessageController::frame: the message body is served with a policy of its own.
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
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent;
use OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold;
use OCA\OpenRegister\Files\Service\TextExtraction\EmlParser;
use OCA\OpenRegister\Kernel\Contracts\OperatorActionAuditInterface;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\Files\File;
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

/**
 * A `srcdoc` frame inherits the Files page's policy, which allows no remote image, so an
 * allowed message showed none (cov-pw-9). The frame route answers the cleaned body with
 * its own policy: remote images only once the reader allowed them, never scripts.
 *
 * @spec openspec/specs/instance-hardening/spec.md#requirement-content-does-not-leave-to-an-unverified-address-or-fetch-remote-references-unasked-req-ihc-004
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(InboundMessageController::class)]
#[UsesClass(InboundMessageView::class)]
#[UsesClass(RemoteContentConsent::class)]
#[UsesClass(RemoteReferenceHold::class)]
#[UsesClass(CallerFileAccess::class)]
#[UsesClass(EmlParser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderParser::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageReader::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageViewing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderReader::class)]
final class InboundMessageControllerFrameTest extends TestCase {

	private const EML = "From: Fien Fictief <fien@example.org>\r\nTo: balie@example.org\r\nSubject: Foto\r\n"
		."MIME-Version: 1.0\r\nContent-Type: text/html; charset=utf-8\r\n\r\n"
		.'<p>Zie foto</p><img src="https://images.example.org/a.png">'."\r\n";

	/**
	 * The controller for reader 'pieter' who may open file 5, a message, with remote content allowed or not.
	 *
	 * @param bool $remoteAllowed Whether pieter allowed remote content for file 5.
	 * @param list<int> $readable The file ids pieter may open.
	 *
	 * @return InboundMessageController
	 */
	private function controller(bool $remoteAllowed, array $readable = [5]): InboundMessageController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('foto.eml');
		$file->method('getId')->willReturn(5);
		$file->method('getSize')->willReturn(strlen(self::EML));
		$file->method('fopen')->willReturnCallback(function () {
			$stream = fopen('php://memory', 'r+');
			fwrite($stream, self::EML);
			rewind($stream);
			return $stream;
		});
		$file->method('getContent')->willReturn(self::EML);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturnCallback(fn (int $id): array => in_array($id, $readable, true) === true ? [$file] : []);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($userFolder);
		$root->method('getById')->willReturn([$file]);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn($remoteAllowed === true ? '[5]' : '[]');

		$view = new InboundMessageView(
			$root,
			new EmlParser($this->createMock(LoggerInterface::class)),
			new RemoteReferenceHold(),
			new RemoteContentConsent($config, $this->createMock(OperatorActionAuditInterface::class), $this->createMock(LoggerInterface::class))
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
	 * Once allowed, the frame's own policy admits remote images, and still no script, and only this instance may frame it.
	 *
	 * @return void
	 */
	public function testAnAllowedMessageGetsAPolicyThatAdmitsRemoteImages(): void {
		$response = $this->controller(remoteAllowed: true)->frame(fileId: 5);

		$this->assertInstanceOf(DataDisplayResponse::class, $response);
		$this->assertSame(200, $response->getStatus());
		$this->assertStringContainsString('https://images.example.org/a.png', $response->getData());

		$policy = $response->getContentSecurityPolicy()->buildPolicy();
		$this->assertStringContainsString("default-src 'none'", $policy);
		$this->assertStringContainsString('img-src data: cid: https: http:', $policy);
		$this->assertStringContainsString("frame-ancestors 'self'", $policy);
		$this->assertStringNotContainsString('script-src', $policy);
		$this->assertStringNotContainsString('connect-src', $policy);
	}//end testAnAllowedMessageGetsAPolicyThatAdmitsRemoteImages()

	/**
	 * While held, the frame admits no remote source at all.
	 *
	 * @return void
	 */
	public function testAHeldMessageAdmitsNoRemoteSource(): void {
		$response = $this->controller(remoteAllowed: false)->frame(fileId: 5);

		$this->assertSame(200, $response->getStatus());
		$this->assertStringNotContainsString('https://images.example.org/a.png', $response->getData());
		$policy = $response->getContentSecurityPolicy()->buildPolicy();
		$this->assertStringContainsString('img-src data: cid:', $policy);
		$this->assertStringNotContainsString('https:', $policy);
		$this->assertStringNotContainsString('http:', $policy);
	}//end testAHeldMessageAdmitsNoRemoteSource()

	/**
	 * A file the reader cannot open answers 404, as the message route does.
	 *
	 * @return void
	 */
	public function testAFileTheReaderCannotOpenIsNotFound(): void {
		$this->assertSame(404, $this->controller(remoteAllowed: true, readable: [])->frame(fileId: 5)->getStatus());
	}//end testAFileTheReaderCannotOpenIsNotFound()
}//end class
