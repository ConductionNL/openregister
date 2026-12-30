<?php

/**
 * ImportedSchemaComparison: a declared configuration read as the configuration check would store it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\SchemaConfigurationCheckInterface;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaComparison;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\ImportedSchemaComparison::class)]
class ImportedSchemaComparisonAsStoredTest extends TestCase {

	/**
	 * The declared configuration as stored.
	 *
	 * @param SchemaConfigurationCheckInterface $check    The check.
	 * @param array<string, mixed>              $declared The declared configuration.
	 *
	 * @return array<string, mixed> The configuration as stored.
	 */
	private static function asStored(SchemaConfigurationCheckInterface $check, array $declared): array {
		return (new ReflectionMethod(ImportedSchemaComparison::class, 'asStored'))->invoke(new ImportedSchemaComparison($check), $declared);
	}//end asStored()

	/**
	 * The check's normalised value replaces each declared key it returns; others stay.
	 *
	 * @return void
	 */
	public function testTheNormalisedValuesReplaceTheDeclaredOnes(): void {
		$check = $this->createMock(SchemaConfigurationCheckInterface::class);
		$check->expects($this->once())->method('checked')->willReturn(['objectNameField' => 'title', 'added' => 'x']);

		$this->assertSame(
			['objectNameField' => 'title', 'kept' => 1],
			self::asStored($check, ['objectNameField' => ' title ', 'kept' => 1])
		);
	}//end testTheNormalisedValuesReplaceTheDeclaredOnes()

	/**
	 * A check that refuses the configuration leaves it as declared.
	 *
	 * @return void
	 */
	public function testARefusingCheckLeavesTheDeclaredValues(): void {
		$check = $this->createMock(SchemaConfigurationCheckInterface::class);
		$check->method('checked')->willThrowException(new RuntimeException('invalid'));

		$this->assertSame(['objectNameField' => ' title '], self::asStored($check, ['objectNameField' => ' title ']));
	}//end testARefusingCheckLeavesTheDeclaredValues()
}//end class
