<?php

/**
 * ObjectReadRequest delegation and the ObjectReadControllers seams.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectReadControllers;
use OCA\OpenRegister\Controller\Support\ObjectReadRequest;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * One read of a batch is a GET on its sibling list route; everything about the caller is the outer request's.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectReadRequest::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectReadControllers::class)]
class ObjectReadRequestDelegationTest extends TestCase {
	private function outer(): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getPathInfo')->willReturn('/api/objects/reads');
		$request->method('getRequestUri')->willReturn('/index.php/apps/openregister/api/objects/reads?x=1');
		$request->method('getEnv')->willReturnCallback(static fn (string $key): ?string => 'env:'.$key);
		$request->method('getCookie')->willReturnCallback(static fn (string $key): ?string => 'cookie:'.$key);
		$request->method('getHeader')->willReturnCallback(static fn (string $name): string => 'header:'.$name);
		$request->method('passesCSRFCheck')->willReturn(true);
		$request->method('passesStrictCookieCheck')->willReturn(true);
		$request->method('passesLaxCookieCheck')->willReturn(false);
		$request->method('getId')->willReturn('req-1');
		$request->method('getRemoteAddress')->willReturn('10.0.0.5');
		$request->method('getServerProtocol')->willReturn('https');
		$request->method('getHttpProtocol')->willReturn('HTTP/2');
		$request->method('getScriptName')->willReturn('/index.php');
		$request->method('isUserAgent')->willReturnCallback(static fn (array $agent): bool => $agent === ['/Firefox/']);
		$request->method('getInsecureServerHost')->willReturn('insecure.example');
		$request->method('getServerHost')->willReturn('cloud.example');
		$request->method('getFormat')->willReturn('json');
		return $request;
	}

	public function testTheReadIsAGetOnItsSiblingListRoute(): void {
		$read = new ObjectReadRequest($this->outer(), '_limit=5&status=open', 'zaken', 'zaak type');

		$this->assertSame('GET', $read->getMethod());
		$this->assertSame('/api/objects/zaken/zaak%20type', $read->getPathInfo());
		$this->assertSame('/api/objects/zaken/zaak%20type', $read->getRawPathInfo());
		$this->assertSame('/index.php/apps/openregister/api/objects/zaken/zaak%20type?_limit=5&status=open', $read->getRequestUri());
		$this->assertSame(
			['_limit' => '5', 'status' => 'open', 'register' => 'zaken', 'schema' => 'zaak type', '_route' => 'openregister.objects.index'],
			$read->getParams()
		);
		$this->assertSame('open', $read->getParam('status'));
		$this->assertSame('fallback', $read->getParam('missing', 'fallback'));
		$this->assertNull($read->getUploadedFile('file'));
	}

	public function testTheRouteParamsWinOverTheQuery(): void {
		$read = new ObjectReadRequest($this->outer(), 'register=other&schema=x', 'zaken', 'zaak');
		$this->assertSame('zaken', $read->getParam('register'));
		$this->assertSame('zaak', $read->getParam('schema'));
	}

	public function testAReadWithoutAQueryHasNoQueryPart(): void {
		$read = new ObjectReadRequest($this->outer(), '', 'r', 's');
		$this->assertSame('/index.php/apps/openregister/api/objects/r/s', $read->getRequestUri());
	}

	public function testASiblingPathIsAppendedWhenThePathIsNotTheBatchRoute(): void {
		$this->assertSame('/api/objects/r/s', ObjectReadRequest::siblingPath('/api/objects/reads/', 'objects/r/s'));
		$this->assertSame('/other/objects/r/s', ObjectReadRequest::siblingPath('/other/', 'objects/r/s'));
		$this->assertSame('/objects/reads/x/objects/r/s', ObjectReadRequest::siblingPath('/objects/reads/x', 'objects/r/s'));
	}

	public function testEverythingAboutTheCallerIsTheOuterRequests(): void {
		$read = new ObjectReadRequest($this->outer(), '', 'r', 's');

		$this->assertSame('header:Accept', $read->getHeader('Accept'));
		$this->assertSame('env:REMOTE_USER', $read->getEnv('REMOTE_USER'));
		$this->assertSame('cookie:nc_session', $read->getCookie('nc_session'));
		$this->assertTrue($read->passesCSRFCheck());
		$this->assertTrue($read->passesStrictCookieCheck());
		$this->assertFalse($read->passesLaxCookieCheck());
		$this->assertSame('req-1', $read->getId());
		$this->assertSame('10.0.0.5', $read->getRemoteAddress());
		$this->assertSame('https', $read->getServerProtocol());
		$this->assertSame('HTTP/2', $read->getHttpProtocol());
		$this->assertSame('/index.php', $read->getScriptName());
		$this->assertTrue($read->isUserAgent(['/Firefox/']));
		$this->assertFalse($read->isUserAgent(['/Chrome/']));
		$this->assertSame('insecure.example', $read->getInsecureServerHost());
		$this->assertSame('cloud.example', $read->getServerHost());
		$this->assertSame('json', $read->getFormat());
		$read->throwDecodingExceptionIfAny();
	}

	public function testTheControllersBuildTheReadAndUseTheirSeams(): void {
		$outer      = $this->outer();
		$controller = $this->createMock(Controller::class);
		$response   = new JSONResponse(['results' => []]);
		$seen       = [];
		$reads      = new ObjectReadControllers(
			$this->createMock(ContainerInterface::class),
			function (ObjectReadRequest $read) use ($controller, &$seen): Controller {
				$seen[] = $read->getParam('schema');
				return $controller;
			},
			function (Controller $given, string $register, string $schema) use ($controller, $response, &$seen): JSONResponse {
				$seen[] = ($given === $controller).'/'.$register.'/'.$schema;
				return $response;
			}
		);

		$read = $reads->readRequest($outer, 'a=1', 'zaken', 'zaak');
		$this->assertSame('1', $read->getParam('a'));
		$this->assertSame($controller, $reads->controllerFor($read));
		$this->assertSame($response, $reads->index($controller, 'zaken', 'zaak'));
		$this->assertSame(['zaak', '1/zaken/zaak'], $seen);
	}
}
