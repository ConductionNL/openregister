<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Search\Controller\Support\AggregationReadRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One read of an aggregation batch, as a GET request: its own query string and
 * route ids, everything else answered by the outer request.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
class AggregationReadRequestTest extends TestCase {

	private function read(?IRequest $outer = null, string $query = 'metric=count&_filters[status]=open'): AggregationReadRequest {
		return new AggregationReadRequest($outer ?? $this->createMock(IRequest::class), $query, 'zaken', 'case');
	}//end read()

	public function testTheParamsAreTheQueryStringPlusTheRouteIds(): void {
		$this->assertSame(
			['metric' => 'count', '_filters' => ['status' => 'open'], 'register' => 'zaken', 'schema' => 'case'],
			$this->read()->getParams()
		);
	}//end testTheParamsAreTheQueryStringPlusTheRouteIds()

	public function testTheRouteIdsWinOverTheQueryString(): void {
		$read = $this->read(null, 'register=other&schema=other&size=5');
		$this->assertSame('zaken', $read->getParam('register'));
		$this->assertSame('case', $read->getParam('schema'));
		$this->assertSame('5', $read->getParam('size'));
	}//end testTheRouteIdsWinOverTheQueryString()

	public function testAMissingParamAnswersTheDefaultButAnEmptyOneDoesNot(): void {
		$read = $this->read(null, 'empty=');
		$this->assertSame('fallback', $read->getParam('absent', 'fallback'));
		$this->assertNull($read->getParam('absent'));
		$this->assertSame('', $read->getParam('empty', 'fallback'));
	}//end testAMissingParamAnswersTheDefaultButAnEmptyOneDoesNot()

	public function testItIsAGetWithoutUploadsOrDecodingErrors(): void {
		$outer = $this->createMock(IRequest::class);
		$outer->expects($this->never())->method('getMethod');
		$outer->expects($this->never())->method('getUploadedFile');
		$outer->expects($this->never())->method('throwDecodingExceptionIfAny');
		$read = $this->read($outer);

		$this->assertSame('GET', $read->getMethod());
		$this->assertNull($read->getUploadedFile('file'));
		$read->throwDecodingExceptionIfAny();
	}//end testItIsAGetWithoutUploadsOrDecodingErrors()

	/**
	 * Every other question goes to the outer request, with its argument.
	 *
	 * @return array<string, array{0: string, 1: array, 2: mixed}>
	 */
	public static function delegated(): array {
		return [
			'getHeader' => ['getHeader', ['Accept'], 'application/json'],
			'getEnv' => ['getEnv', ['HOME'], '/home'],
			'getCookie' => ['getCookie', ['nc_session'], 'abc'],
			'passesCSRFCheck' => ['passesCSRFCheck', [], true],
			'passesStrictCookieCheck' => ['passesStrictCookieCheck', [], false],
			'passesLaxCookieCheck' => ['passesLaxCookieCheck', [], true],
			'getId' => ['getId', [], 'req-1'],
			'getRemoteAddress' => ['getRemoteAddress', [], '10.0.0.1'],
			'getServerProtocol' => ['getServerProtocol', [], 'https'],
			'getHttpProtocol' => ['getHttpProtocol', [], 'HTTP/2'],
			'getRequestUri' => ['getRequestUri', [], '/api/aggregations/batch'],
			'getRawPathInfo' => ['getRawPathInfo', [], '/raw'],
			'getPathInfo' => ['getPathInfo', [], '/path'],
			'getScriptName' => ['getScriptName', [], 'index.php'],
			'isUserAgent' => ['isUserAgent', [['/Firefox/']], true],
			'getInsecureServerHost' => ['getInsecureServerHost', [], 'insecure.example'],
			'getServerHost' => ['getServerHost', [], 'cloud.example'],
			'getFormat' => ['getFormat', [], 'json'],
		];
	}//end delegated()

	#[DataProvider('delegated')]
	public function testOtherQuestionsGoToTheOuterRequest(string $method, array $args, mixed $answer): void {
		$outer = $this->createMock(IRequest::class);
		$outer->expects($this->once())->method($method)->with(...$args)->willReturn($answer);

		$this->assertSame($answer, $this->read($outer)->$method(...$args));
	}//end testOtherQuestionsGoToTheOuterRequest()
}//end class
