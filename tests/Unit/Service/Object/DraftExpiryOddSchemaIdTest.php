<?php

/**
 * DraftExpiry over a register listing a schema id that is neither an int nor
 * a string: it is skipped without a lookup, and no schema is walked for it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\DraftExpiry;
use OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions;
use OCA\OpenRegister\Service\Object\ExpiredDraftLister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(DraftExpiry::class)]
#[UsesClass(ExpiredDraftLister::class)]
#[UsesClass(MagicMappingOptions::class)]
final class DraftExpiryOddSchemaIdTest extends TestCase {

	public function testANonScalarSchemaIdIsSkippedWithoutALookup(): void {
		$register = $this->createMock(Register::class);
		$register->method('getSchemas')->willReturn([null, ['id' => 3], 4.5]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('findAll')->willReturn([$register]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method('find');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$counts = (new DraftExpiry($this->createMock(ObjectOperationsInterface::class), $registers, $schemas, $logger))
			->preview(new DateTimeImmutable('2026-10-12T03:00:00+00:00'));

		$this->assertSame(0, $counts['schemas']);
		$this->assertSame([], $counts['perSchema']);
	}//end testANonScalarSchemaIdIsSkippedWithoutALookup()
}//end class
