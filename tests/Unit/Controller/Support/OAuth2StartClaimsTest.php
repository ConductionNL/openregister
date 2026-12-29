<?php

/**
 * Unit tests for OAuth2StartClaims.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-starting-a-connection-returns-an-authorization-url-bound-to-the-caller
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\OAuth2StartClaims;
use OCA\OpenRegister\Controller\Support\OAuth2StartRequest;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionRepositoryInterface;
use OCA\OpenRegister\Service\Credential\OAuth2EndpointsInterface;
use OCA\OpenRegister\Service\Credential\OAuth2InstanceHostInterface;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A connection start reads its claims from the request, and refuses a credential the caller cannot manage.
 */
#[CoversClass(OAuth2StartClaims::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\OAuth2StartRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class OAuth2StartClaimsTest extends TestCase {

	/**
	 * The credentials the caller may manage, by id.
	 *
	 * @var array<string, bool>
	 */
	private array $manageable = [];

	/**
	 * Claims over a request that answers from a fixed map.
	 *
	 * @param array<string, mixed> $values The request parameters.
	 *
	 * @return OAuth2StartClaims The claims reader.
	 */
	private function claims(array $values): OAuth2StartClaims {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $name, mixed $default = null): mixed => ($values[$name] ?? $default)
		);

		$connections = $this->createMock(OAuth2ConnectionRepositoryInterface::class);
		$connections->method('findManageable')->willReturnCallback(
			fn (string $credentialId, string $uid): ?ObjectEntity => (($this->manageable[$credentialId] ?? false) === true && $uid === 'alice') ? new ObjectEntity() : null
		);

		$endpoints = $this->createMock(OAuth2EndpointsInterface::class);
		$endpoints->method('callbackUrl')->willReturn('https://nc.example/callback');
		$endpoints->method('safeReturnUrl')->willReturnCallback(
			static fn (string $candidate): string => ($candidate === '/apps/x' ? $candidate : '/')
		);

		$host = $this->createMock(OAuth2InstanceHostInterface::class);
		$host->method('origin')->willReturnCallback(static fn (string $candidate): string => 'https://'.trim($candidate, '/'));

		return new OAuth2StartClaims(request: $request, connections: $connections, endpoints: $endpoints, instanceHost: $host);
	}//end claims()

	/**
	 * The claims carry the request's values, the provider's default scopes when none are asked,
	 * only well-formed app ids, the provider id as the default name, and the endpoints' URLs.
	 *
	 * @return void
	 */
	public function testTheClaimsCarryTheRequestNamedValues(): void {
		$claims = $this->claims(
			values: [
				'allowedApps' => ['pipelinq', ' dossiq ', 'Bad App!', ''],
				'clientId' => ' client-1 ',
				'credentialRef' => 'ref-9',
				'returnUrl' => '/apps/x',
			]
		)->claims(
			start: new OAuth2StartRequest(uid: 'alice', providerId: 'mastodon', scope: 'user'),
			provider: ['oauth2' => ['defaultScopes' => ['read', 7]]]
		);

		self::assertSame(
			[
				'sc' => ['read', '7'],
				'a' => ['pipelinq', 'dossiq'],
				'nm' => 'mastodon',
				'cl' => 'client-1',
				'cr' => 'ref-9',
				'cid' => '',
				'r' => '/apps/x',
				'cb' => 'https://nc.example/callback',
			],
			$claims
		);
	}//end testTheClaimsCarryTheRequestNamedValues()

	/**
	 * Requested scopes replace the defaults, and a manageable credential is carried for re-authorisation.
	 *
	 * @return void
	 */
	public function testRequestedScopesAndAManageableCredentialAreCarried(): void {
		$this->manageable = ['cred-1' => true];

		$claims = $this->claims(values: ['scopes' => ['write'], 'credentialId' => ' cred-1 ', 'name' => 'Mine', 'allowedApps' => 'x'])->claims(
			start: new OAuth2StartRequest(uid: 'alice', providerId: 'mastodon', scope: 'user'),
			provider: ['oauth2' => ['defaultScopes' => ['read']]]
		);

		self::assertSame(['write'], $claims['sc']);
		self::assertSame('cred-1', $claims['cid']);
		self::assertSame('Mine', $claims['nm']);
		self::assertSame([], $claims['a']);
	}//end testRequestedScopesAndAManageableCredentialAreCarried()

	/**
	 * A credential named for re-authorisation that the caller cannot manage refuses the start.
	 *
	 * @return void
	 */
	public function testACredentialTheCallerCannotManageIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);

		$this->claims(values: ['credentialId' => 'someone-elses'])->claims(
			start: new OAuth2StartRequest(uid: 'alice', providerId: 'mastodon', scope: 'user'),
			provider: []
		);
	}//end testACredentialTheCallerCannotManageIsRefused()

	/**
	 * A host is read only for a provider that takes its base URL from the account.
	 *
	 * @return void
	 */
	public function testAHostIsReadOnlyForAPerAccountProvider(): void {
		$claims = $this->claims(values: ['instanceBaseUrl' => 'social.example/']);

		self::assertNull($claims->host(provider: ['baseUrlFrom' => ' ']));
		self::assertSame('https://social.example', $claims->host(provider: ['baseUrlFrom' => 'instanceBaseUrl']));
	}//end testAHostIsReadOnlyForAPerAccountProvider()
}//end class
