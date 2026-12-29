<?php

/**
 * The audit-row insert port: the manual-entity recording inserts its audit rows through it.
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

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Files\Service\File\ManualEntityAuditWriter;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRowInsertInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * File storage asks the port; the shared audit trail mapper answers.
 */
final class AuditRowInsertPortTest extends TestCase {

	public function testThePortResolvesToTheSharedAuditTrailMapper(): void {
		$this->assertSame(AuditTrailMapperInterface::class, DbRegistrar::bindings()[AuditRowInsertInterface::class]);
		$this->assertTrue(is_subclass_of(AuditTrailMapperInterface::class, AuditRowInsertInterface::class));
		$this->assertTrue(is_subclass_of(AuditTrailMapper::class, AuditRowInsertInterface::class));
	}

	public function testThePortHoldsOnlyTheInsert(): void {
		$names = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(AuditRowInsertInterface::class))->getMethods()
		);

		$this->assertSame(['insert'], $names);
	}

	public function testTheManualEntityAuditWriterTypesAgainstThePort(): void {
		$type = (new ReflectionProperty(ManualEntityAuditWriter::class, 'auditTrailMapper'))->getType();
		$this->assertInstanceOf(ReflectionNamedType::class, $type);
		$this->assertSame(AuditRowInsertInterface::class, $type->getName());
	}
}
