<?php

/**
 * Unit tests for InboundMessageServices and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\InboundMessageAccess;
use OCA\OpenRegister\Controller\Support\InboundMessageReader;
use OCA\OpenRegister\Controller\Support\InboundMessageServices;
use OCA\OpenRegister\Controller\Support\InboundMessageViewing;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\InboundMessage\InboundMessageView;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\InboundMessageAccess::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\InboundMessageReader::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\InboundMessageServices::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\InboundMessageViewing::class)]
class InboundMessageServicesTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$view = $this->double(InboundMessageView::class);
		$logger = $this->double(LoggerInterface::class);
		$userSession = $this->double(IUserSession::class);
		$rootFolder = $this->double(IRootFolder::class);
		$fileReadScope = $this->double(FileReadScope::class);

		$services = new InboundMessageServices(
			viewing: new InboundMessageViewing(
				view: $view,
				logger: $logger
			),
			access: new InboundMessageAccess(
				reader: new InboundMessageReader(
					userSession: $userSession,
					rootFolder: $rootFolder
				),
				fileReadScope: $fileReadScope
			)
		);

		$this->assertSame($view, $services->view);
		$this->assertSame($logger, $services->logger);
		$this->assertSame($userSession, $services->userSession);
		$this->assertSame($rootFolder, $services->rootFolder);
		$this->assertSame($fileReadScope, $services->fileReadScope);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * The optional services default to null when their pairs leave them out.
	 *
	 * @return void
	 */
	public function testTheOptionalServicesDefaultToNull(): void {
		$view = $this->double(InboundMessageView::class);
		$logger = $this->double(LoggerInterface::class);
		$userSession = $this->double(IUserSession::class);
		$rootFolder = $this->double(IRootFolder::class);

		$services = new InboundMessageServices(
			viewing: new InboundMessageViewing(
				view: $view,
				logger: $logger
			),
			access: new InboundMessageAccess(
				reader: new InboundMessageReader(
					userSession: $userSession,
					rootFolder: $rootFolder
				)
			)
		);

		$this->assertNull($services->fileReadScope);
	}//end testTheOptionalServicesDefaultToNull()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
