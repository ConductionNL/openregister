<?php

/**
 * UserPreference tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Controller\Support;

use OCA\OpenRegister\AppHost\Controller\Support\UserPreference;
use PHPUnit\Framework\TestCase;

/**
 * The preference carries its sanitised key and its value unchanged.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md#requirement-generic-preferences-controller
 */
class UserPreferenceTest extends TestCase {

	public function testItCarriesTheKeyAndTheValue(): void {
		$preference = new UserPreference(safeKey: 'sidebar-open', value: 'true');

		$this->assertSame('sidebar-open', $preference->safeKey);
		$this->assertSame('true', $preference->value);
	}
}
