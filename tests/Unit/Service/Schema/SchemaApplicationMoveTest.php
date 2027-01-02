<?php

/**
 * SchemaApplicationMove delegates to the application migrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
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

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Service\Schema\SchemaApplicationMove;
use OCA\OpenRegister\Service\SchemaApplicationMigratorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Each method passes its arguments on unchanged and returns, or throws, what the migrator does.
 */
#[CoversClass(SchemaApplicationMove::class)]
final class SchemaApplicationMoveTest extends TestCase {

	/**
	 * The migrator the move delegates to.
	 *
	 * @var SchemaApplicationMigratorInterface&MockObject
	 */
	private SchemaApplicationMigratorInterface&MockObject $applications;

	/**
	 * The class under test.
	 *
	 * @var SchemaApplicationMove
	 */
	private SchemaApplicationMove $move;

	protected function setUp(): void {
		$this->applications = $this->createMock(SchemaApplicationMigratorInterface::class);
		$this->move         = new SchemaApplicationMove(applications: $this->applications);
	}

	public function testTheApplicationMoveCallsAreDelegated(): void {
		$result = ['ok' => true, 'reason' => '', 'collisions' => [], 'schemas' => 2, 'registers' => 1];
		$this->applications->expects($this->once())->method('countFor')->with('openregister_schemas', 'procest')->willReturn(2);
		$this->applications->expects($this->once())->method('collidingSlugs')->with('procest', 'dossiq')->willReturn(['case']);
		$this->applications->expects($this->once())->method('migrate')->with('procest', 'dossiq')->willReturn($result);

		$this->assertSame(2, $this->move->countOwnedBy(table: 'openregister_schemas', application: 'procest'));
		$this->assertSame(['case'], $this->move->collidingSlugsOnRename(from: 'procest', to: 'dossiq'));
		$this->assertSame($result, $this->move->moveApplication(from: 'procest', to: 'dossiq'));
	}

	public function testARefusedMoveIsReturnedUnchanged(): void {
		$refused = ['ok' => false, 'reason' => 'collisions', 'collisions' => ['case'], 'schemas' => 0, 'registers' => 0];
		$this->applications->method('migrate')->willReturn($refused);

		$this->assertSame($refused, $this->move->moveApplication(from: 'procest', to: 'dossiq'));
	}

	public function testAMigratorFailurePassesThrough(): void {
		$this->applications->method('countFor')->willThrowException(new RuntimeException('database gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('database gone');
		$this->move->countOwnedBy(table: 'openregister_registers', application: 'procest');
	}
}
