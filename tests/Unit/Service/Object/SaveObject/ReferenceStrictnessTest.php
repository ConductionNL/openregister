<?php

/**
 * How strictly a reference property's target is checked on save.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ReferenceStrictness.
 */
class ReferenceStrictnessTest extends TestCase {

	/**
	 * The strictness a property declaration resolves to.
	 *
	 * @param array<string, mixed> $property The property definition.
	 * @param string|null          $expected `error`, `warn`, or null for no check.
	 *
	 * @return void
	 */
	#[DataProvider('declarations')]
	public function testTheDeclarationResolvesToAStrictness(array $property, ?string $expected): void {
		$this->assertSame(expected: $expected, actual: (new ReferenceStrictness())->forProperty(property: $property));
	}//end testTheDeclarationResolvesToAStrictness()

	/**
	 * The declarations.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function declarations(): array {
		return [
			'nothing declared' => [['type' => 'string'], null],
			'validateReference false' => [['validateReference' => false], null],
			'validateReference true is an error' => [['validateReference' => true], 'error'],
			'validateReference strict' => [['validateReference' => 'strict'], 'error'],
			'validateReference block' => [['validateReference' => 'BLOCK'], 'error'],
			'validateReference warn' => [['validateReference' => 'Warn'], 'warn'],
			'validateReference unknown word' => [['validateReference' => 'soms'], null],
			'validateReference truthy non-bool' => [['validateReference' => 1], null],
			'strictness warn lowers an error' => [['validateReference' => true, 'validationStrictness' => 'warn'], 'warn'],
			'strictness error raises a warn' => [['validateReference' => 'warn', 'validationStrictness' => 'error'], 'error'],
			'strictness off turns it off' => [['validateReference' => true, 'validationStrictness' => 'OFF'], null],
			'strictness unknown keeps the configured level' => [['validateReference' => 'warn', 'validationStrictness' => 'maybe'], 'warn'],
			'strictness alone checks nothing' => [['validationStrictness' => 'error'], null],
		];
	}//end declarations()
}//end class
