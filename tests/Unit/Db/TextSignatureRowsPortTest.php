<?php

/**
 * The text signature mapper answers Core's signature-rows port, and Core's map binds it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/duplicate-detection/spec.md#requirement-near-identical-documents-are-grouped-by-their-text-req-ndt-002
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\TextSignatureMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureWritesInterface;
use OCA\OpenRegister\Service\Quality\TextSignatureStore;
use OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity;
use OCA\OpenRegister\Search\Service\Quality\TextGroupFinder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Near-duplicate grouping reads the signature rows through the port, not the mapper.
 */
class TextSignatureRowsPortTest extends TestCase {

	public function testTheMapperImplementsThePortAndCoresMapBindsIt(): void {
		$this->assertTrue(is_subclass_of(TextSignatureMapper::class, TextSignatureRowsInterface::class));
		$this->assertSame(TextSignatureMapper::class, DbRegistrar::bindings()[TextSignatureRowsInterface::class] ?? null);
	}//end testTheMapperImplementsThePortAndCoresMapBindsIt()

	public function testTheSearchReadersTypeAgainstThePort(): void {
		foreach ([TextGroupFinder::class, ObjectTextSimilarity::class] as $class) {
			$type = null;
			foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
				if ($parameter->getName() === 'signatures') {
					$type = $parameter->getType();
				}
			}

			$this->assertInstanceOf(ReflectionNamedType::class, $type, $class);
			$this->assertSame(TextSignatureRowsInterface::class, $type->getName(), $class);
		}
	}//end testTheSearchReadersTypeAgainstThePort()

	public function testTheStoreWritesThroughTheWritePortTheMapperImplements(): void {
		$this->assertTrue(is_subclass_of(TextSignatureMapper::class, TextSignatureWritesInterface::class));
		$this->assertSame(TextSignatureMapper::class, DbRegistrar::bindings()[TextSignatureWritesInterface::class] ?? null);

		$type = null;
		foreach ((new ReflectionClass(TextSignatureStore::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			if ($parameter->getName() === 'mapper') {
				$type = $parameter->getType();
			}
		}

		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(TextSignatureWritesInterface::class, $type->getName());
	}//end testTheStoreWritesThroughTheWritePortTheMapperImplements()
}//end class
