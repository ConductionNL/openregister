<?php

/**
 * SearchTermParser refuses a quoted phrase with nothing in it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Search\SearchTermParser;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Search\SearchTermParser
 * @uses   \OCA\OpenRegister\Exception\SearchTermSyntaxException
 * @uses   \OCA\OpenRegister\Service\Search\TokenizeRun
 * @uses   \OCA\OpenRegister\Service\Search\SearchTermNode
 */
final class SearchTermParserEmptyPhraseTest extends TestCase {

	/**
	 * A blank phrase is a syntax error pointing just past its opening quote.
	 *
	 * @return void
	 */
	public function testABlankQuotedPhraseIsRefused(): void {
		try {
			(new SearchTermParser())->parse('fiets "   " OR auto');
			$this->fail('A blank phrase was accepted.');
		} catch (SearchTermSyntaxException $e) {
			$this->assertSame('Empty quoted phrase', $e->getReason());
			$this->assertSame(7, $e->getPosition());
			$this->assertSame('fiets "   " OR auto', $e->getTerm());
		}
	}//end testABlankQuotedPhraseIsRefused()
}//end class
