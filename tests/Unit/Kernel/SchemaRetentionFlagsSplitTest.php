<?php

/**
 * SchemaRetentionFlagsInterface holds the retention switches split out of SchemaFeatureFlagsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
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

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Kernel\Contracts\SchemaFeatureFlagsInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaRetentionFlagsInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps every method reachable through SchemaInterface and keeps both halves thin.
 */
final class SchemaRetentionFlagsSplitTest extends TestCase {

	private const RETENTION_METHODS = ['isAppendOnly', 'hasArchivalAnnotation', 'isArchivingEnabled', 'isPreservationEnabled'];

	public function testTheRetentionInterfaceDeclaresTheFourRetentionSwitches(): void {
		$declared = $this->declaredMethods(SchemaRetentionFlagsInterface::class);

		$this->assertEqualsCanonicalizing(self::RETENTION_METHODS, $declared);
	}

	public function testTheFeatureInterfaceNoLongerDeclaresThemButStillInheritsThem(): void {
		$declared = $this->declaredMethods(SchemaFeatureFlagsInterface::class);

		$this->assertSame([], array_intersect(self::RETENTION_METHODS, $declared));
		$this->assertLessThanOrEqual(8, count($declared));
		$this->assertTrue(is_subclass_of(SchemaFeatureFlagsInterface::class, SchemaRetentionFlagsInterface::class));
	}

	public function testSchemaInterfaceStillExposesEveryRetentionSwitch(): void {
		foreach (self::RETENTION_METHODS as $method) {
			$this->assertTrue(method_exists(SchemaInterface::class, $method), $method);
		}
	}

	/**
	 * @return string[] Names of the methods an interface declares itself.
	 */
	private function declaredMethods(string $interface): array {
		$names = [];
		foreach ((new ReflectionClass($interface))->getMethods() as $method) {
			if ($method->getDeclaringClass()->getName() === $interface) {
				$names[] = $method->getName();
			}
		}

		return $names;
	}
}//end class
