<?php

/**
 * The reader port's find() and relation lookup are the mapper's own.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A caller switched from the mapper to the port keeps the same call, flags and defaults.
 */
class ObjectReaderFindTest extends TestCase {

	public function testTheMapperImplementsThePort(): void {
		$this->assertTrue(is_subclass_of(MagicMapper::class, ObjectReaderInterface::class));
	}

	public function testFindTakesTheMapperParametersAndDefaults(): void {
		$this->assertSame(
			$this->parameters(new ReflectionMethod(MagicObjectFinderInterface::class, 'find')),
			$this->parameters(new ReflectionMethod(ObjectReaderInterface::class, 'find'))
		);
	}

	public function testRelationLookupTakesTheMapperParameters(): void {
		$this->assertSame(
			$this->parameters(new ReflectionMethod(MagicMapper::class, 'findByRelationUsingRelationsColumn')),
			$this->parameters(new ReflectionMethod(ObjectReaderInterface::class, 'findByRelationUsingRelationsColumn'))
		);
	}

	/**
	 * @return list<array{string, string, mixed}>
	 */
	private function parameters(ReflectionMethod $method): array {
		$out = [];
		foreach ($method->getParameters() as $parameter) {
			$default = null;
			if ($parameter->isDefaultValueAvailable() === true) {
				$default = $parameter->getDefaultValue();
			}

			$out[] = [$parameter->getName(), (string)$parameter->getType(), $default];
		}

		return $out;
	}
}
