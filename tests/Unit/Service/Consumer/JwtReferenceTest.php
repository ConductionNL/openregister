<?php

/**
 * Unit tests for JwtReference.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OCA\OpenRegister\Service\Consumer\ConsumerAuthorization;
use OCA\OpenRegister\Service\Consumer\ConsumerIdentity;
use OCA\OpenRegister\Service\Consumer\JwtReference;
use OCA\OpenRegister\Service\Consumer\ResolvedConsumer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A JWT use is recorded under its own `jti`, else under the issuer's uuid.
 */
#[CoversClass(JwtReference::class)]
#[UsesClass(ResolvedConsumer::class)]
#[UsesClass(ConsumerIdentity::class)]
#[UsesClass(ConsumerAuthorization::class)]
class JwtReferenceTest extends TestCase {

	/**
	 * A consumer with the given uuid.
	 *
	 * @param string|null $uuid The consumer's uuid.
	 *
	 * @return ResolvedConsumer The consumer.
	 */
	private function issuer(?string $uuid): ResolvedConsumer {
		return new ResolvedConsumer(
			identity: new ConsumerIdentity(source: 'openregister', uuid: $uuid, name: 'portal'),
			authorization: new ConsumerAuthorization(userId: 'api-user', authorizationType: 'jwt', configuration: [])
		);
	}//end issuer()

	/**
	 * A non-empty string jti is the reference.
	 *
	 * @return void
	 */
	public function testTheTokensOwnIdIsTheReference(): void {
		$this->assertSame('jti-1', (new JwtReference())->of(payload: ['jti' => 'jti-1'], issuer: $this->issuer(uuid: 'consumer-1')));
	}//end testTheTokensOwnIdIsTheReference()

	/**
	 * A missing, empty or non-string jti falls back to the issuer's uuid.
	 *
	 * @return void
	 */
	public function testWithoutAUsableIdTheIssuersUuidIsTheReference(): void {
		$issuer = $this->issuer(uuid: 'consumer-1');

		$this->assertSame('consumer-1', (new JwtReference())->of(payload: [], issuer: $issuer));
		$this->assertSame('consumer-1', (new JwtReference())->of(payload: ['jti' => ''], issuer: $issuer));
		$this->assertSame('consumer-1', (new JwtReference())->of(payload: ['jti' => 42], issuer: $issuer));
		$this->assertNull((new JwtReference())->of(payload: [], issuer: $this->issuer(uuid: null)));
	}//end testWithoutAUsableIdTheIssuersUuidIsTheReference()
}//end class
