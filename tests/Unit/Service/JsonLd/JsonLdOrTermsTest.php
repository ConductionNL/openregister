<?php

/**
 * Unit coverage for JsonLdOrTerms: escaped data keys, lifted metadata and pagination terms.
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

use OCA\OpenRegister\Service\JsonLd\JsonLdOrTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Locks how a rendered object's data, metadata and pagination become `or:` terms.
 */
#[CoversClass(JsonLdOrTerms::class)]
final class JsonLdOrTermsTest extends TestCase {

	/**
	 * `@self` is dropped, other `@`-keys are escaped under `or:raw#`, and the rest keeps its order.
	 *
	 * @return void
	 */
	public function testDataDropsSelfAndEscapesReservedKeys(): void {
		$data = (new JsonLdOrTerms())->data(renderedObject: ['name' => 'Ann', '@self' => ['id' => 'x'], '@type' => 'Mine', 0 => 'zero', 'age' => 3]);

		self::assertSame(expected: ['name' => 'Ann', 'or:raw#type' => 'Mine', 0 => 'zero', 'age' => 3], actual: $data);
	}

	/**
	 * The envelope becomes `or:` terms without `uri` and without null, empty-string or empty-list values.
	 *
	 * @return void
	 */
	public function testLiftedSkipsTheUriAndEmptyValues(): void {
		$self = ['id' => 'u1', 'uri' => 'https://x/1', 'owner' => null, 'name' => '', 'files' => [], 'version' => 0, 'published' => false];

		self::assertSame(
			expected: ['or:id' => 'u1', 'or:version' => 0, 'or:published' => false],
			actual: (new JsonLdOrTerms())->lifted(self: $self)
		);
	}

	/**
	 * The pagination keys come out in emission order, absent ones left out, with the next page derived from `@self.self`.
	 *
	 * @return void
	 */
	public function testPaginationTermsWithADerivedNextLink(): void {
		$terms = (new JsonLdOrTerms())->pagination(
			paginatedResult: ['limit' => 10, 'pages' => 3, 'page' => 1, 'results' => [], '@self' => ['self' => 'https://x/objects?_limit=10']]
		);

		self::assertSame(
			expected: ['or:page' => 1, 'or:pages' => 3, 'or:limit' => 10, 'or:next' => 'https://x/objects?_limit=10&_page=2'],
			actual: $terms
		);
	}

	/**
	 * A server-provided next link wins; `?` starts the query when the URI has none.
	 *
	 * @return void
	 */
	public function testANextLinkFromTheServerWinsAndAQueryIsStarted(): void {
		$terms = new JsonLdOrTerms();

		$given = $terms->pagination(paginatedResult: ['next' => 'https://x/given', 'page' => 3, 'pages' => 3]);
		self::assertSame(expected: 'https://x/given', actual: $given['or:next']);
		$started = $terms->pagination(paginatedResult: ['page' => 2, 'pages' => 3, '@self' => ['self' => 'https://x/objects']]);
		self::assertSame(expected: 'https://x/objects?_page=3', actual: $started['or:next']);
	}

	/**
	 * No next link on the last page, with pages that are not integers, or without a current URI.
	 *
	 * @return void
	 */
	public function testNoNextLinkOnTheLastPageOrWithoutAUri(): void {
		$terms = new JsonLdOrTerms();

		$last = $terms->pagination(paginatedResult: ['total' => 5, 'page' => 2, 'pages' => 2, '@self' => ['self' => 'https://x/o']]);
		self::assertSame(expected: ['or:total' => 5, 'or:page' => 2, 'or:pages' => 2], actual: $last);
		$textual = $terms->pagination(paginatedResult: ['page' => '1', 'pages' => 3, '@self' => ['self' => 'https://x/o']]);
		self::assertArrayNotHasKey(key: 'or:next', array: $textual);
		self::assertArrayNotHasKey(key: 'or:next', array: $terms->pagination(paginatedResult: ['page' => 1, 'pages' => 3, '@self' => ['self' => '']]));
		self::assertArrayNotHasKey(key: 'or:next', array: $terms->pagination(paginatedResult: ['page' => 1, 'pages' => 3]));
	}
}
