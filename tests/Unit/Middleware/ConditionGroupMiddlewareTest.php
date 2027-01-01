<?php

/**
 * ConditionGroupMiddleware: a refused `_where` tree answers 400 with its
 * error and node path; every other exception passes through untouched.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Exception\ConditionGroupException;
use OCA\OpenRegister\Middleware\ConditionGroupMiddleware;
use OCA\OpenRegister\Kernel\Contracts\Core\UntranslatableCalculationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Middleware\ConditionGroupMiddleware::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ConditionGroupException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\UntranslatableCalculationException::class)]
class ConditionGroupMiddlewareTest extends TestCase {

	/**
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-an-unknown-property
	 */
	public function testARefusedTreeAnswers400WithItsPath(): void {
		$response = (new ConditionGroupMiddleware())->afterException(
			$this->createMock(Controller::class),
			'index',
			new ConditionGroupException(message: 'The schema does not declare the property nope', path: '$.children[1]')
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'The schema does not declare the property nope', 'path' => '$.children[1]'], $response->getData());
	}

	/**
	 * A filter or sort on a calculation the query cannot express answers 400 naming the calculation.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function testAnUntranslatableCalculationAnswers400NamingIt(): void {
		$refusal = new UntranslatableCalculationException(calculation: 'score', reason: 'it reads no date.');

		$response = (new ConditionGroupMiddleware())->afterException($this->createMock(Controller::class), 'index', $refusal);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			['error' => 'untranslatable_calculation', 'calculation' => 'score', 'message' => $refusal->getMessage()],
			$response->getData()
		);
	}

	public function testAnyOtherExceptionPassesThrough(): void {
		$other = new RuntimeException('db down');
		$this->expectExceptionObject($other);

		(new ConditionGroupMiddleware())->afterException($this->createMock(Controller::class), 'index', $other);
	}
}
