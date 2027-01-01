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
 * Locks how a rendered object's data, and metadata become `or:` terms.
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
}
