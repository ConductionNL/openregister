<?php

/**
 * The role interfaces PropertySearchProfileInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\PropertyInputControlsInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyMatchTypesInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use PHPUnit\Framework\TestCase;

/**
 * Pins the split: the profile keeps every constant and method, the roles carry the constants.
 */
final class PropertySearchProfileRolesTest extends TestCase {

	public function testTheProfileExtendsBothRolesAndTheImplementationStillImplementsIt(): void {
		$this->assertContains(PropertyMatchTypesInterface::class, class_implements(PropertySearchProfileInterface::class));
		$this->assertContains(PropertyInputControlsInterface::class, class_implements(PropertySearchProfileInterface::class));
		$this->assertContains(PropertySearchProfileInterface::class, class_implements(PropertySearchProfile::class));
	}

	public function testTheConstantsKeepTheirValuesThroughTheProfile(): void {
		$this->assertSame(['exact', 'prefix', 'range', 'fuzzy', 'fulltext'], PropertySearchProfileInterface::MATCH_TYPES);
		$this->assertSame(['text', 'select', 'multiselect', 'range', 'date-range', 'boolean'], PropertySearchProfileInterface::INPUT_CONTROLS);
		$this->assertSame(PropertyMatchTypesInterface::MATCH_FUZZY, PropertySearchProfileInterface::MATCH_FUZZY);
	}
}
