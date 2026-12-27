<?php

/**
 * Unit tests for LifecycleDefinitionLookup: the store filters a lifecycle definition is read with.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleDefinitionLookup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LifecycleDefinitionLookup::class)]
final class LifecycleDefinitionLookupTest extends TestCase {

	public function testTheScopeIsTheSchemaAndTheRegister(): void {
		$lookup = new LifecycleDefinitionLookup(schema: 'zaaktype', register: 'zaken', wanted: [], pin: '');

		$this->assertSame(['schema' => 'zaaktype', 'register' => 'zaken'], $lookup->scopeFilters());
	}

	public function testWithoutARegisterTheScopeIsTheSchemaOnly(): void {
		$lookup = new LifecycleDefinitionLookup(schema: 'zaaktype', register: '', wanted: [], pin: '');

		$this->assertSame(['schema' => 'zaaktype'], $lookup->scopeFilters());
	}

	public function testOnlyNonEmptyStringValuesNarrowTheRead(): void {
		$lookup = new LifecycleDefinitionLookup(
			schema: 'zaaktype',
			register: 'zaken',
			wanted: ['code' => 'Z-01', 'leeg' => '', 'actief' => true, 'versie' => 2],
			pin: ''
		);

		$this->assertSame(['schema' => 'zaaktype', 'register' => 'zaken', 'code' => 'Z-01'], $lookup->narrowingFilters());
	}

	public function testTheValuesAreKeptAsGiven(): void {
		$lookup = new LifecycleDefinitionLookup(schema: 's', register: 'r', wanted: ['a' => 'b'], pin: 'def-1');

		$this->assertSame('s', $lookup->schema);
		$this->assertSame('r', $lookup->register);
		$this->assertSame(['a' => 'b'], $lookup->wanted);
		$this->assertSame('def-1', $lookup->pin);
	}
}//end class
