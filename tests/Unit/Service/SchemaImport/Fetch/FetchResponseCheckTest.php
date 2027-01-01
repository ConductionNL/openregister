<?php

/**
 * Unit tests for FetchResponseCheck: which provider answers a schema fetch refuses, and with what.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Fetch;

use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchResponse;
use OCA\OpenRegister\Service\SchemaImport\Fetch\FetchResponseCheck;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaDocumentFetcher;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One case per refusal of assertSuccess(), and the answers it lets through.
 */
#[CoversClass(FetchResponseCheck::class)]
#[UsesClass(FetchResponse::class)]
#[UsesClass(SchemaFetchException::class)]
#[UsesClass(SchemaProvider::class)]
class FetchResponseCheckTest extends TestCase {

	private const URL = 'https://schemas.example.org/doc.json';

	/**
	 * Status, headers, expected error code, expected HTTP status.
	 *
	 * @return array<string, array{0: int, 1: array<string, string>, 2: string, 3: int}>
	 */
	public static function refusals(): array {
		return [
			'404 is not found'                    => [404, [], 'reference_not_found', 404],
			'410 is not found too'                => [410, [], 'reference_not_found', 404],
			'401 is an auth failure'              => [401, [], 'provider_auth_failed', 502],
			'403 is an auth failure'              => [403, ['x-ratelimit-remaining' => '12'], 'provider_auth_failed', 502],
			'403 with no requests left is a rate limit' => [403, ['x-ratelimit-remaining' => '0'], 'provider_unreachable', 502],
			'500 is unreachable'                  => [500, [], 'provider_unreachable', 502],
			'302 left over is unreachable'        => [302, [], 'provider_unreachable', 502],
			'199 is below the success range'      => [199, [], 'provider_unreachable', 502],
			'300 is above the success range'      => [300, [], 'provider_unreachable', 502],
		];
	}//end refusals()

	/**
	 * A non-success answer is refused with its error code and HTTP status.
	 *
	 * @param int                   $status    The provider's HTTP status.
	 * @param array<string, string> $headers   The provider's headers.
	 * @param string                $errorCode The expected error code.
	 * @param int                   $http      The expected HTTP status of the refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testANonSuccessAnswerIsRefused(int $status, array $headers, string $errorCode, int $http): void {
		$failure = $this->failureFor(response: $this->response(status: $status, headers: $headers, body: '{}'));

		self::assertSame($errorCode, $failure->errorCode);
		self::assertSame($http, $failure->httpStatus);
		self::assertSame(self::URL, $failure->detail['url']);
		self::assertSame($status, $failure->detail['status']);
	}//end testANonSuccessAnswerIsRefused()

	/**
	 * An auth failure names the provider's credential label; a rate limit and a plain error do not.
	 *
	 * @return void
	 */
	public function testOnlyAnAuthFailureNamesTheCredential(): void {
		$auth = $this->failureFor(response: $this->response(status: 401, headers: [], body: ''));
		self::assertSame('GitHub token', $auth->detail['secretLabel']);
		self::assertStringContainsString('credential', $auth->getMessage());

		$limited = $this->failureFor(response: $this->response(status: 403, headers: ['x-ratelimit-remaining' => '0'], body: ''));
		self::assertArrayNotHasKey('secretLabel', $limited->detail);
		self::assertStringContainsString('rate limit', $limited->getMessage());

		$error = $this->failureFor(response: $this->response(status: 503, headers: [], body: ''));
		self::assertArrayNotHasKey('secretLabel', $error->detail);
	}//end testOnlyAnAuthFailureNamesTheCredential()

	/**
	 * A success answer over the size limit is refused as too large, without a status in its detail.
	 *
	 * @return void
	 */
	public function testABodyOverTheLimitIsTooLarge(): void {
		$body    = str_repeat('a', SchemaDocumentFetcher::MAX_BYTES + 1);
		$failure = $this->failureFor(response: $this->response(status: 200, headers: [], body: $body));

		self::assertSame('document_too_large', $failure->errorCode);
		self::assertSame(422, $failure->httpStatus);
		self::assertSame(['url' => self::URL], $failure->detail);
	}//end testABodyOverTheLimitIsTooLarge()

	/**
	 * Every 2xx answer up to exactly the limit passes.
	 *
	 * @return void
	 */
	public function testASuccessAnswerWithinTheLimitPasses(): void {
		$check = new FetchResponseCheck();
		$check->assertSuccess(provider: $this->provider(), response: $this->response(status: 200, headers: [], body: '{}'));
		$check->assertSuccess(provider: $this->provider(), response: $this->response(status: 299, headers: [], body: ''));
		$check->assertSuccess(
			provider: $this->provider(),
			response: $this->response(status: 204, headers: [], body: str_repeat('a', SchemaDocumentFetcher::MAX_BYTES))
		);

		self::addToAssertionCount(3);
	}//end testASuccessAnswerWithinTheLimitPasses()

	/**
	 * The refusal assertSuccess() throws for a response.
	 *
	 * @param FetchResponse $response The provider's answer.
	 *
	 * @return SchemaFetchException The refusal.
	 */
	private function failureFor(FetchResponse $response): SchemaFetchException {
		try {
			(new FetchResponseCheck())->assertSuccess(provider: $this->provider(), response: $response);
		} catch (SchemaFetchException $exception) {
			return $exception;
		}

		self::fail('assertSuccess() let a response through that it should refuse');
	}//end failureFor()

	/**
	 * A provider answer.
	 *
	 * @param int                   $status  The HTTP status.
	 * @param array<string, string> $headers The headers, lower-case names.
	 * @param string                $body    The body.
	 *
	 * @return FetchResponse The answer.
	 */
	private function response(int $status, array $headers, string $body): FetchResponse {
		return new FetchResponse(['status' => $status, 'headers' => $headers, 'body' => $body, 'url' => self::URL]);
	}//end response()

	/**
	 * A GitHub provider with a credential.
	 *
	 * @return SchemaProvider The provider.
	 */
	private function provider(): SchemaProvider {
		return new SchemaProvider(
			[
				'id' => 'gh',
				'preset' => null,
				'kind' => 'github',
				'dialect' => 'json-schema',
				'title' => 'GitHub',
				'enabled' => true,
				'config' => [],
				'license' => [],
				'hasSecret' => true,
				'secretLabel' => 'GitHub token',
			]
		);
	}//end provider()

}//end class
