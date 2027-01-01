<?php

/**
 * BrokerSessionNonceListener: hands the page's app its session broker nonce.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Service\Credential\BrokerSessionNonce;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * On every logged-in full-page render, provide the initial state
 * `openregister/broker-session` = `{appId, nonce}` for the app that renders
 * the page (#2718). The browser broker call sends the nonce back, so the app
 * id it names is the one the server booted, not one the caller asserts.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class BrokerSessionNonceListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param BrokerSessionNonce $nonce        Mints the nonce.
	 * @param IInitialState      $initialState OpenRegister's initial state.
	 */
	public function __construct(
		private readonly BrokerSessionNonce $nonce,
		private readonly IInitialState $initialState,
	) {
	}//end __construct()

	/**
	 * Provide the nonce for the rendering app.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof BeforeTemplateRenderedEvent === false || $event->isLoggedIn() === false) {
			return;
		}

		$appId = $event->getResponse()->getApp();
		$nonce = $this->nonce->mint(appId: $appId);
		if ($nonce === null) {
			return;
		}

		$this->initialState->provideInitialState('broker-session', ['appId' => $appId, 'nonce' => $nonce]);
	}//end handle()
}//end class
