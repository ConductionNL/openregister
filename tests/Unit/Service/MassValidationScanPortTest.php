<?php

/**
 * Mass validation walks the objects through the Kernel table-scan port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableScanInterface;
use OCA\OpenRegister\Service\MassValidationRun;
use PHPUnit\Framework\TestCase;

/**
 * The run names the port, and the mapper the container binds to it implements it.
 */
final class MassValidationScanPortTest extends TestCase
{

	/**
	 * MagicMapper, which the container binds the port to, implements it through its interface.
	 *
	 * @return void
	 */
	public function testTheMapperImplementsThePort(): void {
		self::assertContains(needle: ObjectTableScanInterface::class, haystack: class_implements(object_or_class: MagicMapperInterface::class));
		self::assertContains(needle: ObjectTableScanInterface::class, haystack: class_implements(object_or_class: MagicMapper::class));
	}//end testTheMapperImplementsThePort()

	/**
	 * The run's constructor is typed against the port, not against the mapper interface.
	 *
	 * @return void
	 */
	public function testTheRunIsTypedAgainstThePort(): void {
		$param = (new \ReflectionMethod(objectOrMethod: MassValidationRun::class, method: '__construct'))->getParameters()[0];

		self::assertSame(expected: ObjectTableScanInterface::class, actual: (string)$param->getType());
	}//end testTheRunIsTypedAgainstThePort()
}//end class
