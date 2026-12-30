<?php

/**
 * RelationTargetTest: a relation target carries the related UUID and the field it came from.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\RelationTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The related object's UUID and the relation field, kept apart.
 */
#[CoversClass(RelationTarget::class)]
final class RelationTargetTest extends TestCase {

	public function testItKeepsTheUuidAndTheFieldApart(): void {
		$target = new RelationTarget(uuid: '6f1c0a2e-5d1b-4c3e-9a7f-2b8d4e6f0a1c', fieldName: 'owner');

		$this->assertSame('6f1c0a2e-5d1b-4c3e-9a7f-2b8d4e6f0a1c', $target->uuid);
		$this->assertSame('owner', $target->fieldName);
	}

	public function testTheFieldMayBeANestedPath(): void {
		$target = new RelationTarget(uuid: 'a', fieldName: 'contact.address.city');

		$this->assertSame('contact.address.city', $target->fieldName);
		$this->assertSame('a', $target->uuid);
	}
}//end class
