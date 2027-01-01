<?php

/**
 * LeanGateTest: when the lean entry point serves and when it falls back (ADR-015 rule 5).
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\Support\LeanGate;
use OCA\OpenRegister\Middleware\Support\LeanRoute;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\LeanGate::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\Support\LeanRoute::class)]
class LeanGateTest extends TestCase {

	private const JWT = 'Bearer aaa.bbb.ccc';

	/**
	 * Credentials and whether they count as a consumer JWT.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function credentials(): array {
		return [
			'jwt'          => [self::JWT, true],
			'none'         => ['', false],
			'basic'        => ['Basic YWRtaW46YWRtaW4=', false],
			'opaque token' => ['Bearer abcdef', false],
			'lowercase'    => ['bearer aaa.bbb.ccc', false],
		];
	}//end credentials()

	/**
	 * Only a three-part Bearer token is a consumer JWT.
	 *
	 * @param string $header The Authorization header.
	 * @param bool   $isJwt  The expected answer.
	 *
	 * @return void
	 */
	#[DataProvider('credentials')]
	public function testOnlyBearerJwtQualifies(string $header, bool $isJwt): void {
		$this->assertSame($isJwt, LeanGate::isBearerJwt(authorization: $header));
	}//end testOnlyBearerJwtQualifies()

	/**
	 * A read is served with the flag on, the instance available and a JWT.
	 *
	 * @return void
	 */
	public function testReadServedWhenEnabled(): void {
		$this->assertTrue($this->decide(action: 'index'));
		$this->assertTrue($this->decide(action: 'show'));
	}//end testReadServedWhenEnabled()

	/**
	 * Flag off, maintenance or upgrade, or another credential: fall back.
	 *
	 * @return void
	 */
	public function testReadFallsBack(): void {
		$this->assertFalse($this->decide(action: 'index', enabled: false));
		$this->assertFalse($this->decide(action: 'index', available: false));
		$this->assertFalse($this->decide(action: 'index', authorization: 'Basic YWRtaW46YWRtaW4='));
	}//end testReadFallsBack()

	/**
	 * A read on the normal v1 path needs lean_api_default on top of lean_api_enabled; the v2 path does not.
	 *
	 * @return void
	 */
	public function testDefaultPathNeedsItsOwnFlag(): void {
		$this->assertFalse($this->decide(action: 'index', defaultPath: true));
		$this->assertTrue($this->decide(action: 'index', defaultPath: true, defaultEnabled: true));
		$this->assertTrue($this->decide(action: 'show', defaultPath: true, defaultEnabled: true));
		$this->assertFalse($this->decide(action: 'index', enabled: false, defaultPath: true, defaultEnabled: true));
		$this->assertTrue($this->decide(action: 'index', defaultEnabled: false));
		$this->assertSame(
			'lean_api_default off',
			(new LeanGate())->reason(
				route: new LeanRoute(action: 'index', urlParams: []),
				state: ['authorization' => self::JWT, 'enabled' => true, 'instanceAvailable' => true, 'defaultPath' => true]
			)
		);
	}//end testDefaultPathNeedsItsOwnFlag()

	/**
	 * A create needs its own flag and matching write listeners.
	 *
	 * @return void
	 */
	public function testCreateNeedsFlagAndListenerManifest(): void {
		$this->assertTrue($this->decide(action: 'create', createEnabled: true, listenersMatch: true));
		$this->assertFalse($this->decide(action: 'create', createEnabled: false, listenersMatch: true));
		$this->assertFalse($this->decide(action: 'create', createEnabled: true, listenersMatch: false));
		$this->assertFalse($this->decide(action: 'create', enabled: false, createEnabled: true, listenersMatch: true));
	}//end testCreateNeedsFlagAndListenerManifest()

	/**
	 * The reason names the first check that fails, in a fixed order, and is null when the lean path serves.
	 *
	 * @return void
	 */
	public function testReasonNamesTheFirstFailedCheck(): void {
		$gate  = new LeanGate();
		$state = ['authorization' => self::JWT, 'enabled' => true, 'instanceAvailable' => true];
		$read  = new LeanRoute(action: 'index', urlParams: []);
		$write = new LeanRoute(action: 'create', urlParams: []);

		$this->assertNull($gate->reason(route: $read, state: $state));
		$this->assertSame('lean_api_enabled off', $gate->reason(route: $read, state: ['enabled' => false] + $state));
		$this->assertSame('instance unavailable', $gate->reason(route: $read, state: ['instanceAvailable' => false] + $state));
		$this->assertSame('no consumer JWT', $gate->reason(route: $read, state: ['authorization' => ''] + $state));
		$this->assertSame('lean_api_create off', $gate->reason(route: $write, state: $state));
		$this->assertSame('listener manifest', $gate->reason(route: $write, state: ['createEnabled' => true] + $state));
		$this->assertNull($gate->reason(route: $write, state: ['createEnabled' => true, 'listenersMatch' => true] + $state));
		$this->assertSame('lean_api_enabled off', $gate->reason(route: $write, state: ['enabled' => false]));
	}//end testReasonNamesTheFirstFailedCheck()

	/**
	 * firstFailed keeps the order of the checks.
	 *
	 * @return void
	 */
	public function testFirstFailedKeepsOrder(): void {
		$this->assertNull(LeanGate::firstFailed(checks: []));
		$this->assertNull(LeanGate::firstFailed(checks: ['a' => true, 'b' => true]));
		$this->assertSame('b', LeanGate::firstFailed(checks: ['a' => true, 'b' => false, 'c' => false]));
	}//end testFirstFailedKeepsOrder()

	/**
	 * The header line is one line of printable ASCII, capped, never empty.
	 *
	 * @return void
	 */
	public function testReasonHeaderIsOneSafeLine(): void {
		$this->assertSame('X-OpenRegister-Lean-Reason: listener manifest', LeanGate::reasonHeader(reason: 'listener manifest'));
		$this->assertSame('X-OpenRegister-Lean-Reason: a b', LeanGate::reasonHeader(reason: "a\r\nb"));
		$this->assertSame('X-OpenRegister-Lean-Reason: other', LeanGate::reasonHeader(reason: ''));
		$this->assertSame(strlen('X-OpenRegister-Lean-Reason: ') + 100, strlen(LeanGate::reasonHeader(reason: str_repeat('x', 300))));
	}//end testReasonHeaderIsOneSafeLine()

	/**
	 * Run the gate.
	 *
	 * @param string $action         The route action.
	 * @param string $authorization  The Authorization header.
	 * @param bool   $enabled        The main flag.
	 * @param bool   $createEnabled  The create flag.
	 * @param bool   $available      The instance state.
	 * @param bool   $listenersMatch The manifest comparison.
	 *
	 * @return bool The decision.
	 */
	private function decide(
		string $action,
		string $authorization=self::JWT,
		bool $enabled=true,
		bool $createEnabled=false,
		bool $available=true,
		bool $listenersMatch=false,
		bool $defaultPath=false,
		bool $defaultEnabled=false,
	): bool {
		return (new LeanGate())->serves(
			route: new LeanRoute(action: $action, urlParams: []),
			state: [
				'authorization'     => $authorization,
				'enabled'           => $enabled,
				'createEnabled'     => $createEnabled,
				'instanceAvailable' => $available,
				'listenersMatch'    => $listenersMatch,
				'defaultPath'       => $defaultPath,
				'defaultEnabled'    => $defaultEnabled,
			],
		);
	}//end decide()
	/**
	 * Where the Authorization header is found: $_SERVER first, then the SAPI's request headers (mod_php,
	 * where a rule that ends rewriting skips the copy Nextcloud's .htaccess makes).
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, string>, 2: string}>
	 */
	public static function authorizationSources(): array {
		return [
			'server'            => [['HTTP_AUTHORIZATION' => self::JWT], [], self::JWT],
			'redirect'          => [['REDIRECT_HTTP_AUTHORIZATION' => self::JWT], [], self::JWT],
			'apache only'       => [[], ['Authorization' => self::JWT], self::JWT],
			'apache lower case' => [[], ['authorization' => self::JWT], self::JWT],
			'server wins'       => [['HTTP_AUTHORIZATION' => 'Basic eA=='], ['Authorization' => self::JWT], 'Basic eA=='],
			'empty server'      => [['HTTP_AUTHORIZATION' => ''], ['Authorization' => self::JWT], self::JWT],
			'none'              => [[], ['Accept' => 'application/json'], ''],
		];
	}//end authorizationSources()

	/**
	 * A consumer JWT is found wherever the web server put it, so the lean path does not answer as anonymous.
	 *
	 * @param array<string, mixed>  $server   The $_SERVER values.
	 * @param array<string, string> $headers  The SAPI request headers.
	 * @param string                $expected The header found.
	 *
	 * @return void
	 */
	#[DataProvider('authorizationSources')]
	public function testAuthorizationIsFoundWhereverTheServerPutIt(array $server, array $headers, string $expected): void {
		$this->assertSame($expected, LeanGate::authorization(server: $server, headers: $headers));
	}//end testAuthorizationIsFoundWhereverTheServerPutIt()
}//end class
