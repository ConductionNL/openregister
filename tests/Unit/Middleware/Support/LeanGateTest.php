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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\LeanGate
 * @uses \OCA\OpenRegister\Middleware\Support\LeanRoute
 */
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
	): bool {
		return (new LeanGate())->serves(
			route: new LeanRoute(action: $action, urlParams: []),
			state: [
				'authorization'     => $authorization,
				'enabled'           => $enabled,
				'createEnabled'     => $createEnabled,
				'instanceAvailable' => $available,
				'listenersMatch'    => $listenersMatch,
			],
		);
	}//end decide()
}//end class
