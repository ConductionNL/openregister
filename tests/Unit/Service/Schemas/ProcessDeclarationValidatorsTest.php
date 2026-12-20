<?php

/**
 * The factory the schema save's process declaration checks build their
 * validators through
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\BulkJob\ReversibilityAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Calculation\CalculationAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Calculation\PropertyCalculationsInterface;
use OCA\OpenRegister\Service\Decision\ReviewAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleAnnotationValidatorInterface;
use OCA\OpenRegister\Service\Rules\DependentValueValidatorInterface;
use OCA\OpenRegister\Service\Rules\ExpressionDefaultDeclarations;
use OCA\OpenRegister\Service\Rules\ExpressionDefaultResolver;
use OCA\OpenRegister\Service\Schemas\ProcessDeclarationValidators;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each factory method answers a fresh validator of its interface, so one
 * schema save's state never reaches the next; the expression-default refusals
 * come straight from the resolver's declaration check.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
final class ProcessDeclarationValidatorsTest extends TestCase {

	/**
	 * Every factory method with the interface it answers.
	 *
	 * @return array<string, array{0: string, 1: class-string}>
	 */
	public static function factories(): array {
		return [
			'calculation'           => ['calculation', CalculationAnnotationValidatorInterface::class],
			'property calculations' => ['propertyCalculations', PropertyCalculationsInterface::class],
			'lifecycle'             => ['lifecycle', LifecycleAnnotationValidatorInterface::class],
			'reversibility'         => ['reversibility', ReversibilityAnnotationValidatorInterface::class],
			'dependent values'      => ['dependentValues', DependentValueValidatorInterface::class],
			'review'                => ['review', ReviewAnnotationValidatorInterface::class],
		];
	}//end factories()

	/**
	 * A factory answers its interface and a new instance on every call.
	 *
	 * @param string       $method    The factory method.
	 * @param class-string $interface The interface it answers.
	 *
	 * @return void
	 */
	#[DataProvider('factories')]
	public function testEachCallAnswersAFreshValidator(string $method, string $interface): void {
		$first  = ProcessDeclarationValidators::$method();
		$second = ProcessDeclarationValidators::$method();

		$this->assertInstanceOf($interface, $first);
		$this->assertInstanceOf($interface, $second);
		$this->assertNotSame($first, $second);
	}//end testEachCallAnswersAFreshValidator()

	/**
	 * Sound or absent expression defaults are not refused.
	 *
	 * @return void
	 */
	public function testSoundDeclarationsAreNotRefused(): void {
		$properties = [
			'ontvangstdatum' => ['type' => 'string', 'format' => 'date'],
			'termijn'        => [
				'type'                              => 'string',
				ExpressionDefaultResolver::ANNOTATION => ['dateAdd' => [['prop' => 'ontvangstdatum'], 42, 'days']],
			],
			'loose'          => 'not a declaration',
		];

		$this->assertSame([], (new ExpressionDefaultDeclarations())->errors(properties: $properties));
		$this->assertSame([], (new ExpressionDefaultDeclarations())->errors(properties: []));
	}//end testSoundDeclarationsAreNotRefused()

	/**
	 * A malformed expression and an expression beside a literal default are
	 * each refused once, in property order, with their code and the property
	 * named.
	 *
	 * @return void
	 */
	public function testEachUnsoundDeclarationIsRefusedOnceInOrder(): void {
		$refusals = (new ExpressionDefaultDeclarations())->errors(
			properties: [
				'leeg'    => [ExpressionDefaultResolver::ANNOTATION => []],
				'beide'   => [
					'default'                           => 'nu',
					ExpressionDefaultResolver::ANNOTATION => ['prop' => 'ontvangstdatum'],
				],
				'nulDefault' => [
					'default'                           => null,
					ExpressionDefaultResolver::ANNOTATION => ['prop' => 'ontvangstdatum'],
				],
			]
		);

		$this->assertSame(
			[ExpressionDefaultResolver::CODE_MALFORMED, ExpressionDefaultResolver::CODE_TWO_DEFAULTS],
			array_column($refusals, 'code')
		);
		$this->assertStringContainsString('"leeg"', $refusals[0]['message']);
		$this->assertStringContainsString('"beide"', $refusals[1]['message']);
	}//end testEachUnsoundDeclarationIsRefusedOnceInOrder()
}//end class
