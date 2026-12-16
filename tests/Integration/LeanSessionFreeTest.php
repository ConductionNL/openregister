<?php

/**
 * LeanSessionFreeTest: the lean entry point never starts or writes a PHP session (ADR-015 Rule 2b).
 *
 * Counts the session keys in Redis before and after a burst of lean list, show and create requests and
 * expects no change; every answer must come from the minimal boot and set no cookie. Skipped unless
 * OPENREGISTER_LEAN_COMPARE=1 and OPENREGISTER_LEAN_REDIS (host:port of the Redis that PHP keeps its
 * sessions in, session.save_handler=redis) are set; the other variables are LeanEntryComparisonTest's.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Integration
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use PHPUnit\Framework\TestCase;

class LeanSessionFreeTest extends TestCase {

	/**
	 * The key prefix of phpredis' session handler.
	 */
	private const SESSION_PATTERN = 'PHPREDIS_SESSION:*';

	/**
	 * Skip without a live instance and its session Redis.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (getenv('OPENREGISTER_LEAN_COMPARE') !== '1' || (string)getenv('OPENREGISTER_LEAN_REDIS') === '') {
			$this->markTestSkipped('Set OPENREGISTER_LEAN_COMPARE=1, OPENREGISTER_LEAN_REDIS and the instance variables.');
		}

		if (class_exists(\Redis::class) === false) {
			$this->markTestSkipped('The redis extension is not loaded.');
		}
	}//end setUp()

	/**
	 * A burst of lean requests leaves the number of sessions in Redis unchanged.
	 *
	 * @return void
	 */
	public function testABurstOfLeanRequestsStartsNoSession(): void {
		$before = $this->sessionKeys();
		$first  = null;
		for ($i = 0; $i < 20; $i++) {
			$list    = $this->send(method: 'GET', tail: $this->collection() . '?_limit=2');
			$first ??= (json_decode($list['body'], true)['results'][0]['id'] ?? null);
			$this->assertLean(response: $list);
		}

		$this->assertIsString($first, 'the schema needs at least one object');
		for ($i = 0; $i < 10; $i++) {
			$this->assertLean(response: $this->send(method: 'GET', tail: $this->collection() . '/' . $first));
			$this->assertLean(response: $this->send(method: 'GET', tail: $this->collection() . '?_search=item'));
		}

		if (getenv('OPENREGISTER_LEAN_CREATE') === '1') {
			for ($i = 0; $i < 5; $i++) {
				$body = (string)json_encode(['name' => 'session-free ' . $i, 'n' => $i]);
				$this->assertLean(response: $this->send(method: 'POST', tail: $this->collection(), body: $body));
			}
		}

		$this->assertSame($before, $this->sessionKeys(), 'a lean request started or wrote a PHP session');
	}//end testABurstOfLeanRequestsStartsNoSession()

	/**
	 * The minimal boot answered, successfully, without a cookie.
	 *
	 * @param array{status: int, headers: array<string, string>, body: string} $response The response.
	 *
	 * @return void
	 */
	private function assertLean(array $response): void {
		$this->assertLessThan(300, $response['status'], $response['body']);
		$this->assertSame('lean-minimal', ($response['headers']['x-openregister-entry'] ?? null));
		$this->assertArrayNotHasKey('set-cookie', $response['headers']);
	}//end assertLean()

	/**
	 * The session keys in Redis now.
	 *
	 * @return list<string> Sorted keys.
	 */
	private function sessionKeys(): array {
		[$host, $port] = array_pad(explode(':', (string)getenv('OPENREGISTER_LEAN_REDIS'), 2), 2, '6379');
		$redis         = new \Redis();
		$redis->connect($host, (int)$port);
		$keys = $redis->keys(self::SESSION_PATTERN);
		$keys = is_array($keys) === true ? $keys : [];
		sort($keys);
		return $keys;
	}//end sessionKeys()

	/**
	 * Send one request to the lean entry point with a valid consumer JWT.
	 *
	 * @param string      $method The HTTP method.
	 * @param string      $tail   The path below /api/v2/objects.
	 * @param string|null $body   A JSON body.
	 *
	 * @return array{status: int, headers: array<string, string>, body: string} The response.
	 */
	private function send(string $method, string $tail, ?string $body=null): array {
		$headers = ['Accept: application/json', 'Authorization: Bearer ' . $this->jwt()];
		if ($body !== null) {
			$headers[] = 'Content-Type: application/json';
			// A JWT write passes Nextcloud's CSRF check only as an OCS request, on both entry points.
			$headers[] = 'OCS-APIRequest: true';
		}

		$received = [];
		$curl     = curl_init(rtrim((string)(getenv('OPENREGISTER_TEST_BASE_URL') ?: 'http://localhost:8080'), '/') . '/apps/openregister/api/v2/objects' . $tail);
		curl_setopt_array(
			$curl,
			[
				CURLOPT_CUSTOMREQUEST  => $method,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_HTTPHEADER     => $headers,
				CURLOPT_POSTFIELDS     => $body,
				CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$received): int {
					$parts = explode(':', $line, 2);
					if (count($parts) === 2) {
						$received[strtolower(trim($parts[0]))] = trim($parts[1]);
					}

					return strlen($line);
				},
			]
		);
		$response = (string)curl_exec($curl);

		return ['status' => (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'headers' => $received, 'body' => $response];
	}//end send()

	/**
	 * A fresh HS256 consumer JWT.
	 *
	 * @return string The token.
	 */
	private function jwt(): string {
		$encode  = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
		$header  = $encode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$claims  = ['iss' => (string)getenv('OPENREGISTER_LEAN_ISSUER'), 'iat' => time(), 'exp' => (time() + 300), 'jti' => bin2hex(random_bytes(8))];
		$payload = $encode((string)json_encode($claims));
		$secret  = (string)getenv('OPENREGISTER_LEAN_SECRET');
		return $header . '.' . $payload . '.' . $encode(hash_hmac('sha256', $header . '.' . $payload, $secret, true));
	}//end jwt()

	/**
	 * The register/schema path.
	 *
	 * @return string The path.
	 */
	private function collection(): string {
		return '/' . rawurlencode((string)getenv('OPENREGISTER_LEAN_REGISTER')) . '/' . rawurlencode((string)getenv('OPENREGISTER_LEAN_SCHEMA'));
	}//end collection()
}//end class
