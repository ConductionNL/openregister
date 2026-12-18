<?php

/**
 * A file create resolves an object id through Core's object reader port, not the mapper interface.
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

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\File\CreateFileHandler;
use OCA\OpenRegister\Service\File\CreateFileSources;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * File storage asks the object reader; the magic mapper answers.
 */
final class CreateFileObjectReaderPortTest extends TestCase {

	public function testTheObjectReaderResolvesToTheMagicMapper(): void {
		$this->assertTrue(is_subclass_of(MagicMapper::class, ObjectReaderInterface::class));
		$this->assertStringContainsString(
			'ObjectReaderInterface::class => MagicMapper::class',
			(string)file_get_contents((new ReflectionClass(DbRegistrar::class))->getFileName())
		);
	}

	public function testTheCreatePathTypesAgainstTheObjectReader(): void {
		foreach ([[CreateFileSources::class, 'objectEntityMapper'], [CreateFileHandler::class, 'objectEntityMapper']] as [$class, $property]) {
			$type = (new ReflectionProperty($class, $property))->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type);
			$this->assertSame(ObjectReaderInterface::class, $type->getName(), $class . '::$' . $property);
		}
	}
}
