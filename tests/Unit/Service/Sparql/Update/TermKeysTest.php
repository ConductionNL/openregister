<?php

/**
 * Unit tests for the TermKeys trait.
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

use OCA\OpenRegister\Db\MagicMapper\PredicateMap;
use OCA\OpenRegister\Service\Sparql\Update\TermKeys;
use PHPUnit\Framework\TestCase;

/**
 * Grouping keys, refusal labels and the type test of update terms.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class TermKeysTest extends TestCase {

	/**
	 * An object exposing the trait's helpers.
	 *
	 * @return object
	 */
	private static function keys(): object {
		return new class {
			use TermKeys;

			/**
			 * @param array<int,array<string,mixed>> $triple The triple.
			 */
			public function type(array $triple): bool {
				return self::isType(triple: $triple);
			}

			/**
			 * @param array<string,mixed> $term The term.
			 */
			public function groupKey(array $term): string {
				return self::key(term: $term);
			}

			/**
			 * @param array<string,mixed> $term The term.
			 */
			public function refusalLabel(array $term): string {
				return self::label(term: $term);
			}
		};
	}//end keys()

	/**
	 * Blank nodes and IRIs with the same text get different keys and labels.
	 *
	 * @return void
	 */
	public function testBlankNodesAndIrisAreKeptApart(): void {
		$keys = self::keys();

		$this->assertSame(expected: 'bnode a', actual: $keys->groupKey(['type' => 'bnode', 'value' => 'a']));
		$this->assertSame(expected: 'iri a', actual: $keys->groupKey(['type' => 'iri', 'value' => 'a']));
		$this->assertSame(expected: '_:a', actual: $keys->refusalLabel(['type' => 'bnode', 'value' => 'a']));
		$this->assertSame(expected: 'https://x.example/1', actual: $keys->refusalLabel(['type' => 'iri', 'value' => 'https://x.example/1']));
	}//end testBlankNodesAndIrisAreKeptApart()

	/**
	 * Only an rdf:type predicate makes a type triple.
	 *
	 * @return void
	 */
	public function testOnlyRdfTypeIsATypeTriple(): void {
		$keys    = self::keys();
		$subject = ['type' => 'bnode', 'value' => 'a'];
		$object  = ['type' => 'iri', 'value' => 'https://x.example/T'];

		$this->assertTrue(condition: $keys->type([$subject, ['type' => 'iri', 'value' => PredicateMap::RDF_TYPE], $object]));
		$this->assertFalse(condition: $keys->type([$subject, ['type' => 'iri', 'value' => 'https://x.example/p'], $object]));
	}//end testOnlyRdfTypeIsATypeTriple()
}//end class
