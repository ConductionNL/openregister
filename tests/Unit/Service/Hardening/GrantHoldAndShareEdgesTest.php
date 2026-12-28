<?php

/**
 * GrantHold and GrantShare: the edges the scenario tests do not reach.
 *
 * A grant is only held on a stored register or schema, so any other
 * implementation of the contracts is refused before anything is read. An
 * authorization that is no list asks for nothing, so it is never held. A
 * waiting list that does not decode reads as empty instead of failing every
 * later hold. When measuring a schema's share, a register that holds the
 * schema but can no longer be read is passed over and the others still count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/instance-hardening-controls/specs/instance-hardening/spec.md#requirement-privilege-changes-are-guarded-and-an-expression-reads-only-what-is-allowlisted-req-ihc-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Service\Hardening\GrantHold;
use OCA\OpenRegister\Service\Hardening\GrantShare;
use OCA\OpenRegister\Service\Hardening\HardeningAuditWriter;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Hardening\GrantHold::class)]
#[CoversClass(\OCA\OpenRegister\Service\Hardening\GrantShare::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\AddedGrants::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
class GrantHoldAndShareEdgesTest extends TestCase {

	/**
	 * A hold over a fixed configuration and a fixed share.
	 *
	 * @param array<string, string> $config The stored app configuration.
	 * @param float                 $share  The share every target reaches.
	 * @param bool                  $writes False when nothing may be written or recorded.
	 *
	 * @return GrantHold The hold.
	 */
	private function hold(array $config, float $share = 100.0, bool $writes = true): GrantHold {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		if ($writes === false) {
			$appConfig->expects($this->never())->method('setValueString');
		}

		$measure = $this->createMock(GrantShare::class);
		$measure->method('ofSchema')->willReturn($share);
		$measure->method('ofRegister')->willReturn($share);

		$audit = $this->createMock(HardeningAuditWriter::class);
		if ($writes === false) {
			$audit->expects($this->never())->method('accepted');
		}

		return new GrantHold(appConfig: $appConfig, share: $measure, audit: $audit);
	}

	public function testATargetThatIsNoStoredRegisterOrSchemaIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A grant is held on a stored register or schema.');

		$this->hold(config: [GrantHold::THRESHOLD_KEY => '10'], writes: false)->hold(
			target: $this->createMock(SchemaInterface::class),
			document: ['authorization' => ['read' => ['iedereen']]],
			requestedBy: 'anna'
		);
	}

	public function testAnAuthorizationThatIsNoListAsksForNothingAndIsNotHeld(): void {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setAuthorization(['read' => ['afdeling-a']]);

		$held = $this->hold(config: [GrantHold::THRESHOLD_KEY => '10'], writes: false)->hold(
			target: $schema,
			document: ['authorization' => 'iedereen'],
			requestedBy: 'anna'
		);

		$this->assertNull($held);
	}

	public function testAWaitingListThatDoesNotDecodeReadsAsEmpty(): void {
		$this->assertSame([], $this->hold(config: [GrantHold::HELD_KEY => '{not json'])->all());
		$this->assertSame([], $this->hold(config: [GrantHold::HELD_KEY => '"a string"'])->all());
	}

	public function testARegisterThatCanNoLongerBeReadIsPassedOverAndTheOthersStillCount(): void {
		$schema = new Schema();
		$schema->setId(7);
		$other = new Schema();
		$other->setId(8);
		$kept = new Register();
		$kept->setId(2);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('getAllRegisterIdsWithSchema')->willReturn([1, 2]);
		$registers->method('find')->willReturnCallback(
			static function (int|string $id) use ($kept): Register {
				if ((int) $id === 1) {
					throw new RuntimeException('register 1 is gone');
				}

				return $kept;
			}
		);
		$registers->method('getSchemasOfRegister')->willReturn([$schema, $other]);

		$objects = $this->createMock(MagicTableRowReaderInterface::class);
		$objects->method('countObjectsInRegisterSchemaTable')->willReturnCallback(
			static function (array $query, Register $register, Schema $counted): int {
				if ($counted->getId() === 7) {
					return 25;
				}

				return 75;
			}
		);

		$share = new GrantShare(registers: $registers, objects: $objects);

		$this->assertEqualsWithDelta(25.0, $share->ofSchema(schema: $schema), 0.001);
	}
}
