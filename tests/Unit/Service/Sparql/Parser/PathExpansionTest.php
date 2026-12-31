<?php

/**
 * Tests how a fixed-length SPARQL property path expands into a basic graph pattern.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sparql\Parser;

use OCA\OpenRegister\Service\Sparql\Parser\PathExpansion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PathExpansion::class)]
final class PathExpansionTest extends TestCase {
	/**
	 * A path node between ?s and ?o.
	 *
	 * @param array<string, mixed> $path The path expression.
	 *
	 * @return array<string, mixed>
	 */
	private static function node(array $path): array {
		return [
			'op' => 'path',
			'subject' => self::variable(name: 's'),
			'path' => $path,
			'object' => self::variable(name: 'o'),
		];
	}//end node()

	/**
	 * A variable term.
	 *
	 * @param string $name The variable name.
	 *
	 * @return array{type: string, value: string}
	 */
	private static function variable(string $name): array {
		return ['type' => 'var', 'value' => $name];
	}//end variable()

	/**
	 * An IRI term.
	 *
	 * @param string $iri The IRI.
	 *
	 * @return array{type: string, value: string}
	 */
	private static function iri(string $iri): array {
		return ['type' => 'iri', 'value' => $iri];
	}//end iri()

	/**
	 * A single link step.
	 *
	 * @param string $iri The predicate IRI.
	 *
	 * @return array<string, mixed>
	 */
	private static function link(string $iri): array {
		return ['op' => 'link', 'iri' => $iri];
	}//end link()

	/**
	 * A single link becomes one triple from subject to object.
	 *
	 * @return void
	 */
	public function testASingleLinkBecomesOneTriple(): void {
		$result = (new PathExpansion())->expand(node: self::node(path: self::link(iri: 'ex:knows')));

		$this->assertSame(
			expected: ['op' => 'bgp', 'triples' => [[self::variable(name: 's'), self::iri(iri: 'ex:knows'), self::variable(name: 'o')]]],
			actual: $result
		);
	}//end testASingleLinkBecomesOneTriple()

	/**
	 * An inverse link swaps subject and object.
	 *
	 * @return void
	 */
	public function testAnInverseLinkSwapsSubjectAndObject(): void {
		$path   = ['op' => 'inv', 'args' => [self::link(iri: 'ex:knows')]];
		$result = (new PathExpansion())->expand(node: self::node(path: $path));

		$this->assertSame(
			expected: [[self::variable(name: 'o'), self::iri(iri: 'ex:knows'), self::variable(name: 's')]],
			actual: $result['triples']
		);
	}//end testAnInverseLinkSwapsSubjectAndObject()

	/**
	 * A sequence a/^b/c chains its steps through fresh variables, with the inverse step reversed.
	 *
	 * @return void
	 */
	public function testASequenceChainsItsStepsThroughFreshVariables(): void {
		$inner = ['op' => 'seq', 'args' => [['op' => 'inv', 'args' => [self::link(iri: 'ex:b')]], self::link(iri: 'ex:c')]];
		$path  = ['op' => 'seq', 'args' => [self::link(iri: 'ex:a'), $inner]];

		$result = (new PathExpansion())->expand(node: self::node(path: $path));

		$this->assertSame(expected: 'bgp', actual: $result['op']);
		$this->assertSame(
			expected: [
				[self::variable(name: 's'), self::iri(iri: 'ex:a'), self::variable(name: 'path:1')],
				[self::variable(name: 'path:2'), self::iri(iri: 'ex:b'), self::variable(name: 'path:1')],
				[self::variable(name: 'path:2'), self::iri(iri: 'ex:c'), self::variable(name: 'o')],
			],
			actual: $result['triples']
		);
	}//end testASequenceChainsItsStepsThroughFreshVariables()

	/**
	 * One expansion never reuses a fresh variable of an earlier path.
	 *
	 * @return void
	 */
	public function testFreshVariablesAreNotReusedAcrossPaths(): void {
		$expansion = new PathExpansion();
		$path      = ['op' => 'seq', 'args' => [self::link(iri: 'ex:a'), self::link(iri: 'ex:b')]];

		$first  = $expansion->expand(node: self::node(path: $path));
		$second = $expansion->expand(node: self::node(path: $path));

		$this->assertSame(expected: self::variable(name: 'path:1'), actual: $first['triples'][0][2]);
		$this->assertSame(expected: self::variable(name: 'path:2'), actual: $second['triples'][0][2]);
	}//end testFreshVariablesAreNotReusedAcrossPaths()

	/**
	 * A path without a fixed length is left as it is: an alternative, a repetition,
	 * a sequence that contains one, and an inverse of anything but a link.
	 *
	 * @return void
	 */
	public function testAPathWithoutAFixedLengthIsLeftAsItIs(): void {
		$alternative = ['op' => 'alt', 'args' => [self::link(iri: 'ex:a'), self::link(iri: 'ex:b')]];
		$paths       = [
			$alternative,
			['op' => 'zeroOrMore', 'args' => [self::link(iri: 'ex:a')]],
			['op' => 'seq', 'args' => [self::link(iri: 'ex:a'), $alternative]],
			['op' => 'seq', 'args' => [$alternative, self::link(iri: 'ex:a')]],
			['op' => 'inv', 'args' => [$alternative]],
		];

		foreach ($paths as $path) {
			$node = self::node(path: $path);
			$this->assertSame(expected: $node, actual: (new PathExpansion())->expand(node: $node), message: json_encode($path));
		}
	}//end testAPathWithoutAFixedLengthIsLeftAsItIs()
}//end class
