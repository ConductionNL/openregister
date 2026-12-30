<?php

/**
 * Unit tests for UntranslatableCalculationMiddleware
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\UntranslatableCalculationMiddleware;
use OCA\OpenRegister\Service\Calculation\Query\UntranslatableCalculationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refused filter or sort on a calculation that is not stored answers 400 naming the calculation.
 */
#[CoversClass(UntranslatableCalculationMiddleware::class)]
final class UntranslatableCalculationMiddlewareTest extends TestCase {

	public function testARefusedCalculationAnswers400NamingIt(): void {
		$exception = new UntranslatableCalculationException('score', 'it reads no date.');

		$response = (new UntranslatableCalculationMiddleware())->afterException(
			$this->createMock(Controller::class),
			'index',
			$exception
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame('untranslatable_calculation', $response->getData()['error']);
		$this->assertSame('score', $response->getData()['calculation']);
		$this->assertSame($exception->getMessage(), $response->getData()['message']);
	}//end testARefusedCalculationAnswers400NamingIt()

	public function testAnyOtherExceptionIsRethrown(): void {
		$other = new RuntimeException('boom');

		$this->expectExceptionObject($other);

		(new UntranslatableCalculationMiddleware())->afterException($this->createMock(Controller::class), 'index', $other);
	}//end testAnyOtherExceptionIsRethrown()
}//end class
