<?php

/**
 * Unit tests for ObjectReadTargets.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadTargets;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * A slug resolves only inside the register; a numeric id resolves directly; a miss is refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectReadTargets::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources::class)]
final class ObjectReadTargetsTest extends TestCase {

	private RegisterMapperInterface $registers;

	private SchemaMapperInterface $schemas;

	protected function setUp(): void {
		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
	}//end setUp()

	private function targets(): ObjectReadTargets {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args=[]): string => vsprintf($text, $args));

		return new ObjectReadTargets(
			sources: new ObjectNodeSources($this->createMock(ObjectOperationsInterface::class), $this->registers, $this->schemas),
			presentation: new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class))
		);
	}//end targets()

	public function testASlugIsLookedUpAmongTheRegistersOwnSchemas(): void {
		$register = new Register();
		$register->setSchemas([4, 9]);
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('findBySlugInIds')->with('zaak', [4, 9])->willReturn($schema);

		$this->assertSame($schema, $this->targets()->resolveSchema(config: ['schema' => ' zaak '], register: $register));
	}//end testASlugIsLookedUpAmongTheRegistersOwnSchemas()

	public function testASlugOutsideTheRegisterIsRefused(): void {
		$register = new Register();
		$register->setSchemas([4]);
		$this->schemas->method('findBySlugInIds')->willReturn(null);
		$this->schemas->method('countBySlug')->willReturn(1);

		$this->expectException(SchemaNotInRegisterException::class);
		$this->targets()->resolveSchema(config: ['schema' => 'zaak'], register: $register);
	}//end testASlugOutsideTheRegisterIsRefused()

	public function testANumericSchemaIsFoundDirectly(): void {
		$schema = new Schema();
		$this->schemas->expects($this->once())->method('find')->with('9')->willReturn($schema);

		$this->assertSame($schema, $this->targets()->resolveSchema(config: ['schema' => '9'], register: new Register()));
	}//end testANumericSchemaIsFoundDirectly()

	public function testAnUnknownRegisterIsRefusedByName(): void {
		$this->registers->method('find')->willThrowException(new RuntimeException('nope'));

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('The register "elders" could not be resolved.');
		$this->targets()->resolveRegister(config: ['register' => 'elders']);
	}//end testAnUnknownRegisterIsRefusedByName()
}//end class
