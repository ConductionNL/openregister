<?php

/**
 * Unit tests for MalformedJsonBody.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/malformed-json-body-refused/specs/objects-crud/spec.md#requirement-a-request-body-that-is-not-valid-json-is-refused
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\MalformedJsonBody;
use OCA\OpenRegister\Controller\Support\RawRequestBody;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A write whose JSON body does not decode answers 400 before anything is saved.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\MalformedJsonBody::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RawRequestBody::class)]
class MalformedJsonBodyTest extends TestCase {

	/**
	 * The body files this test wrote.
	 *
	 * @var string[]
	 */
	private array $files = [];

	/**
	 * Remove the body files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The trailing comma from the report is refused with 400.
	 *
	 * @return void
	 */
	public function testTrailingCommaIsRefused(): void {
		$refusal = $this->gate('POST', 'application/json', '{"slug": "the-slug", "link": "https://example.com",}')->refusal();

		$this->assertNotNull($refusal);
		$this->assertSame(400, $refusal->getStatus());
		$this->assertSame(MalformedJsonBody::MESSAGE, $refusal->getData()['error']);
		$this->assertSame('Syntax error', $refusal->getData()['detail']);
	}//end testTrailingCommaIsRefused()

	/**
	 * PUT and PATCH are refused the same way.
	 *
	 * @return void
	 */
	public function testUpdateAndPatchAreRefused(): void {
		foreach (['PUT', 'PATCH'] as $method) {
			$this->assertSame(400, $this->gate($method, 'application/json; charset=utf-8', '{"slug": ')->refusal()?->getStatus(), $method);
		}
	}//end testUpdateAndPatchAreRefused()

	/**
	 * A valid body, an empty body, a GET and a body that is not JSON pass.
	 *
	 * @return void
	 */
	public function testWhatIsNotMalformedJsonPasses(): void {
		$this->assertNull($this->gate('POST', 'application/json', '{"slug": "the-slug"}')->refusal());
		$this->assertNull($this->gate('POST', 'application/merge-patch+json', '{"slug": "the-slug"}')->refusal());
		$this->assertNull($this->gate('POST', 'application/json', "  \n")->refusal());
		$this->assertNull($this->gate('GET', 'application/json', '{"slug": ')->refusal());
		$this->assertNull($this->gate('POST', 'multipart/form-data; boundary=x', '{"slug": ')->refusal());
	}//end testWhatIsNotMalformedJsonPasses()

	/**
	 * A body at the read limit is not judged, because its end was not read.
	 *
	 * @return void
	 */
	public function testBodyAtTheLimitIsNotJudged(): void {
		$this->assertNull($this->gate('POST', 'application/json', '{"slug": "the-slug"}', 8)->refusal());
	}//end testBodyAtTheLimitIsNotJudged()

	/**
	 * The gate over a request with the given method, content type and body.
	 *
	 * @param string $method   The HTTP method.
	 * @param string $type     The Content-Type header.
	 * @param string $body     The raw body.
	 * @param int    $maxBytes The read limit.
	 *
	 * @return MalformedJsonBody The gate.
	 */
	private function gate(string $method, string $type, string $body, int $maxBytes = 1024): MalformedJsonBody {
		$request = $this->createMock(IRequest::class);
		$request->method('getMethod')->willReturn($method);
		$request->method('getHeader')->willReturnMap([['Content-Type', $type]]);

		$file = tempnam(sys_get_temp_dir(), 'or-body');
		file_put_contents($file, $body);
		$this->files[] = $file;

		return new MalformedJsonBody(request: $request, raw: new RawRequestBody(stream: $file), maxBytes: $maxBytes);
	}//end gate()
}//end class
