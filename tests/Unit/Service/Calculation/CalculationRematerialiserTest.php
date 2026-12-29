<?php

/**
 * The rematerialiser recomputes only its selection, and the occ command and the endpoint agree.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Command\RematerialiseCalculationsCommand;
use OCA\OpenRegister\Controller\RecomputeController;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCA\OpenRegister\Service\Calculation\RecomputeResult;
use OCA\OpenRegister\Service\Calculation\RecomputeSelection;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Four cases: a, b and c stale, d current.
 */
class CalculationRematerialiserTest extends TestCase {

	/**
	 * The rematerialiser over a fixture.
	 *
	 * @param RecomputeFixture                $fixture     The fixture.
	 * @param ObjectUpdateRightsInterface|null $permissions The permission handler.
	 *
	 * @return CalculationRematerialiser The service.
	 */
	private function rematerialiser(RecomputeFixture $fixture, ?ObjectUpdateRightsInterface $permissions=null): CalculationRematerialiser {
		[$storage, $evaluation, $types] = $fixture->wiring(test: $this);
		return new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types, rights: $permissions);
	}//end rematerialiser()

	/**
	 * Ids select exactly their objects; the other stale ones keep their old value.
	 *
	 * @return void
	 */
	public function testASelectionTouchesOnlyItsObjects(): void {
		$fixture = RecomputeFixture::fourCases();
		$result  = $this->rematerialiser(fixture: $fixture)->run(
			table: new RegisterSchema(register: $fixture->register, schema: $fixture->schema),
			selection: RecomputeSelection::ofIds(ids: ['a', 'd'], actor: null),
			dryRun: false
		);

		$this->assertSame(['touched' => 1, 'unchanged' => 1, 'failed' => []], $result->toArray());
		$this->assertSame(['a'], $fixture->saved);
		$this->assertSame('ALPHA', $fixture->rows['a']['label']);
		$this->assertNull($fixture->rows['b']['label'], 'b was not selected and keeps its stale value.');
		$this->assertSame('old', $fixture->rows['c']['label']);
	}//end testASelectionTouchesOnlyItsObjects()

	/**
	 * A calculation that cannot be evaluated fails its object and writes the error line.
	 *
	 * @return void
	 */
	public function testACalculationThatFailsFailsItsObject(): void {
		$fixture         = RecomputeFixture::fourCases();
		$fixture->failOn = 'beta';
		$output          = new BufferedOutput();
		$result          = $this->rematerialiser(fixture: $fixture)->run(
			table: new RegisterSchema(register: $fixture->register, schema: $fixture->schema),
			selection: RecomputeSelection::ofIds(ids: ['a', 'b'], actor: null),
			dryRun: false,
			output: $output
		);

		$this->assertSame([['id' => 'b', 'reason' => RecomputeResult::REASON_CALCULATION]], array_slice($result->failed, 0, 1));
		$this->assertContains('a', $fixture->saved);
		$this->assertMatchesRegularExpression('/! \S+ on b: /', $output->fetch());
	}//end testACalculationThatFailsFailsItsObject()

	/**
	 * Filters select the objects the object list would show for them.
	 *
	 * @return void
	 */
	public function testFiltersSelectTheMatchingObjects(): void {
		$fixture = RecomputeFixture::fourCases();
		$result  = $this->rematerialiser(fixture: $fixture)->run(
			table: new RegisterSchema(register: $fixture->register, schema: $fixture->schema),
			selection: RecomputeSelection::ofFilters(filters: ['type' => 'x'], actor: null),
			dryRun: false
		);

		$this->assertSame(['touched' => 2, 'unchanged' => 1, 'failed' => []], $result->toArray());
		$this->assertSame(['a', 'b'], $fixture->saved);
		$this->assertSame('old', $fixture->rows['c']['label'], 'c is type y and was not selected.');
	}//end testFiltersSelectTheMatchingObjects()

	/**
	 * An id that names no object of the schema is failed as not found.
	 *
	 * @return void
	 */
	public function testAnUnknownIdIsFailedAsNotFound(): void {
		$fixture = RecomputeFixture::fourCases();
		$result  = $this->rematerialiser(fixture: $fixture)->run(
			table: new RegisterSchema(register: $fixture->register, schema: $fixture->schema),
			selection: RecomputeSelection::ofIds(ids: ['zz'], actor: null),
			dryRun: false
		);

		$this->assertSame([['id' => 'zz', 'reason' => RecomputeResult::REASON_NOT_FOUND]], $result->failed);
	}//end testAnUnknownIdIsFailedAsNotFound()

	/**
	 * The command's dry run and the endpoint's dry run over the whole schema report the same counts.
	 *
	 * @return void
	 */
	public function testCommandAndEndpointProduceTheSameCounts(): void {
		$fixture = RecomputeFixture::fourCases();
		[$storage, $evaluation, $types] = $fixture->wiring(test: $this);
		$command = new RematerialiseCalculationsCommand($storage, $evaluation, $types);
		$output  = new BufferedOutput();
		$code    = $command->run(new ArrayInput(['register' => 'cases', 'schema' => 'case', '--dry-run' => true]), $output);

		$this->assertSame(0, $code);
		$this->assertStringContainsString('Touched 3, unchanged 1, failed 0', $output->fetch());

		$permissions = $this->createMock(ObjectUpdateRightsInterface::class);
		$permissions->method('mayUpdateObject')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('officer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default=null) => ['dryRun' => true][$key] ?? $default
		);
		$controller = new RecomputeController(
			$request,
			new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types, rights: $permissions),
			$this->createMock(CalculationRecomputeQueueInterface::class),
			$session
		);

		$this->assertSame(['touched' => 3, 'unchanged' => 1, 'failed' => []], $controller->recompute('cases', 'case')->getData());
		$this->assertSame([], $fixture->saved, 'Neither dry run writes.');
	}//end testCommandAndEndpointProduceTheSameCounts()
}//end class
