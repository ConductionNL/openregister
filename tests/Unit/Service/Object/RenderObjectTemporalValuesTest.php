<?php

/**
 * OpenRegister RenderObjectTemporalValuesTest
 *
 * The render replaces a stored temporal value with today's value on every read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FilterPlaceholdersInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TemporalValuesInterface;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\TemporalReadValues;
use OCA\OpenRegister\Service\Object\RenderContext;
use OCA\OpenRegister\Service\Object\RenderDerivations;
use OCA\OpenRegister\Service\Object\RenderEnrichers;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Object\RenderReadExtensions;
use OCA\OpenRegister\Service\Object\RenderRun;
use OCA\OpenRegister\Service\Object\RenderRuntime;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

final class RenderObjectTemporalValuesTest extends TestCase {

	/**
	 * A renderer whose only collaborators are the runtime and the given temporal-values port.
	 *
	 * @param TemporalValuesInterface|null $temporal The port, or none.
	 *
	 * @return RenderObject
	 */
	private function renderer(?TemporalValuesInterface $temporal): RenderObject {
		$renderer = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
		$derivations = (new ReflectionClass(RenderDerivations::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(RenderDerivations::class, 'temporalValues'))->setValue($derivations, $temporal);
		$enrichers = (new ReflectionClass(RenderEnrichers::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(RenderEnrichers::class, 'derivations'))->setValue($enrichers, $derivations);
		$runtime = new RenderRuntime(logger: $this->createMock(LoggerInterface::class), extensions: new RenderReadExtensions(), request: null, container: null);
		(new \ReflectionProperty(RenderObject::class, 'enrichers'))->setValue($renderer, $enrichers);
		(new \ReflectionProperty(RenderObject::class, 'runtime'))->setValue($renderer, $runtime);

		return $renderer;
	}//end renderer()

	/**
	 * The real temporal-values implementation over a real evaluator.
	 *
	 * @param FilterPlaceholdersInterface $placeholders The evaluator's placeholder resolver.
	 *
	 * @return TemporalValuesInterface
	 */
	private function temporal(FilterPlaceholdersInterface $placeholders): TemporalValuesInterface {
		return new TemporalReadValues(evaluator: new CalculationEvaluator($placeholders), logger: $this->createMock(LoggerInterface::class));
	}//end temporal()

	/**
	 * A render of a case whose schema declares a countdown and a flag reading it.
	 *
	 * @param array<string, mixed> $data The stored data.
	 *
	 * @return RenderRun
	 */
	private function caseRun(array $data): RenderRun {
		$context = new RenderContext(new RenderSelection(null, [], [], []), new RenderPreloads(null, null, null), new RenderPath(0, []), true);
		$run = new RenderRun(new ObjectEntity(), $context);
		$run->schema = $this->caseSchema();
		$run->data = $data;

		return $run;
	}//end caseRun()

	/**
	 * A case schema declaring a countdown and a flag reading it.
	 *
	 * @return Schema
	 */
	private function caseSchema(): Schema {
		$schema = new Schema();
		$schema->setConfiguration([
			'x-openregister-calculations' => [
				'daysRemaining' => ['materialise' => true, 'expression' => ['diffDays' => [['prop' => 'dueAt'], ['now' => []]]]],
				'isOverdue' => ['materialise' => true, 'expression' => ['lt' => [['prop' => 'daysRemaining'], 0]]],
			],
		]);

		return $schema;
	}//end caseSchema()

	/**
	 * A stored countdown from last week is replaced by today's, without `_extend=calculations`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function testAnUntouchedCaseShowsTodaysCountdown(): void {
		$placeholders = $this->createMock(FilterPlaceholdersInterface::class);
		$placeholders->method('resolve')->willReturnArgument(0);
		$run = $this->caseRun(['dueAt' => (new DateTimeImmutable('-2 days'))->format('Y-m-d'), 'daysRemaining' => 5, 'isOverdue' => false, 'title' => 't']);

		$data = (new ReflectionMethod(RenderObject::class, 'applyTemporalValues'))->invoke($this->renderer($this->temporal($placeholders)), $run);

		$this->assertLessThan(0, $data['daysRemaining']);
		$this->assertTrue($data['isOverdue']);
		$this->assertSame('t', $data['title']);
	}//end testAnUntouchedCaseShowsTodaysCountdown()

	/**
	 * Without a temporal-values port the data stays as stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function testWithoutAPortTheDataStaysAsStored(): void {
		$run = $this->caseRun(['daysRemaining' => 5]);

		$data = (new ReflectionMethod(RenderObject::class, 'applyTemporalValues'))->invoke($this->renderer(null), $run);

		$this->assertSame(['daysRemaining' => 5], $data);
	}//end testWithoutAPortTheDataStaysAsStored()

	/**
	 * A row of the direct mapper list path gets today's value too; a row without a schema stays as stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md#requirement-a-temporal-value-is-derived-when-the-object-is-read
	 */
	public function testAListRowCarriesTheSameValueAsARead(): void {
		$placeholders = $this->createMock(FilterPlaceholdersInterface::class);
		$placeholders->method('resolve')->willReturnArgument(0);
		$renderer = $this->renderer($this->temporal($placeholders));
		(new \ReflectionProperty(RenderObject::class, 'schemasCache'))->setValue($renderer, ['7' => $this->caseSchema()]);
		$listed = new ObjectEntity();
		$listed->setSchema('7');
		$listed->setObject(['dueAt' => (new DateTimeImmutable('+10 days'))->format('Y-m-d'), 'daysRemaining' => 99, 'isOverdue' => true]);
		$orphan = new ObjectEntity();
		$orphan->setObject(['daysRemaining' => 99]);
		$rows = [$listed, $orphan, ['daysRemaining' => 99]];

		$renderer->applyTemporalValuesToRows($rows);

		$this->assertLessThan(99, $listed->getObject()['daysRemaining']);
		$this->assertFalse($listed->getObject()['isOverdue']);
		$this->assertSame(99, $orphan->getObject()['daysRemaining']);
		$this->assertSame(['daysRemaining' => 99], $rows[2]);
	}//end testAListRowCarriesTheSameValueAsARead()
}//end class
