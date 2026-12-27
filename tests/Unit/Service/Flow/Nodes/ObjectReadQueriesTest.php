<?php

/**
 * Unit tests for ObjectReadQueries.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadQueries;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRun;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * One item's query: the run's register and schema, rendered filters, limit and page offset.
 */
final class ObjectReadQueriesTest extends TestCase {

	/**
	 * The builder under test, with a pass-through translator.
	 *
	 * @return ObjectReadQueries
	 */
	private function queries(): ObjectReadQueries {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args=[]): string => vsprintf($text, $args));

		return new ObjectReadQueries(presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class)));
	}//end queries()

	/**
	 * A run over one register and schema with the given step configuration.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return ObjectReadRun
	 */
	private function aRun(array $config): ObjectReadRun {
		return new ObjectReadRun(
			step: new NodeInvocation(items: [[]], config: $config, context: []),
			owner: $this->createMock(IUser::class),
			register: new Register(),
			schema: new Schema()
		);
	}//end aRun()

	public function testTheQueryCarriesTheRunsTargetsAndTheFiltersRenderedFromTheItem(): void {
		$run   = $this->aRun(config: ['filters' => ['repo' => '{{repo}}']]);
		$query = $this->queries()->queryFor(run: $run, json: ['repo' => 'hydra']);

		$this->assertSame($run->register, $query->register);
		$this->assertSame($run->schema, $query->schema);
		$this->assertSame(['repo' => 'hydra'], $query->filters);
		$this->assertSame(100, $query->page->limit);
		$this->assertSame(0, $query->page->offset);
	}//end testTheQueryCarriesTheRunsTargetsAndTheFiltersRenderedFromTheItem()

	public function testALimitIsCappedAndANonPositiveOneFallsBackToTheDefault(): void {
		$this->assertSame(1000, $this->queries()->queryFor(run: $this->aRun(config: ['limit' => 5000]), json: [])->page->limit);
		$this->assertSame(100, $this->queries()->queryFor(run: $this->aRun(config: ['limit' => 0]), json: [])->page->limit);
		$this->assertSame(7, $this->queries()->queryFor(run: $this->aRun(config: ['limit' => 7]), json: [])->page->limit);
	}//end testALimitIsCappedAndANonPositiveOneFallsBackToTheDefault()

	public function testAPagedReadStartsAtTheRepeatPassTimesThePageSize(): void {
		$json = ['iteration' => ['index' => 3]];

		$this->assertSame(30, $this->queries()->queryFor(run: $this->aRun(config: ['paged' => true, 'limit' => 10]), json: $json)->page->offset);
		$this->assertSame(0, $this->queries()->queryFor(run: $this->aRun(config: ['limit' => 10]), json: $json)->page->offset);
	}//end testAPagedReadStartsAtTheRepeatPassTimesThePageSize()

	public function testAFilterThatRendersEmptyIsRefusedByItsPlaceholder(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('repo resolved to nothing on this item');

		$this->queries()->queryFor(run: $this->aRun(config: ['filters' => ['title' => 'lock {{repo}}']]), json: []);
	}//end testAFilterThatRendersEmptyIsRefusedByItsPlaceholder()
}//end class
