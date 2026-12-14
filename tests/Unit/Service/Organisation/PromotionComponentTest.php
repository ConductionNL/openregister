<?php

/**
 * PromotionComponent carries the component type, source uuid and definition unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Service\Organisation\PromotionComponent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * PromotionComponent carries the component type, source uuid and definition unchanged.
 */
#[CoversClass(PromotionComponent::class)]
final class PromotionComponentTest extends TestCase {
	public function testCarriesEveryPart(): void {
		$component = new PromotionComponent(type: 'schema', sourceUuid: null, definition: ['title' => 'Zaak']);

		self::assertSame('schema', $component->type);
		self::assertNull($component->sourceUuid);
		self::assertSame(['title' => 'Zaak'], $component->definition);
	}
}
