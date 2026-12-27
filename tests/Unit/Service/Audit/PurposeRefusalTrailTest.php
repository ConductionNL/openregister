<?php

/**
 * Unit tests for the fail-soft half of a doelbinding refusal.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Audit\PurposeReadScope;
use OCA\OpenRegister\Service\Audit\PurposeRefusalTrail;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class PurposeRefusalTrailTest extends TestCase {
	public function testTheTargetNamesTheRegisterAndSchemaIds(): void {
		$register = new Register();
		$register->setId(12);
		$schema = new Schema();
		$schema->setId(34);

		$target = (new PurposeRefusalTrail($this->createMock(LoggerInterface::class)))
			->targetOf(new PurposeReadScope(register: $register, schema: $schema));

		$this->assertSame(12, $target->register);
		$this->assertSame(34, $target->schema);
	}//end testTheTargetNamesTheRegisterAndSchemaIds()

	public function testATargetWithoutRegisterOrSchemaCarriesNulls(): void {
		$target = (new PurposeRefusalTrail($this->createMock(LoggerInterface::class)))->targetOf(new PurposeReadScope());

		$this->assertNull($target->register);
		$this->assertNull($target->schema);
	}//end testATargetWithoutRegisterOrSchemaCarriesNulls()

	public function testTheWriteRunsAndNothingIsLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$ran = false;

		(new PurposeRefusalTrail($logger))->writeFailSoft(
			new PurposeRefusedException(rule: 'missing', reason: 'no purpose'),
			static function () use (&$ran): void {
				$ran = true;
			}
		);

		$this->assertTrue($ran);
	}//end testTheWriteRunsAndNothingIsLogged()

	public function testAFailingWriteIsLoggedNotThrown(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('could not be recorded'),
			$this->callback(static fn (array $context): bool => $context['rule'] === 'missing' && $context['error'] === 'trail down')
		);

		(new PurposeRefusalTrail($logger))->writeFailSoft(
			new PurposeRefusedException(rule: 'missing', reason: 'no purpose'),
			static function (): void {
				throw new RuntimeException('trail down');
			}
		);
	}//end testAFailingWriteIsLoggedNotThrown()
}//end class
