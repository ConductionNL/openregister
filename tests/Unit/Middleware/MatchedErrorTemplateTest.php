<?php

/**
 * Unit tests for MatchedErrorTemplate: which values of a template sit between quotes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Middleware
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\MatchedErrorTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A value right after `'` or `"` is quoted; any other value is not.
 */
#[CoversClass(\OCA\OpenRegister\Middleware\MatchedErrorTemplate::class)]
class MatchedErrorTemplateTest extends TestCase {

	/**
	 * The match keeps its template and values.
	 *
	 * @return void
	 */
	public function testCarriesTemplateAndValues(): void {
		$matched = new MatchedErrorTemplate(template: 'No access to %s', values: ['schema']);

		$this->assertSame(expected: 'No access to %s', actual: $matched->template);
		$this->assertSame(expected: ['schema'], actual: $matched->values);
	}//end testCarriesTemplateAndValues()

	/**
	 * Single and double quotes before a value mark it quoted; a space does not.
	 *
	 * @return void
	 */
	public function testQuotedValuesFollowAQuote(): void {
		$matched = new MatchedErrorTemplate(template: "Property '%s' of \"%s\" in %s", values: ['a', 'b', 'c']);

		$this->assertTrue(condition: $matched->isQuoted(index: 0));
		$this->assertTrue(condition: $matched->isQuoted(index: 1));
		$this->assertFalse(condition: $matched->isQuoted(index: 2));
	}//end testQuotedValuesFollowAQuote()

	/**
	 * A value at the very start of the template is not quoted.
	 *
	 * @return void
	 */
	public function testValueAtTheStartIsNotQuoted(): void {
		$matched = new MatchedErrorTemplate(template: '%s is required', values: ['x']);

		$this->assertFalse(condition: $matched->isQuoted(index: 0));
	}//end testValueAtTheStartIsNotQuoted()
}//end class
