<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-encrypted-fields-are-excluded-from-search-and-facets
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Exception\EncryptedFieldFilterException;
use OCA\OpenRegister\Exception\EncryptedFieldSortException;
use OCA\OpenRegister\Middleware\EncryptedFieldFilterMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Middleware\EncryptedFieldFilterMiddleware::class)]
#[CoversClass(\OCA\OpenRegister\Exception\EncryptedFieldFilterException::class)]
#[CoversClass(\OCA\OpenRegister\Exception\EncryptedFieldSortException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class EncryptedFieldFilterMiddlewareTest extends TestCase {
	private function after(Exception $exception): JSONResponse {
		$middleware = new EncryptedFieldFilterMiddleware($this->createMock(LoggerInterface::class));

		return $middleware->afterException($this->createMock(Controller::class), 'index', $exception);
	}//end after()

	public function testARefusedFilterIsABadRequest(): void {
		$response = $this->after(exception: new EncryptedFieldFilterException(property: 'bsn'));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			[
				'error' => 'encrypted-field-not-filterable',
				'property' => 'bsn',
				'message' => 'Property "bsn" is encrypted at rest and cannot be filtered, searched or faceted server-side.',
			],
			$response->getData()
		);
	}//end testARefusedFilterIsABadRequest()

	public function testARefusedSortIsABadRequest(): void {
		$response = $this->after(exception: new EncryptedFieldSortException(property: 'bsn'));

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			[
				'error' => 'encrypted-field-not-sortable',
				'property' => 'bsn',
				'message' => 'Property "bsn" is encrypted at rest and cannot be sorted on.',
			],
			$response->getData()
		);
	}//end testARefusedSortIsABadRequest()

	public function testARefusalIsLoggedWithTheControllerAndMethod(): void {
		$controller = $this->createMock(Controller::class);
		$logger     = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'[EncryptedFieldFilterMiddleware] rejected encrypted-field-not-filterable on property "bsn" in '.$controller::class.'::index',
			$this->arrayHasKey('file')
		);

		(new EncryptedFieldFilterMiddleware($logger))->afterException($controller, 'index', new EncryptedFieldFilterException(property: 'bsn'));
	}//end testARefusalIsLoggedWithTheControllerAndMethod()

	public function testAnyOtherExceptionPassesThrough(): void {
		$this->expectException(RuntimeException::class);

		$this->after(exception: new RuntimeException('other'));
	}//end testAnyOtherExceptionPassesThrough()
}//end class
