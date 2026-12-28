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
use OCA\OpenRegister\Middleware\Support\ErrorMessageTemplates;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Middleware\Support\ErrorMessageTemplates
 */
class ErrorMessageTemplatesTest extends TestCase {

	/**
	 * The plain templates come first, then the three object-state ones, then the located ones.
	 *
	 * @return void
	 */
	public function testMatchingOrder(): void {
		$all     = ErrorMessageTemplates::all();
		$located = ErrorMessageTemplates::located();
		$plain   = count($all) - count($located) - 3;

		self::assertSame('Schema "%s" does not offer emergency access', $all[0]);
		self::assertSame(
			[ObjectStateWriteException::ARCHIVED_TEMPLATE, ObjectStateWriteException::FROZEN_ON_STATE_TEMPLATE, ObjectStateWriteException::FROZEN_TEMPLATE],
			array_slice($all, $plain, 3)
		);
		self::assertSame($located, array_slice($all, $plain + 3));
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
}//end class
