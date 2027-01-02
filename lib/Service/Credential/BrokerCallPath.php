<?php

/**
 * BrokerCallPath — one constrained outbound call, through every guard of the credential broker.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerCaller;
use OCA\OpenRegister\Kernel\Contracts\Integrations\BrokerOutboundCall;

/**
 * Runs a brokered call: access, allowed app, provider, path and allow-rules, host lock,
 * then the dispatch. The guards run in this order and fail closed; the dispatch sits
 * below all of them, so a caller who is not admitted never makes the broker read a secret.
 *
 * The broker builds one per call, with the admission bound to the session user the
 * guards may see for that call (none inside a background call).
 *
 * @SuppressWarnings(PHPMD.StaticAccess) CredentialAdmission::scopeOf, a pure read of the credential's metadata.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class BrokerCallPath {

	/**
	 * Constructor.
	 *
	 * @param CredentialAdmission     $admission The access guard, bound to the session user of this call.
	 * @param CredentialProviderGuard $providers The allowed-app and provider guards.
	 * @param BrokerCallDispatch      $dispatch  Resolves the secret and makes the outbound call.
	 * @param BrokerCallGuard         $guard     The path, allow-rule and host-lock guards.
	 */
	public function __construct(
		private readonly CredentialAdmission $admission,
		private readonly CredentialProviderGuard $providers,
		private readonly BrokerCallDispatch $dispatch,
		private readonly BrokerCallGuard $guard,
	) {
	}//end __construct()

	/**
	 * Broker a single constrained outbound call.
	 *
	 * A null acting user is a system call; an empty one is kept as given.
	 *
	 * @param BrokerCaller       $caller The credential, the calling app and the acting user.
	 * @param BrokerOutboundCall $call   The method, path, extra headers and body of the outbound call.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream answer.
	 *
	 * @throws CredentialAccessDeniedException When a guard fails closed.
	 * @throws CredentialUpstreamException When the outbound call fails at the transport level.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function send(BrokerCaller $caller, BrokerOutboundCall $call): array {
		$run = $this->openRun(caller: $caller, call: $call);

		$this->admitCall(run: $run);
		$run->url = $this->lockedCallUrl(run: $run);

		return $this->dispatch->dispatchCall(run: $run);
	}//end send()

	/**
	 * The run of one brokered call: the credential's uuid, the calling app and acting user,
	 * and the outbound method, path, headers and body as the caller gave them.
	 *
	 * @param BrokerCaller       $caller The credential, the calling app and the acting user.
	 * @param BrokerOutboundCall $call   The method, path, extra headers and body of the outbound call.
	 *
	 * @return BrokerCallRun The run, before any guard has read it.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function openRun(BrokerCaller $caller, BrokerOutboundCall $call): BrokerCallRun {
		$run = new BrokerCallRun();
		$run->credentialId = $this->admission->credentialUuid(
			ask: new CredentialAdmissionRequest(credentialId: $caller->credentialId, actingUserId: $caller->actingUserId)
		);
		$run->appId        = $caller->appId;
		$run->method       = strtoupper($call->method);
		$run->matchPath    = $this->guard->normalisePath(path: $call->path);
		$run->path         = $call->path;
		$run->headers      = $call->headers;
		$run->body         = $call->body;
		$run->actingUserId = $caller->actingUserId;

		return $run;
	}//end openRun()

	/**
	 * Guards 1 to 3 of a brokered call: admit the caller to the credential, check the
	 * calling app is allowed, and resolve the provider; the run takes the credential's
	 * document, scope and provider.
	 *
	 * @param BrokerCallRun $run The call.
	 *
	 * @return void
	 *
	 * @throws CredentialAccessDeniedException When a guard fails closed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function admitCall(BrokerCallRun $run): void {
		// Guard 1 — access (per-object IDOR): scope-dispatched owner/membership check.
		// TRUST BOUNDARY (openregister#450): the call is HTTP-routed (credential#brokerRequest),
		// so it MUST NEVER let a caller assert an acting organisation — passing null keeps the
		// sessionless organisation-assertion admit path unreachable from a routed request,
		// exactly as the controller passes no actingUserId. A sessionless call against an
		// organisation credential is admitted only for an asserted actingUserId that is an
		// enabled member of the credential's organisation, and that value comes only from
		// trusted in-process code: both HTTP endpoints refuse a caller without a session.
		$credential = $this->admission->loadAdmittedCredential(
			ask: new CredentialAdmissionRequest(credentialId: $run->credentialId, actingUserId: $run->actingUserId, actingOrganisationId: null)
		);
		$run->data  = $credential->jsonSerialize();
		$run->scope = CredentialAdmission::scopeOf(data: $run->data);

		// Guard 2 — allowed app.
		$this->providers->assertAppAllowed(data: $run->data, appId: $run->appId, credentialId: $run->credentialId);

		// Guard 3 + 4 — provider resolution, allow-rules, host-lock.
		$run->provider = $this->providers->provider(data: $run->data, credentialId: $run->credentialId);
		$run->kind     = (new CredentialKind(provider: $run->provider))->kind;

		// A vault connection's secret is the vault's own login: it serves outside
		// credentials inside the broker and is never sent anywhere else.
		if ($run->kind === CredentialKind::OUTSIDE_VAULT) {
			$this->providers->deny(reason: 'an outside-vault connection is never proxied', credentialId: $run->credentialId);
		}
	}//end admitCall()

	/**
	 * Guard 4 of a brokered call: refuse an inject-only provider, match the allow-rules,
	 * and resolve the host-locked URL.
	 *
	 * @param BrokerCallRun $run The admitted call.
	 *
	 * @return string The resolved, host-locked URL.
	 *
	 * @throws CredentialAccessDeniedException When a guard fails closed.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function lockedCallUrl(BrokerCallRun $run): string {
		// An inject-only provider carries no baseUrl/allowRules and MUST NEVER be proxied
		// (an unbounded host is exactly what the constrained proxy exists to prevent). Its
		// secret is reachable only app-side via resolveInjectable(); fail closed here.
		if ((new CredentialKind(provider: $run->provider))->injectOnly === true) {
			$this->providers->deny(reason: 'inject-only provider cannot be proxied; use resolveInjectable', credentialId: $run->credentialId);
		}

		$this->guard->assertRuleAllowed(run: $run);

		return $this->guard->resolveAndLockUrl(run: $run);
	}//end lockedCallUrl()
}//end class
