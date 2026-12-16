<?php

/**
 * The role interfaces AppSettingsInterface extends.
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

use OCA\OpenRegister\Kernel\Contracts\AppSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\DeckDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\ObjectValidationRunInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsDocumentInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsFormattingInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsSectionReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Settings\SettingsSectionWriterInterface;
use OCA\OpenRegister\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole AppSettingsInterface port: every role is extended, every method is declared once.
 */
final class AppSettingsRolesTest extends TestCase {

	private const ROLES = [
		SettingsDocumentInterface::class,
		SettingsSectionReaderInterface::class,
		SettingsSectionWriterInterface::class,
		SettingsCacheInterface::class,
		ObjectValidationRunInterface::class,
		DeckDefaultsInterface::class,
		SettingsFormattingInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(AppSettingsInterface::class));
			$this->assertContains($role, class_implements(SettingsService::class));
		}

		$this->assertContains(AppSettingsInterface::class, class_implements(SettingsService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(32, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(32, (new ReflectionClass(AppSettingsInterface::class))->getMethods());
	}
}
