<?php

/**
 * Unit tests for Traversal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\Update\Traversal;
use PHPUnit\Framework\TestCase;

/**
 * The walk state of a SPARQL update graph.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class TraversalTest extends TestCase {

	/**
	 * Following a node returns a new walk; the old walk does not see it.
	 *
	 * @return void
	 */
	public function testFollowingANodeLeavesTheOriginalWalkUnchanged(): void {
		$walk     = new Traversal(insert: false, subjects: []);
		$followed = $walk->follow(key: 'bnode a');

		$this->assertTrue(condition: $followed->hasSeen(key: 'bnode a'));
		$this->assertFalse(condition: $followed->hasSeen(key: 'bnode b'));
		$this->assertFalse(condition: $walk->hasSeen(key: 'bnode a'));
		$this->assertFalse(condition: $followed->insert);
	}//end testFollowingANodeLeavesTheOriginalWalkUnchanged()

	/**
	 * A walk hands out a subject's triples, and none for an unknown subject.
	 *
	 * @return void
	 */
	public function testTriplesOfASubject(): void {
		$triple = [['type' => 'bnode', 'value' => 'a'], ['type' => 'iri', 'value' => 'p:x'], ['type' => 'literal', 'value' => '1']];
		$walk   = new Traversal(insert: true, subjects: ['bnode a' => [$triple]]);

		$this->assertSame(expected: [$triple], actual: $walk->triplesOf(key: 'bnode a'));
		$this->assertSame(expected: [], actual: $walk->triplesOf(key: 'bnode z'));
	}//end testTriplesOfASubject()

	/**
	 * As an insert, a delete walk keeps its subjects and the nodes it followed.
	 *
	 * @return void
	 */
	public function testAsInsertKeepsSubjectsAndSeenNodes(): void {
		$triple = [['type' => 'bnode', 'value' => 'a'], ['type' => 'iri', 'value' => 'p:x'], ['type' => 'literal', 'value' => '1']];
		$walk   = (new Traversal(insert: false, subjects: ['bnode a' => [$triple]]))->follow(key: 'bnode a')->asInsert();

		$this->assertTrue(condition: $walk->insert);
		$this->assertTrue(condition: $walk->hasSeen(key: 'bnode a'));
		$this->assertSame(expected: [$triple], actual: $walk->triplesOf(key: 'bnode a'));
	}//end testAsInsertKeepsSubjectsAndSeenNodes()
}//end class
