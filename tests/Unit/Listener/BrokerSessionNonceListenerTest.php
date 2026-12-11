<?php

/**
 * Unit tests for BrokerSessionNonceListener (#2718).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\BrokerSessionNonceListener;
use OCA\OpenRegister\Service\Credential\BrokerSessionNonce;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;

final class BrokerSessionNonceListenerTest extends TestCase {

	private function nonces(): BrokerSessionNonce {
		$config = $this->createMock(\OCP\IConfig::class);
		$config->method('getSystemValueString')->willReturn('instance-secret');
		$session = $this->createMock(\OCP\ISession::class);
		$session->method('getId')->willReturn('sess-1');
		$user = $this->createMock(\OCP\IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(\OCP\IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		return new BrokerSessionNonce(config: $config, session: $session, userSession: $userSession, appConfig: $this->createMock(\OCP\IAppConfig::class));
	}

	public function testProvidesTheRenderingAppsNonce(): void {
		$nonces = $this->nonces();
		$state = $this->createMock(IInitialState::class);
		$state->expects($this->once())->method('provideInitialState')->with('broker-session', ['appId' => 'dossiq', 'nonce' => $nonces->mint(appId: 'dossiq')]);

		$listener = new BrokerSessionNonceListener(nonce: $nonces, initialState: $state);
		$listener->handle(new BeforeTemplateRenderedEvent(true, new TemplateResponse('dossiq', 'main')));
	}

	public function testNothingForAGuestPageOrAnotherEvent(): void {
		$nonces = $this->nonces();
		$state = $this->createMock(IInitialState::class);
		$state->expects($this->never())->method('provideInitialState');

		$listener = new BrokerSessionNonceListener(nonce: $nonces, initialState: $state);
		$listener->handle(new BeforeTemplateRenderedEvent(false, new TemplateResponse('dossiq', 'main')));
		$listener->handle(new Event());
	}
}
