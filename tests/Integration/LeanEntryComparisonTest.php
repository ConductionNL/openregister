<?php

/**
 * LeanEntryComparisonTest: the lean entry point answers exactly as the normal route (ADR-015 rule 4).
 *
 * Sends each served request shape to `/index.php/apps/openregister/api/v1/objects/...` and to
 * `/apps/openregister/api/v2/objects/...` with a fresh consumer JWT each, and compares status, headers and
 * body after removing what differs per request (date, cookies, request id, timings, the entry marker).
 *
 * Needs a running instance with the web-server rule of ADR-015, `lean_api_enabled` on, a JWT consumer and a
 * register/schema with objects. Skipped unless OPENREGISTER_LEAN_COMPARE=1. Environment:
 * OPENREGISTER_TEST_BASE_URL, OPENREGISTER_LEAN_ISSUER, OPENREGISTER_LEAN_SECRET (HS256),
 * OPENREGISTER_LEAN_REGISTER, OPENREGISTER_LEAN_SCHEMA. Creates also need `lean_api_create` on.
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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class LeanEntryComparisonTest extends TestCase {

	/**
	 * Headers that differ per request by nature.
	 */
	private const VOLATILE_HEADERS = ['date', 'set-cookie', 'x-request-id', 'x-openregister-entry', 'x-openregister-lean-reason', 'server-timing', 'content-length'];

	/**
	 * Object fields that differ between two creates by nature.
	 */
	private const VOLATILE_FIELDS = ['id', 'uuid', 'uri', 'created', 'updated', 'published', 'version', 'url', 'slug', 'urn'];

	/**
	 * Skip without a configured instance.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (getenv('OPENREGISTER_LEAN_COMPARE') !== '1') {
			$this->markTestSkipped('Set OPENREGISTER_LEAN_COMPARE=1 and the instance variables to compare the entry points.');
		}
	}//end setUp()

	/**
	 * List, search, paging and an unknown schema answer the same on both entry points.
	 *
	 * @return void
	 */
	public function testListAndSearchAnswerTheSame(): void {
		foreach (['', '?_limit=3', '?_limit=2&_page=2', '?_search=item', '?_order[n]=desc&_limit=4'] as $query) {
			$this->assertSameAnswer(method: 'GET', tail: $this->collection() . $query);
		}

		$this->assertSameAnswer(method: 'GET', tail: $this->register() . '/no-such-schema');
	}//end testListAndSearchAnswerTheSame()

	/**
	 * The consumer sees the same objects on every route, and the lean route really serves them.
	 *
	 * An entry point that loses the consumer's credential falls back to the normal stack as anonymous and
	 * answers a 200 with no results: same status and keys, wrong data. So the schema must hold objects the
	 * consumer can read, the counts and totals must match the unversioned and the v1 route, and the lean
	 * route must name itself in `X-OpenRegister-Entry`.
	 *
	 * @return void
	 */
	public function testConsumerSeesTheSameObjectsOnTheLeanPath(): void {
		$unversioned = $this->send(
			method: 'GET',
			url: $this->base() . '/index.php/apps/openregister/api/objects' . $this->collection() . '?_limit=5'
		);
		$v1          = $this->send(method: 'GET', url: $this->v1Url(tail: $this->collection() . '?_limit=5'));
		$v2          = $this->send(method: 'GET', url: $this->v2Url(tail: $this->collection() . '?_limit=5'));

		$expected = json_decode($v1['body'], true);
		$this->assertNotEmpty($expected['results'] ?? [], 'seed objects the consumer can read');
		foreach (['unversioned' => $unversioned, 'v2' => $v2] as $route => $answer) {
			$data = json_decode($answer['body'], true);
			$this->assertSame(count($expected['results']), count($data['results'] ?? []), $route . ': result count');
			$this->assertSame($expected['total'] ?? null, $data['total'] ?? null, $route . ': total');
		}

		$this->assertStringStartsWith('lean', $v2['headers']['x-openregister-entry'] ?? '', 'v2 is served by lean.php');
	}//end testConsumerSeesTheSameObjectsOnTheLeanPath()

	/**
	 * Show of an existing and of a missing object answers the same on both entry points.
	 *
	 * @return void
	 */
	public function testShowAnswersTheSame(): void {
		$list  = $this->send(method: 'GET', url: $this->v1Url(tail: $this->collection() . '?_limit=1'));
		$first = json_decode($list['body'], true)['results'][0]['id'] ?? null;
		$this->assertIsString($first, 'the schema needs at least one object');

		$this->assertSameAnswer(method: 'GET', tail: $this->collection() . '/' . $first);
		$this->assertSameAnswer(method: 'GET', tail: $this->collection() . '/00000000-0000-4000-8000-000000000000');
	}//end testShowAnswersTheSame()

	/**
	 * A bad token is refused the same way, and without a JWT the lean URL falls back to the same answer.
	 *
	 * @return void
	 */
	public function testRefusalsAndFallbackAnswerTheSame(): void {
		$bad = 'Bearer ' . $this->jwt(secret: str_repeat('x', 64));
		$this->assertSameAnswer(method: 'GET', tail: $this->collection(), authorization: $bad);
		$this->assertSameAnswer(method: 'GET', tail: $this->collection(), authorization: '');

		$fallback = $this->send(method: 'GET', url: $this->v2Url(tail: $this->collection()), authorization: '');
		$this->assertArrayNotHasKey('x-openregister-entry', $fallback['headers'], 'no JWT: the normal stack answers');
		$this->assertSame('no consumer JWT', $fallback['headers']['x-openregister-lean-reason'] ?? null, 'the fallback names why');
	}//end testRefusalsAndFallbackAnswerTheSame()

	/**
	 * A create answers the same apart from the new object's identity and times.
	 *
	 * @return void
	 */
	public function testCreateAnswersTheSame(): void {
		$body = (string)json_encode(['name' => 'lean comparison', 'n' => 42]);
		$v1   = $this->send(method: 'POST', url: $this->v1Url(tail: $this->collection()), body: $body);
		$v2   = $this->send(method: 'POST', url: $this->v2Url(tail: $this->collection()), body: $body);

		$this->assertSame($v1['status'], $v2['status']);
		$this->assertSame($this->stableHeaders(headers: $v1['headers']), $this->stableHeaders(headers: $v2['headers']));
		$this->assertSame(
			$this->withoutVolatileFields(data: json_decode($v1['body'], true)),
			$this->withoutVolatileFields(data: json_decode($v2['body'], true))
		);
	}//end testCreateAnswersTheSame()

	/**
	 * Send the same request to both entry points and compare.
	 *
	 * @param string      $method        The method.
	 * @param string      $tail          The path below `/objects`, with query.
	 * @param string|null $authorization The Authorization header; null for a fresh valid JWT per request.
	 *
	 * @return void
	 */
	private function assertSameAnswer(string $method, string $tail, ?string $authorization=null): void {
		$v1 = $this->send(method: $method, url: $this->v1Url(tail: $tail), authorization: $authorization);
		$v2 = $this->send(method: $method, url: $this->v2Url(tail: $tail), authorization: $authorization);

		$this->assertSame($v1['status'], $v2['status'], $tail);
		$this->assertSame($this->stableHeaders(headers: $v1['headers']), $this->stableHeaders(headers: $v2['headers']), $tail);
		$this->assertSame($this->stableBody(body: $v1['body']), $this->stableBody(body: $v2['body']), $tail);
	}//end assertSameAnswer()

	/**
	 * Send one request.
	 *
	 * @param string      $method        The method.
	 * @param string      $url           The URL.
	 * @param string|null $authorization The Authorization header; null for a fresh valid JWT.
	 * @param string|null $body          A JSON body.
	 *
	 * @return array{status: int, headers: array<string, string>, body: string}
	 */
	private function send(string $method, string $url, ?string $authorization=null, ?string $body=null): array {
		$authorization ??= 'Bearer ' . $this->jwt(secret: (string)getenv('OPENREGISTER_LEAN_SECRET'));
		$headers         = ['Accept: application/json'];
		if ($authorization !== '') {
			$headers[] = 'Authorization: ' . $authorization;
		}

		if ($body !== null) {
			$headers[] = 'Content-Type: application/json';
			// A JWT write passes Nextcloud's CSRF check only as an OCS request, on both entry points.
			$headers[] = 'OCS-APIRequest: true';
		}

		$received = [];
		$curl     = curl_init($url);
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
		$status   = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

		return ['status' => $status, 'headers' => $received, 'body' => $response];
	}//end send()

	/**
	 * The headers that must be equal.
	 *
	 * @param array<string, string> $headers The received headers.
	 *
	 * @return array<string, string>
	 */
	private function stableHeaders(array $headers): array {
		$stable = array_diff_key($headers, array_flip(self::VOLATILE_HEADERS));
		ksort($stable);
		return $stable;
	}//end stableHeaders()

	/**
	 * The body without per-request timings.
	 *
	 * @param string $body The body.
	 *
	 * @return mixed The decoded body without timings, or the raw body when it is not JSON.
	 */
	private function stableBody(string $body): mixed {
		$data = json_decode($body, true);
		if (is_array($data) === false) {
			return $body;
		}

		unset($data['@self']['metrics'], $data['syncWatermark']);
		return $data;
	}//end stableBody()

	/**
	 * A created object without its identity and times, at any depth.
	 *
	 * @param mixed $data The decoded body.
	 *
	 * @return mixed The body without volatile fields.
	 */
	private function withoutVolatileFields(mixed $data): mixed {
		if (is_array($data) === false) {
			return $data;
		}

		$kept = [];
		foreach ($data as $key => $value) {
			if (in_array($key, self::VOLATILE_FIELDS, true) === false) {
				$kept[$key] = $this->withoutVolatileFields(data: $value);
			}
		}

		return $kept;
	}//end withoutVolatileFields()

	/**
	 * A fresh HS256 consumer JWT.
	 *
	 * @param string $secret The HMAC secret.
	 *
	 * @return string The token.
	 */
	private function jwt(string $secret): string {
		$encode  = static fn (string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
		$header  = $encode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$payload = $encode(
			(string)json_encode(
				[
					'iss' => (string)getenv('OPENREGISTER_LEAN_ISSUER'),
					'iat' => time(),
					'exp' => (time() + 300),
					'jti' => bin2hex(random_bytes(8)),
				]
			)
		);
		return $header . '.' . $payload . '.' . $encode(hash_hmac('sha256', $header . '.' . $payload, $secret, true));
	}//end jwt()

	/**
	 * The register path segment.
	 *
	 * @return string The `/{register}` part.
	 */
	private function register(): string {
		return '/' . rawurlencode((string)getenv('OPENREGISTER_LEAN_REGISTER'));
	}//end register()

	/**
	 * The collection path segment.
	 *
	 * @return string The `/{register}/{schema}` part.
	 */
	private function collection(): string {
		return $this->register() . '/' . rawurlencode((string)getenv('OPENREGISTER_LEAN_SCHEMA'));
	}//end collection()

	/**
	 * The normal-stack URL.
	 *
	 * @param string $tail The path below `/objects`.
	 *
	 * @return string The URL.
	 */
	private function v1Url(string $tail): string {
		return $this->base() . '/index.php/apps/openregister/api/v1/objects' . $tail;
	}//end v1Url()

	/**
	 * The lean URL.
	 *
	 * @param string $tail The path below `/objects`.
	 *
	 * @return string The URL.
	 */
	private function v2Url(string $tail): string {
		return $this->base() . '/apps/openregister/api/v2/objects' . $tail;
	}//end v2Url()

	/**
	 * The instance base URL.
	 *
	 * @return string The base URL without a trailing slash.
	 */
	private function base(): string {
		return rtrim((string)(getenv('OPENREGISTER_TEST_BASE_URL') ?: 'http://localhost:8080'), '/');
	}//end base()
}//end class
