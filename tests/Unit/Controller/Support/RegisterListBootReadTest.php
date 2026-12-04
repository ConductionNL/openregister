<?php

/**
 * RegisterListBootRead: the Registers page carries the register list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\RegistersController;
use OCA\OpenRegister\Controller\Support\RegisterListBootRead;
use OCP\AppFramework\Services\IInitialState;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @spec openspec/specs/frontend-app-bootstrap/spec.md#requirement-a-list-page-renders-from-the-list-its-page-carries
 */
class RegisterListBootReadTest extends TestCase {
	private IInitialState&MockObject $initialState;
	private IUserSession&MockObject $userSession;
	private ContainerInterface&MockObject $container;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->initialState = $this->createMock(IInitialState::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	private function bootRead(): RegisterListBootRead {
		return new RegisterListBootRead($this->initialState, $this->userSession, $this->container, $this->logger);
	}

	public function testCarriesWhatTheListEndpointAnswersWithTheStoresExtend(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$answer = ['results' => [['id' => 1, 'title' => 'Publications', 'stats' => ['objects' => ['total' => 3]]]]];
		$controller = $this->createMock(RegistersController::class);
		$controller->expects($this->once())
			->method('listAnswer')
			->with(['_extend' => ['schemas', '@self.stats']])
			->willReturn($answer);
		$this->container->method('get')->with(RegistersController::class)->willReturn($controller);

		$this->initialState->expects($this->once())
			->method('provideInitialState')
			->with('registers_list', $answer);

		$this->bootRead()->provide();
	}

	public function testAGuestGetsNothingAndNoControllerIsBuilt(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->container->expects($this->never())->method('get');
		$this->initialState->expects($this->never())->method('provideInitialState');

		$this->bootRead()->provide();
	}

	public function testAFailedReadIsLeftOutAndLogged(): void {
		$this->userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$controller = $this->createMock(RegistersController::class);
		$controller->method('listAnswer')->willThrowException(new RuntimeException('database gone'));
		$this->container->method('get')->willReturn($controller);

		$this->initialState->expects($this->never())->method('provideInitialState');
		$this->logger->expects($this->once())->method('warning');

		$this->bootRead()->provide();
	}
}
