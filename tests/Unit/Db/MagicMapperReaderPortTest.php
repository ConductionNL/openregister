<?php

/**
 * MagicMapper answers the two reader-port reads it does not hold itself through the bound services.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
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

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectReadState;
use OCA\OpenRegister\Db\ObjectReadStateMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\TranslationHandlerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;

/**
 * translatableProperties() and readState() delegate to the translation handler and the
 * read-state mapper the container binds, with the same arguments.
 */
final class MagicMapperReaderPortTest extends TestCase {

	public function testTranslatablePropertiesAreTheHandlersAnswer(): void {
		$schema   = new Schema();
		$handler  = $this->createMock(TranslationHandlerInterface::class);
		$handler->expects($this->once())->method('getTranslatableProperties')->with($schema)->willReturn(['title']);

		$mapper = $this->mapperWith(id: TranslationHandlerInterface::class, service: $handler);

		$this->assertSame(['title'], $mapper->translatableProperties(schema: $schema));
	}

	public function testReadStateIsTheMappersRowOrNull(): void {
		$state   = new ObjectReadState();
		$states  = $this->createMock(ObjectReadStateMapperInterface::class);
		$states->method('findOne')->willReturnMap([['piet', 'u-1', $state], ['piet', 'u-2', null]]);

		$mapper = $this->mapperWith(id: ObjectReadStateMapperInterface::class, service: $states);

		$this->assertSame($state, $mapper->readState(userId: 'piet', objectUuid: 'u-1'));
		$this->assertNull($mapper->readState(userId: 'piet', objectUuid: 'u-2'));
	}

	private function mapperWith(string $id, object $service): MagicMapper {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with($id)->willReturn($service);

		$reflection = new ReflectionClass(MagicMapper::class);
		$mapper     = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('container')->setValue($mapper, $container);

		return $mapper;
	}
}
