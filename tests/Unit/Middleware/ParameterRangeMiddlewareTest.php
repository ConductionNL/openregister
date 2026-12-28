<?php

/**
 * Unit tests for the parameter range middleware.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\ParameterRangeMiddleware;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ParameterOutOfRangeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An out-of-range parameter is a 400; every other exception passes through.
 *
 */
#[CoversClass(\OCA\OpenRegister\Middleware\ParameterRangeMiddleware::class)]
class ParameterRangeMiddlewareTest extends TestCase {

	/**
	 * The dispatcher's range exception becomes a 400 naming the range.
	 *
	 * @return void
	 */
	public function testAnOutOfRangeParameterIsA400NamingTheRange(): void {
		$response = (new ParameterRangeMiddleware())->afterException(
			controller: $this->createMock(originalClassName: Controller::class),
			methodName: 'folder',
			exception: new ParameterOutOfRangeException(parameterName: 'limit', actualValue: 1000, minValue: 1, maxValue: 500)
		);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(
			expected: ['error' => 'parameter_out_of_range', 'parameter' => 'limit', 'value' => 1000, 'min' => 1, 'max' => 500],
			actual: $response->getData()
		);
	}//end testAnOutOfRangeParameterIsA400NamingTheRange()

	/**
	 * Any other exception is rethrown unchanged.
	 *
	 * @return void
	 */
	public function testEveryOtherExceptionIsLeftAlone(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'boom');

		(new ParameterRangeMiddleware())->afterException(
			controller: $this->createMock(originalClassName: Controller::class),
			methodName: 'folder',
			exception: new RuntimeException(message: 'boom')
		);
	}//end testEveryOtherExceptionIsLeftAlone()
}//end class
