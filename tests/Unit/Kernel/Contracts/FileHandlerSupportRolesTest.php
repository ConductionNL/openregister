<?php

/**
 * The role interfaces FileHandlerSupportInterface extends.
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

use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCA\OpenRegister\Service\FileHandlerContextInterface;
use OCA\OpenRegister\Service\FileHandlerPublicationInterface;
use OCA\OpenRegister\Service\FileShareLinksInterface;
use OCA\OpenRegister\Service\FileTaggingInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole FileHandlerSupportInterface port: every role is extended, every method is declared once.
 */
final class FileHandlerSupportRolesTest extends TestCase {

	private const ROLES = [
		FileShareLinksInterface::class,
		FileHandlerPublicationInterface::class,
		FileTaggingInterface::class,
		FileHandlerContextInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(FileHandlerSupportInterface::class));
			$this->assertContains($role, class_implements(FileService::class));
		}

		$this->assertContains(FileHandlerSupportInterface::class, class_implements(FileService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(10, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(27, (new ReflectionClass(FileHandlerSupportInterface::class))->getMethods());
	}
}
