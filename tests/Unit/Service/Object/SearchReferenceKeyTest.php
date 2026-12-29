<?php

/**
 * Unit tests for SearchReferenceKey, one place a search query names a register or schema.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\SearchReferenceKey;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
#[CoversClass(SearchReferenceKey::class)]
final class SearchReferenceKeyTest extends TestCase {

	public function testATopLevelSingularKeyReadsAnIdOrASlug(): void {
		$key = new SearchReferenceKey([null, 'register', false], 'register');

		$this->assertSame('register', $key->kind);
		$this->assertSame(5, $key->readFrom(['register' => 5]));
		$this->assertSame('cases', $key->readFrom(['register' => 'cases']));
		$this->assertSame([1, 2], $key->readFrom(['register' => [1, 2]]));
		$this->assertNull($key->readFrom(['register' => true]));
		$this->assertNull($key->readFrom([]));
	}

	public function testAPluralKeyReadsOnlyAList(): void {
		$key = new SearchReferenceKey([null, 'schemas', true], 'schema');

		$this->assertSame(['a', 'b'], $key->readFrom(['schemas' => ['a', 'b']]));
		$this->assertNull($key->readFrom(['schemas' => 'a']));
		$this->assertNull($key->readFrom(['schemas' => 7]));
	}

	public function testANestedKeyReadsInsideItsParent(): void {
		$key = new SearchReferenceKey(['@self', 'schema', false], 'schema');

		$this->assertSame('zaak', $key->readFrom(['@self' => ['schema' => 'zaak']]));
		$this->assertNull($key->readFrom(['schema' => 'zaak']));
		$this->assertNull($key->readFrom(['@self' => 'not a holder']));
	}

	public function testATopLevelKeyIsWrittenAndRemoved(): void {
		$key = new SearchReferenceKey([null, 'register', false], 'register');

		$this->assertSame(['register' => 9, 'q' => 'x'], $key->writeTo(['register' => 'cases', 'q' => 'x'], 9));
		$this->assertSame(['q' => 'x'], $key->writeTo(['register' => 'gone', 'q' => 'x'], null));
	}

	public function testANestedKeyIsWrittenInsideItsParentOnly(): void {
		$key = new SearchReferenceKey(['@self', 'schema', false], 'schema');

		$query = ['@self' => ['schema' => 'zaak', 'register' => 1], 'schema' => 'untouched'];

		$this->assertSame(
			['@self' => ['schema' => [3, 4], 'register' => 1], 'schema' => 'untouched'],
			$key->writeTo($query, [3, 4])
		);
		$this->assertSame(
			['@self' => ['register' => 1], 'schema' => 'untouched'],
			$key->writeTo($query, null)
		);
	}
}
