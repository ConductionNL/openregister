<?php

/**
 * Tail tests for ActingHumanGuard: a token call with no session user.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-machine-write-names-its-acting-human-when-the-instance-or-schema-requires-it-req-sat-006
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use DateTime;
use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Db\DelegationGrantMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\NamedIdentifier;
use OCA\OpenRegister\Service\Audit\TokenContext;
use OCA\OpenRegister\Kernel\Contracts\Value\TokenIdentity;
use OCA\OpenRegister\Service\Audit\TokenResolver;
use OCA\OpenRegister\Service\Authorization\ActingHumanContext;
use OCA\OpenRegister\Service\Authorization\ActingHumanCallerServices;
use OCA\OpenRegister\Service\Authorization\ActingHumanDelegationServices;
use OCA\OpenRegister\Service\Authorization\ActingHumanGuard;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;
use OCA\OpenRegister\Service\Delegation\DelegationResolver;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * With no session user, the token's owner is the principal a grant is looked up for.
 */
#[CoversClass(\OCA\OpenRegister\Service\Authorization\ActingHumanGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\DelegationGrant::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\NamedIdentifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\TokenContext::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\TokenIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\ActingHumanContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Delegation\DelegationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Delegation\DelegationResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Delegation\DelegationVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\ActingHumanCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\ActingHumanDelegationServices::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ActingHumanGuardTailTest extends TestCase {

	/**
	 * The grant is asked for the token owner, and the delegated write is recorded.
	 *
	 * @return void
	 */
	public function testATokenCallWithoutAUserActsAsTheTokenOwner(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($key === ActingHumanGuard::SETTING ? 'on' : $default)
		);
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => ($name === ActingHumanGuard::HEADER ? 'm.jansen' : ''));
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$resolver = $this->createMock(TokenResolver::class);
		$resolver->method('resolve')->willReturn(null);
		$tokens = new TokenContext(resolver: $resolver);
		$tokens->claim(
			identity: new TokenIdentity(
				mechanism: 'api-key',
				token: new NamedIdentifier(id: 'tok-1', name: 'scan'),
				owner: new NamedIdentifier(id: 'koppeling', name: 'Koppeling'),
				consumer: new NamedIdentifier(id: 'consumer-uuid', name: 'zaaksysteem-koppeling')
			)
		);
		$grant = new DelegationGrant();
		$grant->setPrincipal('koppeling');
		$grant->setActingAs('m.jansen');
		$grant->setStatus(DelegationGrant::STATUS_GRANTED);
		$grant->setGrantedBy('m.jansen');
		$grant->setExpiresAt(new \DateTime('2099-01-01'));
		$grant->setScope([]);
		$store = $this->createMock(DelegationGrantMapperInterface::class);
		$store->expects($this->once())->method('findFor')->with('koppeling', 'm.jansen')->willReturn([$grant]);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-11-25 12:00:00'));
		$context = new ActingHumanContext();
		$schema = new Schema();
		$schema->setId(7);

		$guard = new ActingHumanGuard(
			appConfig: $appConfig,
			caller: new ActingHumanCallerServices(
				request: $request,
				session: $session,
				tokens: $tokens,
				accounts: $this->createMock(MachineCredentialService::class)
			),
			delegation: new ActingHumanDelegationServices(
				resolver: new DelegationResolver(grants: $store, logger: $this->createMock(LoggerInterface::class)),
				context: $context,
				time: $time
			)
		);
		$guard->assertMayWrite(schema: $schema);

		$this->assertSame(['actingUser' => 'm.jansen', 'actorVia' => 'consumer-uuid'], $context->toArray());
	}//end testATokenCallWithoutAUserActsAsTheTokenOwner()
}//end class
