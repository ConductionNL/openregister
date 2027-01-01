<?php

/**
 * InboundMessageController: a message that is read, and one whose reading fails.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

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

#[CoversClass(\OCA\OpenRegister\Controller\InboundMessageController::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteContentConsent::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\InboundMessage\RemoteReferenceHold::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\CallerFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\AddressListSplitter::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlBody::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderParser::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageReader::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\InboundMessageViewing::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlAttachmentReader::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EmlHeaderReader::class)]
class InboundMessageControllerReadTest extends TestCase {

	/**
	 * The controller for a reader who may open file 7, which is the given node.
	 *
	 * @param File            $node   The file node under id 7.
	 * @param LoggerInterface $logger The controller's logger.
	 *
	 * @return InboundMessageController
	 */
	private function controller(File $node, LoggerInterface $logger): InboundMessageController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->with(7)->willReturn([$node]);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('pieter')->willReturn($userFolder);
		$root->method('getById')->with(7)->willReturn([$node]);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('');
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
					logger: $logger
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
	 * A readable `.eml` file answers 200 with the parsed message.
	 *
	 * @return void
	 */
	public function testAReadableMessageIsAnswered(): void {
		$eml = "From: Alice <alice@example.org>\r\nTo: bob@example.org\r\nSubject: Hello there\r\n"
			. "Date: Mon, 1 Jun 2026 10:00:00 +0000\r\nContent-Type: text/plain; charset=utf-8\r\n\r\nPlain body\r\n";
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, $eml);
		rewind($stream);

		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn('message.eml');
		$node->method('fopen')->willReturn($stream);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = $this->controller(node: $node, logger: $logger)->show(fileId: 7);

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('Hello there', $data['subject']);
		$this->assertFalse($data['remoteAllowed']);
	}//end testAReadableMessageIsAnswered()

	/**
	 * A message whose reading throws answers 500 and logs the failure class only.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswers500AndIsLogged(): void {
		$node = $this->createMock(File::class);
		$node->method('getName')->willReturn('message.eml');
		$node->method('fopen')->willReturn(false);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->logicalAnd(
				$this->stringContains('The message of file 7 could not be read'),
				$this->stringContains('EmlParseException')
			)
		);

		$response = $this->controller(node: $node, logger: $logger)->allowRemote(fileId: 7);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The message could not be read.'], $response->getData());
	}//end testAFailedReadAnswers500AndIsLogged()
}//end class
