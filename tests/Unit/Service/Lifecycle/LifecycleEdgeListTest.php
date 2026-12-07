<?php

/**
 * Reading one definition's edge list into lifecycle transitions.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleEdgeList;
use PHPUnit\Framework\TestCase;

/**
 * LifecycleEdgeList::read().
 */
class LifecycleEdgeListTest extends TestCase {

	/**
	 * Dossiq's key names.
	 *
	 * @var array<string, mixed>
	 */
	private const EDGES = [
		'schema' => 'workflowTemplate',
		'match' => ['caseType' => 'caseType'],
		'list' => 'transitions',
		'keys' => ['from' => 'fromStatus', 'to' => 'toStatus', 'authorization' => 'allowedGroups', 'requires' => 'guard'],
	];

	/**
	 * A JSON-encoded list with custom keys becomes static transitions keyed by edge id.
	 */
	public function testJsonEncodedListWithCustomKeys(): void {
		$definition = ['transitions' => json_encode([
			['id' => 'start', 'fromStatus' => 'ontvangen', 'toStatus' => 'in-behandeling', 'label' => 'Start', 'allowedGroups' => ['behandelaars']],
			['id' => 'reject', 'fromStatus' => 'ontvangen', 'toStatus' => 'buiten-behandeling', 'guard' => 'dossiq.reason', 'actions' => [['action' => 'notify']]],
		])];

		$result = (new LifecycleEdgeList())->read(definition: $definition, edges: self::EDGES);

		$this->assertSame([], $result['skipped']);
		$this->assertSame(
			[
				'start' => ['from' => 'ontvangen', 'to' => 'in-behandeling', 'label' => 'Start', 'authorization' => ['behandelaars']],
				'reject' => ['from' => 'ontvangen', 'to' => 'buiten-behandeling', 'requires' => 'dossiq.reason', 'actions' => [['action' => 'notify']]],
			],
			$result['transitions']
		);
	}

	/**
	 * Defaults fill the keys an edge does not set and never override one it sets.
	 */
	public function testDefaultsFillOnlyWhatTheEdgeLeavesOut(): void {
		$definition = ['transitions' => json_encode([
			['id' => 'start', 'fromStatus' => 'a', 'toStatus' => 'b'],
			['id' => 'own', 'fromStatus' => 'a', 'toStatus' => 'c', 'guard' => 'own.guard'],
		])];
		$edges = self::EDGES + ['defaults' => ['requires' => 'app.guard', 'actions' => [['action' => 'app.effects']]]];

		$result = (new LifecycleEdgeList())->read(definition: $definition, edges: $edges);

		$this->assertSame(
			[
				'start' => ['from' => 'a', 'to' => 'b', 'requires' => 'app.guard', 'actions' => [['action' => 'app.effects']]],
				'own' => ['from' => 'a', 'to' => 'c', 'requires' => 'own.guard', 'actions' => [['action' => 'app.effects']]],
			],
			$result['transitions']
		);
	}

	/**
	 * Inputs are an edge key: the default fills an edge without them, an edge's own list wins.
	 */
	public function testInputsComeFromTheEdgeOrTheDefaults(): void {
		$definition = ['transitions' => [
			['id' => 'start', 'fromStatus' => 'a', 'toStatus' => 'b'],
			['id' => 'close', 'fromStatus' => 'b', 'toStatus' => 'c', 'inputs' => [['field' => 'result', 'required' => true]]],
		]];
		$edges = self::EDGES + ['defaults' => ['inputs' => [['field' => 'comment']]]];

		$result = (new LifecycleEdgeList())->read(definition: $definition, edges: $edges);

		$this->assertSame(
			[
				'start' => ['from' => 'a', 'to' => 'b', 'inputs' => [['field' => 'comment']]],
				'close' => ['from' => 'b', 'to' => 'c', 'inputs' => [['field' => 'result', 'required' => true]]],
			],
			$result['transitions']
		);
	}

	/**
	 * An array list with default keys is read as is.
	 */
	public function testArrayListWithDefaultKeys(): void {
		$definition = ['moves' => [['id' => 'go', 'from' => ['a', 'b'], 'to' => 'c']]];

		$result = (new LifecycleEdgeList())->read(definition: $definition, edges: ['list' => 'moves']);

		$this->assertSame(['go' => ['from' => ['a', 'b'], 'to' => 'c']], $result['transitions']);
	}

	/**
	 * An edge without an id is keyed by its position.
	 */
	public function testEdgeWithoutIdIsKeyedByPosition(): void {
		$definition = ['moves' => [['from' => 'a', 'to' => 'b'], ['id' => 7, 'from' => 'b', 'to' => 'c']]];

		$result = (new LifecycleEdgeList())->read(definition: $definition, edges: ['list' => 'moves']);

		$this->assertSame(['edge-0', '7'], array_map('strval', array_keys($result['transitions'])));
	}

	/**
	 * A broken edge is skipped and reported; the good ones stay.
	 */
	public function testBrokenEdgesAreSkippedAndReported(): void {
		$definition = ['moves' => [
			['id' => 'no-to', 'from' => 'a'],
			'not an edge',
			['id' => 'ok', 'from' => 'a', 'to' => 'b'],
			['id' => 'ok', 'from' => 'b', 'to' => 'c'],
			['id' => 'to-list', 'from' => 'a', 'to' => ['b']],
		]];

		$result = (new LifecycleEdgeList())->read(definition: $definition, edges: ['list' => 'moves']);

		$this->assertSame(['ok'], array_keys($result['transitions']));
		$this->assertSame([0, 1, 3, 4], $result['skipped']);
	}

	/**
	 * A list that is missing or not a list yields no transitions.
	 */
	public function testUnreadableListYieldsNothing(): void {
		$reader = new LifecycleEdgeList();

		foreach ([[], ['moves' => 'not json'], ['moves' => '{"a":1}'], ['moves' => ['x' => ['from' => 'a', 'to' => 'b']]]] as $definition) {
			$this->assertSame(['transitions' => [], 'skipped' => []], $reader->read(definition: $definition, edges: ['list' => 'moves']));
		}
	}
}
