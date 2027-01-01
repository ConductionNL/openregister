<?php

/**
 * Unit coverage for JsonLdPaginationTerms: the or: terms and the next link.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use OCA\OpenRegister\Service\JsonLd\JsonLdPaginationTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Locks the pagination terms a collection document carries.
 */
#[CoversClass(JsonLdPaginationTerms::class)]
final class JsonLdPaginationTermsTest extends TestCase {

	/**
	 * Each pagination key present in the result is emitted under its or: term.
	 *
	 * @return void
	 */
	public function testThePaginationKeysBecomeOrTerms(): void {
		$document = (new JsonLdPaginationTerms())->applyTo(
			document: ['@graph' => []],
			paginatedResult: ['total' => 50, 'page' => 3, 'pages' => 3, 'limit' => 20]
		);

		$this->assertSame(
			['@graph' => [], 'or:total' => 50, 'or:page' => 3, 'or:pages' => 3, 'or:limit' => 20],
			$document
		);
	}

	/**
	 * A key the result lacks is left out, and a last page has no next link.
	 *
	 * @return void
	 */
	public function testAMissingKeyIsLeftOutAndTheLastPageHasNoNextLink(): void {
		$document = (new JsonLdPaginationTerms())->applyTo(
			document: [],
			paginatedResult: ['page' => 2, 'pages' => 2, '@self' => ['self' => '/api/objects?_page=2']]
		);

		$this->assertSame(['or:page' => 2, 'or:pages' => 2], $document);
	}

	/**
	 * A page before the last gets the request URI with the next page appended.
	 *
	 * @return void
	 */
	public function testTheNextLinkAppendsThePageToTheRequestUri(): void {
		$terms = new JsonLdPaginationTerms();

		$withQuery = $terms->applyTo(document: [], paginatedResult: ['page' => 1, 'pages' => 3, '@self' => ['self' => '/api/objects?limit=5']]);
		$this->assertSame('/api/objects?limit=5&_page=2', $withQuery['or:next']);

		$bare = $terms->applyTo(document: [], paginatedResult: ['page' => 2, 'pages' => 3, '@self' => ['self' => '/api/objects']]);
		$this->assertSame('/api/objects?_page=3', $bare['or:next']);
	}

	/**
	 * Without a request URI, or with non-integer paging, there is no derived link.
	 *
	 * @return void
	 */
	public function testNoNextLinkIsDerivedWithoutAUriOrIntegerPaging(): void {
		$terms = new JsonLdPaginationTerms();

		$this->assertArrayNotHasKey('or:next', $terms->applyTo(document: [], paginatedResult: ['page' => 1, 'pages' => 3]));
		$this->assertArrayNotHasKey('or:next', $terms->applyTo(document: [], paginatedResult: ['page' => 1, 'pages' => 3, '@self' => ['self' => '']]));
		$this->assertArrayNotHasKey('or:next', $terms->applyTo(document: [], paginatedResult: ['page' => '1', 'pages' => '3', '@self' => ['self' => '/x']]));
	}

	/**
	 * A server-provided next link wins over a derived one.
	 *
	 * @return void
	 */
	public function testAServerProvidedNextLinkIsKept(): void {
		$document = (new JsonLdPaginationTerms())->applyTo(
			document: [],
			paginatedResult: ['next' => 'https://example.test/next', 'page' => 3, 'pages' => 3]
		);

		$this->assertSame('https://example.test/next', $document['or:next']);
	}
}
