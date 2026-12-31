<?php

/**
 * Pins which schema slugs a configuration document ships per register.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\RegisterSchemaCompleteness;
use PHPUnit\Framework\TestCase;

/**
 * The shipped schema slugs of a register.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
class RegisterSchemaCompletenessTest extends TestCase {

	private function completeness(): RegisterSchemaCompleteness {
		return new RegisterSchemaCompleteness(catalog: $this->createMock(type: RegisterSchemaCatalogInterface::class));
	}

	public function testAListedSchemaIsShipped(): void {
		$document = ['components' => ['registers' => ['One' => ['slug' => 'one', 'schemas' => ['a', 'b']], 'two' => ['schemas' => ['c']]]]];

		$this->assertSame(expected: ['one' => ['a', 'b'], 'two' => ['c']], actual: $this->completeness()->shippedSlugs(document: $document));
	}

	public function testASingleRegisterAlsoShipsEverySchemaTheDocumentDefines(): void {
		$document = [
			'components' => [
				'registers' => ['crm' => ['schemas' => ['lead']]],
				'schemas'   => ['lead' => ['slug' => 'lead'], 'ticketKey' => ['slug' => 'ticket'], 'plain' => []],
			],
		];

		$this->assertSame(expected: ['crm' => ['lead', 'ticket', 'plain']], actual: $this->completeness()->shippedSlugs(document: $document));
	}

	public function testSchemasOfAMultiRegisterDocumentAreNotGuessedPerRegister(): void {
		$document = [
			'components' => [
				'registers' => ['one' => ['schemas' => ['a']], 'two' => ['schemas' => []]],
				'schemas'   => ['a' => [], 'b' => []],
			],
		];

		$this->assertSame(expected: ['one' => ['a'], 'two' => []], actual: $this->completeness()->shippedSlugs(document: $document));
	}

	public function testADocumentWithoutRegistersShipsNothing(): void {
		$this->assertSame(expected: [], actual: $this->completeness()->shippedSlugs(document: []));
	}
}
