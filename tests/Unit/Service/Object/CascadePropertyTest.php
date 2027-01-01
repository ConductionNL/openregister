<?php

/**
 * CascadeProperty: a schema property a cascade follows, by name and definition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\CascadeProperty;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class CascadePropertyTest extends TestCase {

	public function testThePropertyHoldsItsNameAndDefinition(): void {
		$property = new CascadeProperty(name: 'lines', definition: ['type' => 'array', 'inversedBy' => 'order']);

		$this->assertSame('lines', $property->name);
		$this->assertSame(['type' => 'array', 'inversedBy' => 'order'], $property->definition);
	}
}
