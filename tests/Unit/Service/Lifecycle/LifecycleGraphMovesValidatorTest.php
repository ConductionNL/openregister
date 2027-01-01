<?php

/**
 * OpenRegister graph-mode `form`, `sideMoves` and `reopen` declaration checks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMovesValidator;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGraphValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMovesValidator::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleDeclarationForms::class)]
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleGraphMovesCheck::class)]
class LifecycleGraphMovesValidatorTest extends TestCase {

	/**
	 * The case schema.
	 *
	 * @var array<string, mixed>
	 */
	private const SCHEMA = [
		'properties' => [
			'status' => ['type' => 'string'],
			'caseType' => ['type' => 'string'],
			'result' => ['type' => 'string', 'enum' => ['granted', 'refused']],
			'comment' => ['type' => 'string'],
			'deadline' => ['type' => 'string', 'format' => 'date'],
			'suspended' => ['type' => 'boolean'],
		],
	];

	/**
	 * The error codes for a graph block.
	 *
	 * @param array<string, mixed> $graph The graph block.
	 *
	 * @return list<string>
	 */
	private static function codes(array $graph): array {
		return array_column((new LifecycleGraphMovesValidator())->validate(graph: $graph, schema: self::SCHEMA, field: 'status'), 'code');
	}//end codes()

	public function testAFullDeclarationIsValid(): void {
		$this->assertSame(
			[],
			self::codes(
				[
					'form' => ['properties' => ['result', 'comment'], 'required' => ['result'], 'on' => 'final'],
					'sideMoves' => [
						'suspend' => ['field' => 'suspended', 'set' => true, 'label' => 'Opschorten'],
						'resume' => ['field' => 'suspended', 'set' => false],
						'extend' => ['form' => ['properties' => ['deadline'], 'required' => ['deadline']]],
					],
					'reopen' => ['to' => 'first', 'requires' => 'manage', 'form' => ['properties' => ['comment']]],
				]
			)
		);
	}//end testAFullDeclarationIsValid()

	public function testAGraphWithoutExtrasIsValid(): void {
		$this->assertSame([], self::codes(['allowedMoves' => 'forward']));
	}//end testAGraphWithoutExtrasIsValid()

	/**
	 * @return array<string, array{array<string, mixed>, list<string>}>
	 */
	public static function invalidDeclarations(): array {
		return [
			'form without properties' => [['form' => ['required' => ['result']]], ['lifecycle-graph-form-invalid']],
			'form names an undeclared property' => [['form' => ['properties' => ['outcome']]], ['lifecycle-graph-form-invalid']],
			'form names the lifecycle field' => [['form' => ['properties' => ['status']]], ['lifecycle-graph-form-invalid']],
			'required outside the properties' => [['form' => ['properties' => ['comment'], 'required' => ['result']]], ['lifecycle-graph-form-invalid']],
			'required not a list' => [['form' => ['properties' => ['comment'], 'required' => 'comment']], ['lifecycle-graph-form-invalid']],
			'form on neither any nor final' => [['form' => ['properties' => ['comment'], 'on' => 'first']], ['lifecycle-graph-form-invalid']],
			'side moves as a list' => [['sideMoves' => [['field' => 'suspended', 'set' => true]]], ['lifecycle-graph-sidemove-invalid']],
			'side move named reopen' => [['sideMoves' => ['reopen' => ['field' => 'suspended', 'set' => true]]], ['lifecycle-graph-sidemove-invalid']],
			'side move named like a graph move' => [['sideMoves' => ['move-to-x' => ['field' => 'suspended', 'set' => true]]], ['lifecycle-graph-sidemove-invalid']],
			'side move with neither field nor form' => [['sideMoves' => ['nudge' => ['label' => 'Nudge']]], ['lifecycle-graph-sidemove-invalid']],
			'side move on the lifecycle field' => [['sideMoves' => ['skip' => ['field' => 'status', 'set' => true]]], ['lifecycle-graph-sidemove-invalid']],
			'side move set not a boolean' => [['sideMoves' => ['suspend' => ['field' => 'suspended', 'set' => 'yes']]], ['lifecycle-graph-sidemove-invalid']],
			'side move with an empty label' => [['sideMoves' => ['suspend' => ['field' => 'suspended', 'set' => true, 'label' => '']]], ['lifecycle-graph-sidemove-invalid']],
			'side move with a bad form' => [['sideMoves' => ['extend' => ['form' => ['properties' => ['nope']]]]], ['lifecycle-graph-form-invalid']],
			'reopen not an object' => [['reopen' => true], ['lifecycle-graph-reopen-invalid']],
			'reopen to a list' => [['reopen' => ['to' => ['a', 'b']]], ['lifecycle-graph-reopen-invalid']],
			'reopen requires nothing' => [['reopen' => ['requires' => ' ']], ['lifecycle-graph-reopen-invalid']],
		];
	}//end invalidDeclarations()

	/**
	 * @param array<string, mixed> $graph    The graph block.
	 * @param list<string>         $expected The error codes.
	 */
	#[DataProvider('invalidDeclarations')]
	public function testAnInvalidDeclarationIsRefused(array $graph, array $expected): void {
		$this->assertSame($expected, self::codes($graph));
	}//end testAnInvalidDeclarationIsRefused()

	public function testASideMoveThatIsNotAnObjectIsNamed(): void {
		$errors = (new LifecycleGraphMovesValidator())->validate(graph: ['sideMoves' => ['suspend' => 'yes']], schema: self::SCHEMA, field: 'status');

		$this->assertSame(
			[['code' => 'lifecycle-graph-sidemove-invalid', 'message' => 'x-openregister-lifecycle.graph.sideMoves "suspend" must be an object.']],
			$errors
		);
	}//end testASideMoveThatIsNotAnObjectIsNamed()

	public function testAFormPropertyThatIsNotAStringIsShownByItsType(): void {
		$errors = (new LifecycleGraphMovesValidator())->validate(graph: ['form' => ['properties' => [42]]], schema: self::SCHEMA, field: 'status');

		$this->assertSame('lifecycle-graph-form-invalid', $errors[0]['code']);
		$this->assertStringContainsString('property "integer" is not declared', $errors[0]['message']);
	}//end testAFormPropertyThatIsNotAStringIsShownByItsType()

	public function testEveryErrorKeepsItsMessageAndOrder(): void {
		$graph = [
			'form' => ['properties' => ['comment', 'status', 7, 'nope'], 'required' => ['result', 3, 'comment'], 'on' => 'never'],
			'sideMoves' => [
				'reopen' => ['field' => 'suspended', 'set' => true],
				'odd' => 5,
				'skip' => ['field' => 'status', 'set' => 'x', 'label' => 7, 'form' => ['properties' => ['deadline'], 'required' => 'deadline']],
				'nudge' => ['label' => 'Nudge'],
				'extend' => ['form' => 'x', 'label' => ''],
			],
			'reopen' => ['to' => '', 'requires' => 5, 'form' => ['properties' => []]],
		];

		$errors = (new LifecycleGraphMovesValidator())->validate(graph: $graph, schema: self::SCHEMA, field: 'status');

		$this->assertSame(
			[
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.form may not name the lifecycle field "status".'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.form property "integer" is not declared in `properties`.'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.form property "nope" is not declared in `properties`.'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.form.required "result" is not one of its `properties`.'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.form.required "integer" is not one of its `properties`.'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.form.on must be one of any|final.'],
				['lifecycle-graph-sidemove-invalid', 'x-openregister-lifecycle.graph.sideMoves "reopen" takes an action name the graph already uses.'],
				['lifecycle-graph-sidemove-invalid', 'x-openregister-lifecycle.graph.sideMoves "odd" must be an object.'],
				['lifecycle-graph-sidemove-invalid', 'x-openregister-lifecycle.graph.sideMoves.skip.field must name a declared property other than the lifecycle field.'],
				['lifecycle-graph-sidemove-invalid', 'x-openregister-lifecycle.graph.sideMoves.skip.set must be true or false.'],
				['lifecycle-graph-sidemove-invalid', 'x-openregister-lifecycle.graph.sideMoves.skip.label must be a non-empty string.'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.sideMoves.skip.form.required must be a list.'],
				['lifecycle-graph-sidemove-invalid', 'x-openregister-lifecycle.graph.sideMoves.nudge must declare a `field` or a `form`.'],
				['lifecycle-graph-sidemove-invalid', 'x-openregister-lifecycle.graph.sideMoves.extend.label must be a non-empty string.'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.sideMoves.extend.form must declare a non-empty `properties` list.'],
				['lifecycle-graph-reopen-invalid', 'x-openregister-lifecycle.graph.reopen.to must be "first", a sibling uuid or a {property: value} filter.'],
				['lifecycle-graph-reopen-invalid', 'x-openregister-lifecycle.graph.reopen.requires must name an action.'],
				['lifecycle-graph-form-invalid', 'x-openregister-lifecycle.graph.reopen.form must declare a non-empty `properties` list.'],
			],
			array_map(static fn (array $error): array => [$error['code'], $error['message']], $errors)
		);
	}//end testEveryErrorKeepsItsMessageAndOrder()

	public function testTheGraphValidatorReportsTheExtras(): void {
		$annotation = [
			'field' => 'status',
			'graph' => [
				'schema' => 'statustype',
				'parentField' => 'caseType',
				'parentFrom' => 'caseType',
				'orderField' => 'order',
				'finalField' => 'isFinal',
				'allowedMoves' => 'forward',
				'reopen' => ['to' => []],
			],
		];

		$codes = array_column((new LifecycleGraphValidator())->validate(annotation: $annotation, schema: self::SCHEMA), 'code');

		$this->assertSame(['lifecycle-graph-reopen-invalid'], $codes);
	}//end testTheGraphValidatorReportsTheExtras()
}//end class
