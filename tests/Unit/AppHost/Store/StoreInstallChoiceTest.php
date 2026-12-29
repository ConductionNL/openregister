<?php

/**
 * StoreInstallChoice tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Store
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

namespace OCA\OpenRegister\Tests\Unit\AppHost\Store;


use OCA\OpenRegister\AppHost\Store\StoreInstallChoice;
use PHPUnit\Framework\TestCase;

/**
 * The choice carries the slug and the target, and no target by default.
 *
 * @spec openspec/changes/store-installed-in/specs/apphost-store-plane/spec.md#requirement-the-store-reports-where-each-item-is-installed
 */
class StoreInstallChoiceTest extends TestCase {

	public function testItCarriesTheSlugAndTheTarget(): void {
		$choice = new StoreInstallChoice(slug: 'fantasy-skills', target: 'world-1');

		$this->assertSame('fantasy-skills', $choice->slug);
		$this->assertSame('world-1', $choice->target);
	}

	public function testWithoutATargetTheTargetIsEmpty(): void {
		$this->assertSame('', (new StoreInstallChoice(slug: 'sheet-templates'))->target);
	}
}
