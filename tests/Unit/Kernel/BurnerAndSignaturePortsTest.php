<?php

/**
 * The image-burner and text-signature ports: file storage reaches Core's burner and signature store through them.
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

use OCA\OpenRegister\Files\Service\TextExtraction\TextExtractionStorage;
use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TextSignatureStoreInterface;
use OCA\OpenRegister\Files\FilesRegistrar;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\OfficeMediaBurner;
use OCA\OpenRegister\Service\Quality\TextSignatureStore;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * File storage asks the ports; Core's burner and signature store answer.
 */
final class BurnerAndSignaturePortsTest extends TestCase {

	public function testThePortsResolveToTheCoreClasses(): void {
		$this->assertSame(ImageBurner::class, FilesRegistrar::bindings()[ImageBurnerInterface::class]);
		$this->assertTrue(is_subclass_of(ImageBurner::class, ImageBurnerInterface::class));
		$this->assertSame(TextSignatureStore::class, CoreServiceBindings::BINDINGS[TextSignatureStoreInterface::class]);
		$this->assertTrue(is_subclass_of(TextSignatureStore::class, TextSignatureStoreInterface::class));
	}

	public function testThePortsHoldOnlyWhatTheFileCallersAsk(): void {
		$this->assertSame(['burn', 'burnPdfPages'], $this->methodNames(ImageBurnerInterface::class));
		$this->assertSame(['forget', 'store'], $this->methodNames(TextSignatureStoreInterface::class));
	}

	public function testTheFileCallersTypeAgainstThePorts(): void {
		$this->assertSame(ImageBurnerInterface::class, $this->parameterType(OfficeMediaBurner::class, 'burner'));
		$this->assertSame(TextSignatureStoreInterface::class, $this->parameterType(TextExtractionStorage::class, 'signatures'));
	}

	public function testTheMediaBurnerTakesAnyBurnerBehindThePort(): void {
		$media = new OfficeMediaBurner(burner: $this->createMock(ImageBurnerInterface::class));

		$this->assertTrue($media->handles('application/vnd.oasis.opendocument.text'));
		$this->assertFalse($media->handles('application/pdf'));
	}

	/**
	 * @param class-string $interface The port.
	 *
	 * @return list<string>
	 */
	private function methodNames(string $interface): array {
		$names = array_map(static fn (ReflectionMethod $method): string => $method->getName(), (new ReflectionClass($interface))->getMethods());
		sort($names);

		return $names;
	}

	/**
	 * @param class-string $class The caller.
	 * @param string       $name  The constructor parameter.
	 *
	 * @return string
	 */
	private function parameterType(string $class, string $name): string {
		foreach ((new ReflectionMethod($class, '__construct'))->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				$type = $parameter->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type);

				return $type->getName();
			}
		}

		$this->fail($class . ' takes no ' . $name);
	}
}
