<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectReadRequest;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Pins what a batched list read sees as its request: its own parameters,
 * method, path and URI (those of its GET), and the batch's caller.
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
final class ObjectReadRequestTest extends TestCase {

	private function batchRequest(string $path = '/apps/openregister/api/v1/objects/reads', string $uri = '/index.php/apps/openregister/api/v1/objects/reads'): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn($path);
		$request->method('getRequestUri')->willReturn($uri);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => $name === 'Authorization' ? 'Bearer caller' : '');
		$request->method('getRemoteAddress')->willReturn('10.0.0.7');
		$request->method('getCookie')->willReturn('session-cookie');
		$request->method('passesCSRFCheck')->willReturn(true);
		$request->method('getParams')->willReturn(['reads' => [['register' => 'r']]]);
		return $request;
	}

	public function testTheReadCarriesItsOwnQueryAndRoute(): void {
		$read = new ObjectReadRequest(request: $this->batchRequest(), query: '_limit=2&_order%5Bdeadline%5D=asc&_extend%5B%5D=caseType&status=open', register: 'dossiq', schema: 'case');

		$this->assertSame(
			['_limit' => '2', '_order' => ['deadline' => 'asc'], '_extend' => ['caseType'], 'status' => 'open', 'register' => 'dossiq', 'schema' => 'case', '_route' => 'openregister.objects.index'],
			$read->getParams()
		);
		$this->assertSame('2', $read->getParam('_limit'));
		$this->assertSame('fallback', $read->getParam('reads', 'fallback'));
		$this->assertSame('GET', $read->getMethod());
		$this->assertNull($read->getUploadedFile('file'));
	}

	public function testTheRouteKeysCannotBeOverriddenByTheQuery(): void {
		$read = new ObjectReadRequest(request: $this->batchRequest(), query: 'register=other&schema=other', register: 'dossiq', schema: 'case');

		$this->assertSame(['dossiq', 'case'], [$read->getParam('register'), $read->getParam('schema')]);
	}

	public function testPathAndUriAreThoseOfTheReadsGet(): void {
		$read = new ObjectReadRequest(request: $this->batchRequest(), query: '_limit=1', register: 'dossiq', schema: 'case');

		$this->assertSame('/apps/openregister/api/v1/objects/dossiq/case', $read->getPathInfo());
		$this->assertSame('/apps/openregister/api/v1/objects/dossiq/case', $read->getRawPathInfo());
		$this->assertSame('/index.php/apps/openregister/api/v1/objects/dossiq/case?_limit=1', $read->getRequestUri());
	}

	public function testAnUnversionedBatchGivesUnversionedReads(): void {
		$read = new ObjectReadRequest(
			request: $this->batchRequest(path: '/apps/openregister/api/objects/reads', uri: '/index.php/apps/openregister/api/objects/reads?x=1'),
			query: '',
			register: 'a b',
			schema: 'c'
		);

		$this->assertSame('/apps/openregister/api/objects/a%20b/c', $read->getPathInfo());
		$this->assertSame('/index.php/apps/openregister/api/objects/a%20b/c', $read->getRequestUri());
	}

	public function testTheCallerIsTheBatchsCaller(): void {
		$read = new ObjectReadRequest(request: $this->batchRequest(), query: '', register: 'dossiq', schema: 'case');

		$this->assertSame(
			['Bearer caller', '10.0.0.7', 'session-cookie', true],
			[$read->getHeader('Authorization'), $read->getRemoteAddress(), $read->getCookie('oc'), $read->passesCSRFCheck()]
		);
	}

	public function testSiblingPathAppendsWhenTheBatchPathIsUnexpected(): void {
		$this->assertSame('/x/objects/r/s', ObjectReadRequest::siblingPath(path: '/x/', readPath: 'objects/r/s'));
		$this->assertSame('/api/objects/r/s', ObjectReadRequest::siblingPath(path: '/api/objects/reads/', readPath: 'objects/r/s'));
	}
}
