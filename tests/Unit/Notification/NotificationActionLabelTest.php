<?php

/**
 * The primary notification action reads "Bekijken" in Dutch.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Notification
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notification;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/notificatie-engine/spec.md
 */
#[CoversNothing]
class NotificationActionLabelTest extends TestCase {

	/**
	 * The backend Dutch catalogue labels the "View" action `Bekijken`, a verb for a button, not `Weergave`.
	 *
	 * @return void
	 */
	public function testTheDutchViewActionIsLabelledBekijken(): void {
		$catalogue = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/l10n/nl.json'), true, 512, JSON_THROW_ON_ERROR);

		$this->assertSame('Bekijken', $catalogue['translations']['View']);
	}//end testTheDutchViewActionIsLabelledBekijken()
}//end class
