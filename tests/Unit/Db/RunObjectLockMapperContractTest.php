<?php

/**
 * The run-lock mapper contract is a contract Core offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ProcessesMapperBindings;
use OCA\OpenRegister\Db\RunObjectLockMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\RunObjectLockMapperInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Db\RunObjectLockMapper::class)]
class RunObjectLockMapperContractTest extends TestCase {

	/**
	 * The mapper implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheMapperKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Db\\RunObjectLockMapperInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(RunObjectLockMapper::class, RunObjectLockMapperInterface::class));
		$this->assertTrue(is_subclass_of(RunObjectLockMapper::class, $former));
	}//end testTheMapperKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts and still binds to the mapper.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheMapper(): void {
		$this->assertSame(
			'OCA\\OpenRegister\\Kernel\\Contracts\\Core',
			(new ReflectionClass(RunObjectLockMapperInterface::class))->getNamespaceName()
		);

		$source = (string) file_get_contents((string) (new ReflectionClass(ProcessesMapperBindings::class))->getFileName());
		$this->assertMatchesRegularExpression('/RunObjectLockMapperInterface::class\s*=> RunObjectLockMapper::class/', $source);
	}//end testTheContractIsACoreContractBoundToTheMapper()
}//end class
