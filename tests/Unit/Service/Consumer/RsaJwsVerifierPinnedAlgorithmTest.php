<?php

/**
 * The pinned RSA algorithm decides, not the token's header.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Consumer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Consumer;

use OCA\OpenRegister\Service\Consumer\JwsKey;
use OCA\OpenRegister\Service\Consumer\RsaJwsVerifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An RS256-signed token verifies under an RS256 pin and under no other RS or PS pin.
 */
#[CoversClass(\OCA\OpenRegister\Service\Consumer\RsaJwsVerifier::class)]
#[UsesClass(\OCA\OpenRegister\Service\Consumer\JwsKey::class)]
final class RsaJwsVerifierPinnedAlgorithmTest extends TestCase {

	/**
	 * The public key PEM.
	 *
	 * @var string
	 */
	private static string $publicPem = '';

	/**
	 * A compact JWS signed RS256 with the matching private key.
	 *
	 * @var string
	 */
	private static string $rs256Token = '';

	/**
	 * Generate one key pair and one RS256 token for the class.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		$key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		self::assertNotFalse($key);
		self::$publicPem = (string)openssl_pkey_get_details($key)['key'];

		$encode = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
		$input = $encode('{"alg":"RS256","typ":"JWT"}') . '.' . $encode('{"iss":"zaaksysteem"}');
		openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256);
		self::$rs256Token = $input . '.' . $encode($signature);
	}//end setUpBeforeClass()

	/**
	 * The token verifies under its own pin, with the PEM or its base64 form.
	 *
	 * @return void
	 */
	public function testTheTokenVerifiesUnderItsOwnPin(): void {
		$verifier = new RsaJwsVerifier();

		$this->assertTrue($verifier->verify(token: self::$rs256Token, key: new JwsKey(algorithm: 'RS256', material: self::$publicPem)));
		$this->assertTrue($verifier->verify(token: self::$rs256Token, key: new JwsKey(algorithm: 'RS256', material: base64_encode(self::$publicPem))));
	}//end testTheTokenVerifiesUnderItsOwnPin()

	/**
	 * Every other RSA pin refuses the token, whatever its header says.
	 *
	 * @return void
	 */
	public function testEveryOtherRsaPinRefusesTheToken(): void {
		$verifier = new RsaJwsVerifier();

		foreach (['RS384', 'RS512', 'PS256', 'PS384', 'PS512'] as $pin) {
			$this->assertFalse(
				$verifier->verify(token: self::$rs256Token, key: new JwsKey(algorithm: $pin, material: self::$publicPem)),
				$pin . ' accepted an RS256 signature.'
			);
		}
	}//end testEveryOtherRsaPinRefusesTheToken()

	/**
	 * A non-RSA pin loads no algorithm and refuses.
	 *
	 * @return void
	 */
	public function testANonRsaPinRefuses(): void {
		$this->assertFalse((new RsaJwsVerifier())->verify(token: self::$rs256Token, key: new JwsKey(algorithm: 'HS256', material: self::$publicPem)));
	}//end testANonRsaPinRefuses()
}//end class
