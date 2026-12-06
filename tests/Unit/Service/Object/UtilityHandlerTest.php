<?php

/**
 * Unit tests for UtilityHandler — uuid checks, array normalising, URL separators and entity lookup.
 *
 * Each helper has one deciding input; each test flips it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class UtilityHandlerTest extends TestCase {

	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	private UtilityHandler $handler;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->handler   = new UtilityHandler($this->registers, $this->schemas);
	}

	public function testOnlyAUuidStringIsAUuid(): void {
		$this->assertTrue($this->handler->isUuid('0b1e2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d'));
		$this->assertFalse($this->handler->isUuid('not-a-uuid'));
		$this->assertFalse($this->handler->isUuid("0b1e2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d\n"), 'a trailing newline is no UUID');
		$this->assertFalse($this->handler->isUuid("id-0b1e2c3d4e5f4a6b8c7d9e0f1a2b3c4d\n"), 'nor on a prefixed undashed one');
		$this->assertFalse($this->handler->isUuid(42));
		$this->assertFalse($this->handler->isUuid(null));
	}

	public function testNormalizeToArrayWrapsAScalarAndKeepsAnArray(): void {
		$this->assertSame(['a', 'b'], $this->handler->normalizeToArray(['a', 'b']));
		$this->assertSame(['a'], $this->handler->normalizeToArray('a'));
		$this->assertSame([null], $this->handler->normalizeToArray(null));
	}

	public function testTheUrlSeparatorDependsOnAnExistingQuery(): void {
		$this->assertSame('?', $this->handler->getUrlSeparator('https://x.example/path'));
		$this->assertSame('&', $this->handler->getUrlSeparator('https://x.example/path?a=1'));
	}

	public function testAnIdOrSlugIsLookedUpInTheMapperItsTypeNames(): void {
		$register = new Register();
		$schema = new Schema();
		$this->registers->expects($this->once())->method('find')->with('zaken')->willReturn($register);
		$this->schemas->expects($this->once())->method('find')->with(7)->willReturn($schema);

		$this->assertSame($register, $this->handler->normalizeEntity('zaken', 'register'));
		$this->assertSame($schema, $this->handler->normalizeEntity(7, 'schema'));
	}

	public function testAnEntityOrNullIsReturnedWithoutALookup(): void {
		$register = new Register();
		$this->registers->expects($this->never())->method('find');
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame($register, $this->handler->normalizeEntity($register, 'register'));
		$this->assertNull($this->handler->normalizeEntity(null, 'schema'));
	}
	public function testASchemaSlugResolvesInsideTheGivenRegisterFirst(): void {
		$register = new Register();
		$register->setSchemas([36, 37]);
		$own = new Schema();
		$own->setId(36);
		$this->registers->expects($this->once())->method('find')->with('hermiq')->willReturn($register);
		$this->schemas->expects($this->once())->method('findBySlugInIds')->with('agent', [36, 37])->willReturn($own);
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame($own, $this->handler->normalizeEntity('agent', 'schema', 'hermiq'));
	}

	public function testASchemaSlugTheRegisterLacksResolvesGloballyAsWithoutIt(): void {
		$register = new Register();
		$register->setSchemas([40]);
		$global = new Schema();
		$this->schemas->method('findBySlugInIds')->willReturn(null);
		$this->schemas->expects($this->once())->method('find')->with('agent')->willReturn($global);

		$this->assertSame($global, $this->handler->normalizeEntity('agent', 'schema', $register));
	}

	public function testARegisterIsNeverScopedByTheRegisterArgument(): void {
		$register = new Register();
		$this->registers->expects($this->once())->method('find')->with('zaken')->willReturn($register);
		$this->schemas->expects($this->never())->method('findBySlugInIds');

		$this->assertSame($register, $this->handler->normalizeEntity('zaken', 'register', 'other'));
	}
}
