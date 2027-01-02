<?php

/**
 * Unit test for the sh:uniqueLang constraint component.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl\Constraint;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\UniqueLangConstraint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * With sh:uniqueLang true the component gives one result without a value for
 * every language tag that two or more value nodes share, and none otherwise.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
 */
#[CoversClass(UniqueLangConstraint::class)]
final class UniqueLangConstraintTest extends TestCase {

	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * Runs the component on value nodes.
	 *
	 * @param array<int, Resource|Literal> $values The value nodes.
	 * @param string|null                  $flag   The sh:uniqueLang lexical value, or null for no parameter value.
	 *
	 * @return array<int, Resource|Literal|null>
	 */
	private function resultsOf(array $values, ?string $flag = 'true'): array {
		$graph      = new Graph();
		$focus      = $graph->resource('http://example.org/focus');
		$component  = new UniqueLangConstraint();
		$parameters = [];
		if ($flag !== null) {
			$parameters[self::SH.'uniqueLang'] = [['type' => 'literal', 'value' => $flag]];
		}

		return $component->validate($graph, $focus, $values, $parameters);
	}//end resultsOf()

	/**
	 * The component names its SHACL component IRI and its one parameter.
	 *
	 * @return void
	 */
	public function testNamesItsIriAndParameter(): void {
		$component = new UniqueLangConstraint();

		$this->assertSame(self::SH.'UniqueLangConstraintComponent', $component->iri());
		$this->assertSame([self::SH.'uniqueLang'], $component->parameters());
	}//end testNamesItsIriAndParameter()

	/**
	 * Distinct language tags pass.
	 *
	 * @return void
	 */
	public function testDistinctLanguagesPass(): void {
		$this->assertSame([], $this->resultsOf([new Literal('huis', 'nl'), new Literal('house', 'en')]));
	}//end testDistinctLanguagesPass()

	/**
	 * A shared tag gives one result, compared without regard to case.
	 *
	 * @return void
	 */
	public function testASharedTagGivesOneResultCaseInsensitively(): void {
		$results = $this->resultsOf([new Literal('huis', 'nl'), new Literal('woning', 'NL'), new Literal('house', 'en')]);

		$this->assertSame([null], $results);
	}//end testASharedTagGivesOneResultCaseInsensitively()

	/**
	 * Each shared tag gives its own result, however many values share it.
	 *
	 * @return void
	 */
	public function testEachSharedTagGivesOneResult(): void {
		$results = $this->resultsOf(
			[
				new Literal('a', 'nl'),
				new Literal('b', 'nl'),
				new Literal('c', 'nl'),
				new Literal('d', 'en'),
				new Literal('e', 'en'),
			]
		);

		$this->assertSame([null, null], $results);
	}//end testEachSharedTagGivesOneResult()

	/**
	 * Literals without a language tag and IRIs are not counted.
	 *
	 * @return void
	 */
	public function testUntaggedValuesAreNotCounted(): void {
		$graph = new Graph();

		$this->assertSame([], $this->resultsOf([new Literal('x'), new Literal('y'), $graph->resource('http://example.org/a'), new Literal('z', 'nl')]));
	}//end testUntaggedValuesAreNotCounted()

	/**
	 * A false or missing sh:uniqueLang checks nothing.
	 *
	 * @return void
	 */
	public function testFalseOrMissingFlagChecksNothing(): void {
		$shared = [new Literal('huis', 'nl'), new Literal('woning', 'nl')];

		$this->assertSame([], $this->resultsOf($shared, 'false'));
		$this->assertSame([], $this->resultsOf($shared, null));
		$this->assertSame([null], $this->resultsOf($shared, 'TRUE'));
	}//end testFalseOrMissingFlagChecksNothing()
}//end class
