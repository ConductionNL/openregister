<?php

/**
 * Tests for the manifest's calculation evaluation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/openregister-app-manifest/spec.md#req-or-man-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCA\OpenRegister\Service\CalculationRun;
use OCA\OpenRegister\Service\ManifestCalculations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ManifestCalculations.
 */
class ManifestCalculationsTest extends TestCase {

	/**
	 * The evaluator stub.
	 *
	 * @var ExpressionEvaluatorInterface&MockObject
	 */
	private ExpressionEvaluatorInterface&MockObject $evaluator;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var ManifestCalculations
	 */
	private ManifestCalculations $calculations;

	/**
	 * Builds the class with an evaluator that echoes the expression's `value`, or throws on `fail`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->evaluator = $this->createMock(ExpressionEvaluatorInterface::class);
		$this->evaluator->method('evaluate')->willReturnCallback(
			static function (array $object, mixed $expression): mixed {
				if ($expression === 'fail') {
					throw new EvaluationException('boom');
				}

				return ($object[$expression] ?? null);
			}
		);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$this->calculations = new ManifestCalculations(evaluator: $this->evaluator, logger: $this->logger);
	}//end setUp()

	/**
	 * Only non-materialised results are injected; a date is serialised as ATOM; non-array specs are skipped.
	 *
	 * @return void
	 */
	public function testApplyInjectsNonMaterialisedResultsAndSerialisesDates(): void {
		$data = ['level' => 3, 'since' => new DateTimeImmutable('2026-01-02T03:04:05+00:00'), 'stored' => 'x'];
		$run  = new CalculationRun(
			userId: 'ann',
			data: $data,
			calcs: [
				'level'  => ['expression' => 'level'],
				'since'  => ['expression' => 'since'],
				'stored' => ['expression' => 'stored', 'materialise' => true],
				'broken' => 'not-a-spec',
			]
		);

		$this->assertSame(
			['id' => 'ann', 'level' => 3, 'since' => '2026-01-02T03:04:05+00:00'],
			$this->calculations->apply(run: $run, context: ['id' => 'ann'])
		);
	}//end testApplyInjectsNonMaterialisedResultsAndSerialisesDates()

	/**
	 * A failing expression is logged with its name and user and left out; the others still apply.
	 *
	 * @return void
	 */
	public function testAFailingCalculationIsLoggedAndSkipped(): void {
		$this->logger->expects($this->once())
			->method('warning')
			->with('[ManifestService] Calculation "bad" failed for user "bob": boom');

		$run = new CalculationRun(
			userId: 'bob',
			data: ['ok' => 'yes'],
			calcs: ['bad' => ['expression' => 'fail'], 'good' => ['expression' => 'ok']]
		);

		$this->assertSame(['good' => 'yes'], $this->calculations->apply(run: $run, context: []));
	}//end testAFailingCalculationIsLoggedAndSkipped()

	/**
	 * Only string-named array specs flagged `materialise: true` count as materialised.
	 *
	 * @return void
	 */
	public function testMaterialisedNames(): void {
		$calcs = [
			'a' => ['materialise' => true],
			'b' => ['materialise' => false],
			'c' => [],
			'd' => 'materialise',
			0   => ['materialise' => true],
			'e' => ['materialise' => 'yes'],
			'f' => ['materialise' => true],
		];

		$this->assertSame(['a', 'f'], $this->calculations->materialisedNames(calcs: $calcs));
	}//end testMaterialisedNames()
}//end class
