<?php

/**
 * PropertyPath: SHACL property paths compiled from Turtle and evaluated.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use InvalidArgumentException;
use OCA\OpenRegister\Service\Shacl\PathCompiler;
use OCA\OpenRegister\Service\Shacl\PathLimitExceededException;
use OCA\OpenRegister\Service\Shacl\PathWalker;
use OCA\OpenRegister\Service\Shacl\PropertyPath;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every path kind reaches what the SHACL recommendation says, and a cyclic
 * graph trips the caps instead of running on.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.3
 */
#[CoversClass(PropertyPath::class)]
#[CoversClass(PathCompiler::class)]
#[CoversClass(PathWalker::class)]
#[CoversClass(PathLimitExceededException::class)]
final class PropertyPathTest extends TestCase {

	private const PREFIXES = "@prefix sh: <http://www.w3.org/ns/shacl#> .\n@prefix ex: <http://example.org/> .\n"
		."@prefix rdf: <http://www.w3.org/1999/02/22-rdf-syntax-ns#> .\n";

	/**
	 * A small family: a has child b, b has children c and d, c has name "C".
	 */
	private const DATA = self::PREFIXES.<<<'TTL'
ex:a ex:child ex:b .
ex:b ex:child ex:c , ex:d .
ex:c ex:name "C" .
ex:d ex:nick "D" .
TTL;

	/**
	 * Parse Turtle into a graph.
	 *
	 * @param string $turtle The document.
	 *
	 * @return Graph
	 */
	private function graph(string $turtle): Graph {
		$graph = new Graph();
		$graph->parse($turtle, 'turtle');

		return $graph;
	}//end graph()

	/**
	 * Compile the path of ex:shape and evaluate it from a focus node.
	 *
	 * @param string $path  The Turtle of the sh:path object.
	 * @param string $focus The focus node's local name.
	 * @param string $data  The data graph.
	 *
	 * @return array<int, string> The value nodes, as local names or literal values.
	 */
	private function reach(string $path, string $focus, string $data=self::DATA): array {
		$shapes   = $this->graph(self::PREFIXES.'ex:shape sh:path '.$path.' .');
		$paths    = new PropertyPath();
		$compiled = $paths->compile($shapes, $shapes->get('http://example.org/shape', '<http://www.w3.org/ns/shacl#path>'));
		$graph    = $this->graph($data);

		return array_map(
			static fn (Resource|Literal $node): string => $node instanceof Resource ? str_replace('http://example.org/', '', $node->getUri()) : (string)$node->getValue(),
			$paths->over(data: $graph)->values(focus: $graph->resource('http://example.org/'.$focus), path: $compiled)
		);
	}//end reach()

	/**
	 * Each path kind with its focus node and the value nodes it reaches.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<int, string>}>
	 */
	public static function paths(): array {
		return [
			'a predicate'                 => ['ex:child', 'b', ['c', 'd']],
			'an inverse predicate'        => ['[ sh:inversePath ex:child ]', 'c', ['b']],
			'a sequence'                  => ['( ex:child ex:child )', 'a', ['c', 'd']],
			'a sequence ending on values' => ['( ex:child ex:name )', 'b', ['C']],
			'an alternative'              => ['[ sh:alternativePath ( ex:name ex:nick ) ]', 'c', ['C']],
			'an alternative of children'  => ['( ex:child [ sh:alternativePath ( ex:name ex:nick ) ] )', 'b', ['C', 'D']],
			'zero or more'                => ['[ sh:zeroOrMorePath ex:child ]', 'a', ['a', 'b', 'c', 'd']],
			'one or more'                 => ['[ sh:oneOrMorePath ex:child ]', 'a', ['b', 'c', 'd']],
			'zero or one'                 => ['[ sh:zeroOrOnePath ex:child ]', 'a', ['a', 'b']],
			'the inverse of a sequence'   => ['[ sh:inversePath ( ex:child ex:child ) ]', 'd', ['a']],
			'inverse one or more'         => ['[ sh:oneOrMorePath [ sh:inversePath ex:child ] ]', 'd', ['b', 'a']],
			'a list wins over a path key'  => ['[ rdf:first ex:child ; rdf:rest ( ex:child ) ; sh:inversePath ex:child ]', 'a', ['c', 'd']],
			'nothing from a leaf'         => ['ex:child', 'd', []],
		];
	}//end paths()

