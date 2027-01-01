<?php

/**
 * Tests for the action-matrix group names in Kernel.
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\AppHost\Service\GenericActionAuthService;
use OCA\OpenRegister\Kernel\Contracts\ActionGrantGroups;
use PHPUnit\Framework\TestCase;

/**
 * The Kernel constant keeps the value the stored action matrices and the seed file hold.
 */
final class ActionGrantGroupsTest extends TestCase {

	/**
	 * EVERYONE is the `@authenticated` value already stored in every action matrix.
	 *
	 * @return void
	 */
	public function testEveryoneIsTheStoredAuthenticatedValue(): void {
		self::assertSame(expected: '@authenticated', actual: ActionGrantGroups::EVERYONE);
	}//end testEveryoneIsTheStoredAuthenticatedValue()

	/**
	 * The service's published constant still gives the same value, so leaf apps reading it see no change.
	 *
	 * @return void
	 */
	public function testTheServiceConstantGivesTheSameValue(): void {
		self::assertSame(expected: ActionGrantGroups::EVERYONE, actual: GenericActionAuthService::EVERYONE);
	}//end testTheServiceConstantGivesTheSameValue()
}//end class
