<?php

/**
 * SearchFieldTerms: a field word inside a phrase, an empty field value, and a dangling trailing AND.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Search\SearchFieldSchema;
use OCA\OpenRegister\Service\Search\SearchFieldTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchFieldTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchFieldTermsResult::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SearchTermSyntaxException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchFieldSchema::class)]
final class SearchFieldTermsEdgeTest extends TestCase {

	private const PROPERTIES = ['status' => ['type' => 'string'], 'title' => ['type' => 'string']];

	/**
	 * A name:value word inside a quoted phrase is part of the phrase, not a field term.
	 *
	 * @return void
	 */
	public function testAFieldWordInsideAPhraseStaysInTheTerm(): void {
		$result = (new SearchFieldTerms())->split('"a status:open b" fiets', new SearchFieldSchema(properties: self::PROPERTIES, language: null));

		$this->assertSame([], $result->filters);
		$this->assertSame('"a status:open b" fiets', $result->remaining);
	}//end testAFieldWordInsideAPhraseStaysInTheTerm()

	/**
	 * A field term with an empty quoted value is refused.
	 *
	 * @return void
	 */
	public function testAnEmptyFieldValueIsRefused(): void {
		try {
			(new SearchFieldTerms())->split('fiets status:""', new SearchFieldSchema(properties: self::PROPERTIES, language: null));
			$this->fail('An empty field value was accepted.');
		} catch (SearchTermSyntaxException $e) {
			$this->assertSame("The field 'status' needs a value", $e->getReason());
			$this->assertSame(7, $e->getPosition());
		}
	}//end testAnEmptyFieldValueIsRefused()

	/**
	 * An AND left at the end once its field term is taken out is dropped.
	 *
	 * @return void
	 */
	public function testATrailingAndIsDropped(): void {
		$result = (new SearchFieldTerms())->split('fiets AND status:open', new SearchFieldSchema(properties: self::PROPERTIES, language: null));

		$this->assertSame(['status' => 'open'], $result->filters);
		$this->assertSame('fiets', $result->remaining);
	}//end testATrailingAndIsDropped()
}//end class
