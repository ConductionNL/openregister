<?php

/**
 * ExAppJsonRequester: every failure is an exception with the reason.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
use OCA\OpenRegister\Service\File\ExAppJsonRequester;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\ExAppJsonRequester::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ExAppJsonRequesterTest extends TestCase {

	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		return $response;
	}//end response()

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	public function testWithoutAppApiTheRequestFailsAndSaysSo(): void {
		// Absent even when another test in this process aliased a stand-in for it.
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): bool => $args[0] !== ExAppJsonRequester::PUBLIC_FUNCTIONS && $real(...$args) === true
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('AppAPI is not available, so anonymiq cannot be reached.');

		(new ExAppJsonRequester($this->createMock(ContainerInterface::class)))->request('anonymiq', '/api/v1/image/regions', []);
	}//end testWithoutAppApiTheRequestFailsAndSaysSo()

	public function testAJsonObjectIsDecoded(): void {
		$this->assertSame(['regions' => []], (new ExAppJsonRequester($this->createMock(ContainerInterface::class)))->decode($this->response(200, '{"regions":[]}'), 'anonymiq'));
	}//end testAJsonObjectIsDecoded()

	public function testANonSuccessStatusIsRefused(): void {
		$this->expectExceptionMessage('anonymiq answered HTTP 422.');

		(new ExAppJsonRequester($this->createMock(ContainerInterface::class)))->decode($this->response(422, '{}'), 'anonymiq');
	}//end testANonSuccessStatusIsRefused()

	public function testABodyThatIsNotAnObjectIsRefused(): void {
		$this->expectExceptionMessage('anonymiq answered something that is not a JSON object.');

		(new ExAppJsonRequester($this->createMock(ContainerInterface::class)))->decode($this->response(200, 'ok'), 'anonymiq');
	}//end testABodyThatIsNotAnObjectIsRefused()
}//end class
