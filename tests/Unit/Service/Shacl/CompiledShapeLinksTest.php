<?php

/**
 * CompiledShapeLinks: sibling qualified value shapes and the predicates a closed shape allows.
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

use OCA\OpenRegister\Service\Shacl\CompiledShapeLinks;
use OCA\OpenRegister\Service\Shacl\Constraint\ClosedConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\QualifiedCountConstraint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for CompiledShapeLinks.
 */
#[CoversClass(CompiledShapeLinks::class)]
final class CompiledShapeLinksTest extends TestCase {

	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * A compiled shape with these constraints, property shapes and path predicate.
	 *
	 * @param list<array{0: string, 1: array<string, mixed>}> $constraints The constraints.
	 * @param list<string>                                    $properties  The property shape ids.
	 * @param string|null                                     $predicate   The path predicate.
	 *
	 * @return array<string, mixed>
	 */
	private function shape(array $constraints, array $properties=[], ?string $predicate=null): array {
		$path = null;
		if ($predicate !== null) {
			$path = ['predicate' => $predicate];
		}

		return ['constraints' => $constraints, 'properties' => $properties, 'path' => $path];
	}//end shape()

	/**
	 * A qualified count constraint with this qualified value shape.
	 *
	 * @param string $shape The qualified value shape id.
	 *
	 * @return array{0: string, 1: array<string, mixed>}
	 */
	private function qualified(string $shape): array {
		return [
			self::SH.'QualifiedMinCountConstraintComponent',
			[
				self::SH.'qualifiedMinCount'   => [['type' => 'literal', 'value' => '1']],
				self::SH.'qualifiedValueShape' => [['type' => 'uri', 'value' => $shape]],
			],
		];
	}//end qualified()

	/**
	 * Each qualified count constraint gets its siblings' qualified value shapes, never its own.
	 *
	 * @return void
	 */
	public function testQualifiedConstraintsGetTheirSiblingsShapes(): void {
		$compiled = [
			'ex:Parent' => $this->shape(constraints: [], properties: ['ex:p1', 'ex:p2', 'ex:p3']),
			'ex:p1'     => $this->shape(constraints: [$this->qualified('ex:A')]),
			'ex:p2'     => $this->shape(constraints: [$this->qualified('ex:B')]),
			'ex:p3'     => $this->shape(constraints: [[self::SH.'MinCountConstraintComponent', [self::SH.'minCount' => []]]]),
		];

		$linked = (new CompiledShapeLinks())->link(compiled: $compiled);

		$this->assertSame([['type' => 'uri', 'value' => 'ex:B']], $linked['ex:p1']['constraints'][0][1][QualifiedCountConstraint::SIBLINGS]);
		$this->assertSame([['type' => 'uri', 'value' => 'ex:A']], $linked['ex:p2']['constraints'][0][1][QualifiedCountConstraint::SIBLINGS]);
		$this->assertArrayNotHasKey(QualifiedCountConstraint::SIBLINGS, $linked['ex:p3']['constraints'][0][1]);
		$this->assertSame([], $linked['ex:Parent']['constraints']);
	}//end testQualifiedConstraintsGetTheirSiblingsShapes()

	/**
	 * A closed constraint gets the predicate paths of its shape's property shapes; others are left alone.
	 *
	 * @return void
	 */
	public function testClosedConstraintGetsThePropertyPredicates(): void {
		$closed   = [self::SH.'ClosedConstraintComponent', [self::SH.'closed' => [['type' => 'literal', 'value' => 'true']]]];
		$other    = [self::SH.'ClassConstraintComponent', [self::SH.'class' => [['type' => 'uri', 'value' => 'ex:C']]]];
		$compiled = [
			'ex:S'  => $this->shape(constraints: [$closed, $other], properties: ['ex:p1', 'ex:p2']),
			'ex:p1' => $this->shape(constraints: [], predicate: 'ex:name'),
			'ex:p2' => $this->shape(constraints: []),
		];

		$linked = (new CompiledShapeLinks())->link(compiled: $compiled);

		$this->assertSame([['type' => 'uri', 'value' => 'ex:name']], $linked['ex:S']['constraints'][0][1][ClosedConstraint::ALLOWED]);
		$this->assertSame($other, $linked['ex:S']['constraints'][1]);
	}//end testClosedConstraintGetsThePropertyPredicates()
}//end class
