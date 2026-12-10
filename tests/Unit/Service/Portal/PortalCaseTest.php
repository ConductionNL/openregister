<?php

/**
 * PortalCase carries the case data and its uuid, which defaults to empty.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Portal;

use OCA\OpenRegister\Service\Portal\PortalCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * PortalCase carries the case data and its uuid, which defaults to empty.
 */
#[CoversClass(PortalCase::class)]
final class PortalCaseTest extends TestCase {
	public function testCarriesDataAndUuid(): void {
		$case = new PortalCase(data: ['status' => 'open'], uuid: 'c-1');

		self::assertSame(['status' => 'open'], $case->data);
		self::assertSame('c-1', $case->uuid);
		self::assertSame('', (new PortalCase([]))->uuid);
	}
}
