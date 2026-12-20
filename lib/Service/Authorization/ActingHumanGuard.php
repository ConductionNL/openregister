<?php

/**
 * OpenRegister ActingHumanGuard
 *
 * A machine write names the human it acts for, when the instance or the schema requires it (REQ-SAT-006).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ActingHumanRefusedException;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IAppConfig;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;

/**
 * The one check the object write path asks before a create, update or delete.
 *
 * Off unless the instance setting `api.requireActingHuman` is on, or the schema
 * declares `x-openregister-acting-human: required`. When it applies, a write by
 * a machine caller (a token, a Consumer, a service account, or a request with
 * no signed-in user) must name a human in `X-OpenRegister-Acting-User`, and the
 * caller must hold a live delegation from that human, as DelegationResolver
 * judges it. A verified pair is handed to {@see ActingHumanContext} so the
 * audit row of the write records it.
 *
 * Never affected: a signed-in person acting in their own name (a browser
 * session is the acting human), and reads, which do not call this. A system
 * operation (install, repair, seed import) runs without a request to carry the
 * header and writes under its own audit cause, so it is not a call this guard
 * judges.
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */
class ActingHumanGuard implements ActingHumanGuardInterface {

	/**
	 * The instance setting that turns the guard on for every schema.
	 *
	 * @var string
	 */
	public const SETTING = 'api.requireActingHuman';

	/**
	 * The schema annotation that turns the guard on for one schema.
	 *
	 * @var string
	 */
	public const ANNOTATION = 'x-openregister-acting-human';

	/**
	 * The request header that names the acting human.
	 *
	 * @var string
	 */
	public const HEADER = 'X-OpenRegister-Acting-User';

	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                    $appConfig  Holds the instance setting.
	 * @param ActingHumanCallerServices     $caller     The request, its principal, its token and service-account check.
	 * @param ActingHumanDelegationServices $delegation The delegation resolver, the moment, and the audit context.
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ActingHumanCallerServices $caller,
		private readonly ActingHumanDelegationServices $delegation,
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;

	}//end __construct()

	/**
	 * Refuse a machine write that names no human it may act for.
	 *
	 * @param Schema|null $schema The schema written to, read for its annotation.
	 *
	 * @return void
	 *
	 * @throws ActingHumanRefusedException When the write must name a human and does not, or may not act for them.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	#[\Override]
	public function assertMayWrite(?Schema $schema): void {
		if ($this->isRequired(schema: $schema) === false) {
			return;
		}

		$caller = $this->machineCaller();
		if ($caller === null) {
			return;
		}

		$named = trim($this->caller->request->getHeader(self::HEADER));
		if ($named === '') {
			throw ActingHumanRefusedException::required();
		}

		$this->assertDelegated(caller: $caller, named: $named);
	}//end assertMayWrite()

	/**
	 * Refuse when the machine caller holds no live delegation from the named human, and record a verified pair.
	 *
	 * @param array{principal: string, via: string} $caller The machine caller and the credential it came through.
	 * @param string                                 $named  The human the request names.
	 *
	 * @return void
	 *
	 * @throws ActingHumanRefusedException When the caller may not act for the named human.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function assertDelegated(array $caller, string $named): void {
		$verdict = $this->delegation->resolver->resolve(
			request: new DelegationRequest(
				principal: $caller['principal'],
				actingAs: $named,
				scope: [],
				now: $this->delegation->time->getDateTime()
			)
		);
		if ($verdict->permitted === false) {
			throw ActingHumanRefusedException::notDelegated(actingUser: $named);
		}

		$this->delegation->context->record(actingUser: $named, actorVia: $caller['via'], grant: $verdict->grant?->getUuid());
	}//end assertDelegated()

	/**
	 * Whether the instance or the schema requires an acting human.
	 *
	 * @param Schema|null $schema The schema written to.
	 *
	 * @return bool True when the setting is on or the schema declares it required.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	public function isRequired(?Schema $schema): bool {
		if ($this->settingRequires() === true) {
			return true;
		}

		return $schema !== null && $this->schemaRequires(schema: $schema) === true;
	}//end isRequired()

	/**
	 * Whether the instance setting turns the guard on for every schema.
	 *
	 * @return bool True when the setting reads as on.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function settingRequires(): bool {
		$setting = strtolower(trim($this->appConfig->getValueString('openregister', self::SETTING, 'off')));

		return in_array($setting, ['on', 'true', '1', 'yes'], true) === true;
	}//end settingRequires()

	/**
	 * Whether the schema declares an acting human required.
	 *
	 * @param Schema $schema The schema written to.
	 *
	 * @return bool True when the annotation is `true` or `required`.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function schemaRequires(Schema $schema): bool {
		$declared = ($schema->getConfiguration() ?? [])[self::ANNOTATION] ?? null;
		if ($declared === true) {
			return true;
		}

		return is_string($declared) === true && strtolower(trim($declared)) === 'required';
	}//end schemaRequires()

	/**
	 * The machine principal behind this write and the credential it came through, or null for a person.
	 *
	 * @return array{principal: string, via: string}|null The caller, or null when a person or a system operation writes.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function machineCaller(): ?array {
		if (($this->systemScope ?? new SystemOperationContext())->isActive() === true) {
			return null;
		}

		$uid   = $this->sessionUid();
		$token = $this->caller->tokens->callingToken();
		if ($token !== null) {
			return $this->tokenCaller(uid: $uid, token: $token);
		}

		return $this->sessionCaller(uid: $uid);
	}//end machineCaller()

	/**
	 * The caller behind a write without a token: none signed in is the system, a service account is itself.
	 *
	 * @param string $uid The signed-in user, or '' when none.
	 *
	 * @return array{principal: string, via: string}|null The caller, or null when a person writes.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function sessionCaller(string $uid): ?array {
		if ($uid === '') {
			return ['principal' => '', 'via' => 'system'];
		}

		if ($this->caller->accounts->isServiceAccount(uid: $uid) === true) {
			return ['principal' => $uid, 'via' => $uid];
		}

		return null;
	}//end sessionCaller()

	/**
	 * The uid of the signed-in user, or '' when no one is signed in.
	 *
	 * @return string The uid, or ''.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function sessionUid(): string {
		return (string)($this->caller->session->getUser()?->getUID() ?? '');
	}//end sessionUid()

	/**
	 * The caller behind a token: the signed-in user, else the token's owner, and the consumer it came through.
	 *
	 * @param string               $uid   The signed-in user, or '' when none.
	 * @param array<string, mixed> $token The calling token.
	 *
	 * @return array{principal: string, via: string} The caller.
	 *
	 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
	 */
	private function tokenCaller(string $uid, array $token): array {
		$principal = $uid;
		if ($principal === '') {
			$principal = (string)($token['ownerUid'] ?? '');
		}

		return [
			'principal' => $principal,
			'via' => (string)($token['consumerUuid'] ?? $token['reference'] ?? $token['consumerName'] ?? ''),
		];
	}//end tokenCaller()
}//end class
