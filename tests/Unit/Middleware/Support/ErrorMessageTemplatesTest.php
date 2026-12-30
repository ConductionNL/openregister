<?php

/**
 * ErrorMessageTemplatesTest: the refusal templates are read in matching order from their file.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Middleware\Support\ErrorMessageTemplates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Middleware\Support\ErrorMessageTemplates::class)]
class ErrorMessageTemplatesTest extends TestCase {

	/**
	 * The plain templates come first, then the five exception constants, then the located ones.
	 *
	 * @return void
	 */
	public function testMatchingOrder(): void {
		$all     = ErrorMessageTemplates::all();
		$located = ErrorMessageTemplates::located();
		$plain   = count($all) - count($located) - 5;

		self::assertSame('Schema "%s" does not offer emergency access', $all[0]);
		self::assertSame(
			[
				SchemaImportException::UNKNOWN_REFERENCE_TEMPLATE,
				SchemaImportException::UNDETECTABLE_DIALECT_TEMPLATE,
				ObjectStateWriteException::ARCHIVED_TEMPLATE,
				ObjectStateWriteException::FROZEN_ON_STATE_TEMPLATE,
				ObjectStateWriteException::FROZEN_TEMPLATE,
			],
			array_slice($all, $plain, 5)
		);
		self::assertSame($located, array_slice($all, $plain + 5));
		self::assertSame("Invalid authorization action '%s' in %s. Must be one of: %s", $located[0]);
	}//end testMatchingOrder()

	/**
	 * Every template is a sentence with at least one `%s`.
	 *
	 * @return void
	 */
	public function testEveryTemplateCarriesAValue(): void {
		$all = ErrorMessageTemplates::all();

		self::assertGreaterThan(300, count($all));
		foreach ($all as $template) {
			self::assertStringContainsString('%s', $template, $template);
		}
	}//end testEveryTemplateCarriesAValue()

	/**
	 * Every `*_TEMPLATE` constant an exception under lib/Exception declares is matched, exactly once.
	 *
	 * An exception that builds its message from a template the middleware does not list would answer
	 * untranslated; a copy of the sentence in the JSON file beside the constant would drift from it.
	 *
	 * @return void
	 */
	public function testEveryExceptionTemplateConstantIsMatchedOnce(): void {
		$all   = ErrorMessageTemplates::all();
		$found = 0;
		foreach (glob(__DIR__.'/../../../../lib/Exception/*.php') as $file) {
			$class = 'OCA\\OpenRegister\\Exception\\'.basename($file, '.php');
			if (class_exists($class) === false && interface_exists($class) === false) {
				continue;
			}

			foreach ((new ReflectionClass($class))->getReflectionConstants() as $constant) {
				if (str_ends_with($constant->getName(), '_TEMPLATE') === false || $constant->getDeclaringClass()->getName() !== $class) {
					continue;
				}

				$found++;
				$template = (string) $constant->getValue();
				self::assertContains($template, $all, $class.'::'.$constant->getName());
				self::assertCount(1, array_keys($all, $template, true), $class.'::'.$constant->getName().' is listed twice');
			}
		}

		self::assertGreaterThanOrEqual(5, $found);
	}//end testEveryExceptionTemplateConstantIsMatchedOnce()
}//end class