	/**
	 * A compiled path reaches exactly the value nodes the recommendation names.
	 *
	 * @param string             $path     The Turtle of the path.
	 * @param string             $focus    The focus node.
	 * @param array<int, string> $expected The value nodes.
	 *
	 * @return void
	 */
	#[DataProvider('paths')]
	public function testAPathReachesItsValueNodes(string $path, string $focus, array $expected): void {
		$this->assertSame($expected, $this->reach($path, $focus));
	}//end testAPathReachesItsValueNodes()

	/**
	 * A repeating path over a cycle ends, and each node comes once.
	 *
	 * @return void
	 */
	public function testACycleEndsWithEachNodeOnce(): void {
		$cycle = self::PREFIXES.'ex:a ex:next ex:b . ex:b ex:next ex:c . ex:c ex:next ex:a .';

		$this->assertSame(['b', 'c', 'a'], $this->reach('[ sh:oneOrMorePath ex:next ]', 'a', $cycle));
	}//end testACycleEndsWithEachNodeOnce()

	/**
	 * A path that reaches more than the value-node cap fails closed.
	 *
	 * @return void
	 */
	public function testThePathCapFailsClosed(): void {
		$wide = self::PREFIXES;
		for ($n = 0; $n <= PropertyPath::VALUE_CAP; $n++) {
			$wide .= 'ex:a ex:has ex:n'.$n." .\n";
		}

		try {
			$this->reach('ex:has', 'a', $wide);
			$this->fail('A path past the cap must be refused.');
		} catch (PathLimitExceededException $limit) {
			$this->assertSame(['value nodes per path', 2000, 'shacl_limits_exceeded'], [$limit->limit, $limit->cap, PathLimitExceededException::ERROR_CODE]);
		}
	}//end testThePathCapFailsClosed()

	/**
	 * A path node that is no path is refused when it is compiled.
	 *
	 * @return void
	 */
	public function testAMalformedPathIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->reach('( ex:child )', 'a');
	}//end testAMalformedPathIsRefused()
	/**
	 * A path list longer than the nesting cap, a cyclic list and a list that
	 * does not end in rdf:nil are refused, never compiled as far as they go.
	 *
	 * @return void
	 */
	public function testAnOverlongCyclicOrOpenListIsRefused(): void {
		$members = static fn (int $count): string => '( '.implode(' ', array_map(static fn (int $n): string => 'ex:p'.$n, range(1, $count))).' )';
		$shapes  = $this->graph(self::PREFIXES.'ex:shape sh:path '.$members(32).' .');
		$path    = (new PropertyPath())->compile($shapes, $shapes->get('http://example.org/shape', '<http://www.w3.org/ns/shacl#path>'));
		$this->assertCount(32, $path['sequence'], 'a list of exactly the cap compiles whole');

		$rdf    = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#';
		$lists  = [
			'more than 32 members'   => $members(33),
			'is cyclic'              => '_:l1 . _:l1 <'.$rdf.'first> ex:a ; <'.$rdf.'rest> _:l2 . _:l2 <'.$rdf.'first> ex:b ; <'.$rdf.'rest> _:l1',
			'does not end in rdf:nil' => '_:l1 . _:l1 <'.$rdf.'first> ex:a ; <'.$rdf.'rest> _:l2 . _:l2 <'.$rdf.'first> ex:b',
		];
		foreach ($lists as $reason => $list) {
			try {
				$this->reach($list, 'a');
				$this->fail('A path list that '.$reason.' was compiled.');
			} catch (InvalidArgumentException $refusal) {
				$this->assertStringContainsString($reason, $refusal->getMessage());
			}
		}
	}//end testAnOverlongCyclicOrOpenListIsRefused()

	/**
	 * A path nested deeper than the cap is refused; one at the cap compiles.
	 *
	 * @return void
	 */
	public function testAPathNestedDeeperThanTheCapIsRefused(): void {
		$nested = static fn (int $levels): string => str_repeat('[ sh:inversePath ', $levels).'ex:child'.str_repeat(' ]', $levels);
		$shapes = $this->graph(self::PREFIXES.'ex:shape sh:path '.$nested(32).' .');
		$path   = (new PropertyPath())->compile($shapes, $shapes->get('http://example.org/shape', '<http://www.w3.org/ns/shacl#path>'));
		$this->assertArrayHasKey('inverse', $path, 'a path nested exactly to the cap compiles');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A property path nests deeper than 32 levels.');
		$this->reach($nested(33), 'a');
	}//end testAPathNestedDeeperThanTheCapIsRefused()
}//end class
