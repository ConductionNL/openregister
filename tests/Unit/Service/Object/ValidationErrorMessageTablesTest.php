<?php

/**
 * The tables ValidationErrorMessages reads from validation-error-messages.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ValidationErrorMessages;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use stdClass;

/**
 * @spec exclude refactor: the tables moved out of ValidationErrorMessages unchanged, no capability of their own
 */
class ValidationErrorMessageTablesTest extends TestCase {

	/**
	 * Read one table through the class's own reader.
	 *
	 * @param string $name The table.
	 *
	 * @return array<array-key, mixed> The table.
	 */
	private static function table(string $name): array {
		$reader = new ReflectionMethod(ValidationErrorMessages::class, 'table');

		return $reader->invoke(null, $name);
	}

	public function testTheSimpleMessagesCoverTheFourKeywordsWithTheirArgumentAndDefault(): void {
		$messages = self::table('simpleMessages');

		$this->assertSame(['format', 'minimum', 'maximum', 'pattern'], array_keys($messages));
		$this->assertSame(['min', 0], array_slice($messages['minimum'], 0, 2));
		$this->assertSame(['pattern', 'unknown'], array_slice($messages['pattern'], 0, 2));
		foreach ($messages as $keyword => [, , $template]) {
			$this->assertSame(3, substr_count($template, '%s'), $keyword);
		}
	}

	public function testTheEmptyValuesKeepTheirPhpTypes(): void {
		$empty = self::table('emptyValueMessages');

		$this->assertSame('', $empty['string'][0]);
		$this->assertSame([], $empty['object'][0]);
		$this->assertSame([], $empty['array'][0]);
	}

	public function testEveryPhpTypeIsNamedByItsJsonType(): void {
		$messages = new ValidationErrorMessages();

		$this->assertSame('string', $messages->valueType('x'));
		$this->assertSame('integer', $messages->valueType(3));
		$this->assertSame('number', $messages->valueType(1.5));
		$this->assertSame('boolean', $messages->valueType(true));
		$this->assertSame('array', $messages->valueType([1]));
		$this->assertSame('object', $messages->valueType(new stdClass()));
		$this->assertSame('null', $messages->valueType(null));
	}
}
