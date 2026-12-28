<?php

/**
 * The register and schema an object read step names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadTarget;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadTarget::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SchemaNotInRegisterException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources::class)]
final class ObjectReadTargetTest extends TestCase {

	/**
	 * The target over the given mappers.
	 *
	 * @param RegisterMapper $registers The register mapper.
	 * @param SchemaMapper   $schemas   The schema mapper.
	 *
	 * @return ObjectReadTarget
	 */
	private function target(RegisterMapper $registers, SchemaMapper $schemas): ObjectReadTarget {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new ObjectReadTarget(
			sources: new ObjectNodeSources($this->createMock(ObjectOperationsInterface::class), $registers, $schemas),
			presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}//end target()

	/**
	 * The register is found by its trimmed identifier, without access scoping.
	 *
	 * @return void
	 */
	public function testTheRegisterIsFoundByItsTrimmedIdentifier(): void {
		$register = new Register();
		$registers = $this->createMock(RegisterMapper::class);
		$registers->expects($this->once())->method('find')->with(id: 'zaken', _rbac: false, _multitenancy: false)->willReturn($register);

		$this->assertSame($register, $this->target($registers, $this->createMock(SchemaMapper::class))->register(config: ['register' => ' zaken ']));
	}//end testTheRegisterIsFoundByItsTrimmedIdentifier()

	/**
	 * A register that cannot be found is refused with its identifier named and the cause kept.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterIsRefusedWithItsIdentifier(): void {
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willThrowException(new \RuntimeException('gone'));

		try {
			$this->target($registers, $this->createMock(SchemaMapper::class))->register(config: ['register' => 'nope']);
			$this->fail('Expected a refusal.');
		} catch (\UnexpectedValueException $e) {
			$this->assertSame('The register "nope" could not be resolved.', $e->getMessage());
			$this->assertSame('gone', $e->getPrevious()?->getMessage());
		}
	}//end testAnUnknownRegisterIsRefusedWithItsIdentifier()

	/**
	 * A slug is looked up among the register's own schemas, a numeric identifier by id.
	 *
	 * @return void
	 */
	public function testASlugIsLookedUpInTheRegisterAndANumberById(): void {
		$register = new Register();
		$register->setSchemas([4, 5]);
		$scoped = new Schema();
		$byId   = new Schema();
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->with(slug: 'zaak', schemaIds: [4, 5])->willReturn($scoped);
		$schemas->method('find')->willReturnCallback(
			static function (mixed $id) use ($byId): Schema {
				if ((string)$id !== '7') {
					throw new \RuntimeException('gone');
				}

				return $byId;
			}
		);
		$target = $this->target($this->createMock(RegisterMapper::class), $schemas);

		$this->assertSame($scoped, $target->schema(config: ['schema' => 'zaak'], register: $register));
		$this->assertSame($byId, $target->schema(config: ['schema' => ' 7 '], register: $register));
	}//end testASlugIsLookedUpInTheRegisterAndANumberById()

	/**
	 * A slug the register does not hold raises the not-in-register exception; an unknown id names the schema.
	 *
	 * @return void
	 */
	public function testAMissingSchemaIsRefused(): void {
		$register = new Register();
		$register->setSchemas([4]);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlugInIds')->willReturn(null);
		$schemas->method('countBySlug')->willReturn(2);
		$schemas->method('find')->willThrowException(new \RuntimeException('gone'));
		$target = $this->target($this->createMock(RegisterMapper::class), $schemas);

		try {
			$target->schema(config: ['schema' => 'zaak'], register: $register);
			$this->fail('Expected a refusal.');
		} catch (SchemaNotInRegisterException $e) {
			$this->assertStringContainsString('zaak', $e->getMessage());
		}

		$this->expectException(\UnexpectedValueException::class);
		$this->expectExceptionMessage('The schema "9" could not be resolved.');
		$target->schema(config: ['schema' => '9'], register: $register);
	}//end testAMissingSchemaIsRefused()
}//end class
