<?php

/**
 * Tests for UnknownMetadataFieldMiddleware.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-self-metadata-filters-support-comparison-operators
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Exception\UnknownMetadataFieldException;
use OCA\OpenRegister\Middleware\UnknownMetadataFieldMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An unknown @self field becomes a logged 400; every other exception passes on.
 */
class UnknownMetadataFieldMiddlewareTest extends TestCase {

	/**
	 * An unknown @self field is logged with the controller method and answered with a 400 naming it.
	 *
	 * @return void
	 */
	public function testAnUnknownFieldIsLoggedAndRefusedWith400(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$controller = $this->createMock(Controller::class);
		$logger->expects($this->once())->method('info')->with(
			$this->callback(
				static fn (string $line): bool => str_contains($line, 'rejected unknown @self field "colour"')
					&& str_contains($line, $controller::class . '::index')
			)
		);
		$exception = new UnknownMetadataFieldException(field: 'colour', known: ['owner']);

		$response = (new UnknownMetadataFieldMiddleware(logger: $logger))->afterException($controller, 'index', $exception);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame('unknown-metadata-field', $response->getData()['error']);
		$this->assertSame('colour', $response->getData()['field']);
		$this->assertSame($exception->getMessage(), $response->getData()['message']);
	}//end testAnUnknownFieldIsLoggedAndRefusedWith400()

	/**
	 * Any other exception is rethrown unchanged and nothing is logged.
	 *
	 * @return void
	 */
	public function testAnyOtherExceptionIsRethrown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');
		$exception = new RuntimeException('something else');

		$this->expectExceptionObject($exception);

		(new UnknownMetadataFieldMiddleware(logger: $logger))->afterException($this->createMock(Controller::class), 'index', $exception);
	}//end testAnyOtherExceptionIsRethrown()
}//end class
