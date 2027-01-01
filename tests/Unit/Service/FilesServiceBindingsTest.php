<?php

/**
 * FilesServiceBindings aliases every file contract onto the file service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\FilesServiceBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

final class FilesServiceBindingsTest extends TestCase {

	protected function setUp(): void {
		(new DirectServiceAliases())->bind(container: null);
	}//end setUp()

	protected function tearDown(): void {
		(new DirectServiceAliases())->bind(container: null);
	}//end tearDown()

	public function testEveryContractIsBoundToTheFileService(): void {
		$this->assertCount(expectedCount: 9, haystack: FilesServiceBindings::BINDINGS);
		$this->assertSame(expected: [FileService::class], actual: array_values(array_unique(FilesServiceBindings::BINDINGS)));

		foreach (array_keys(FilesServiceBindings::BINDINGS) as $contract) {
			$this->assertTrue(condition: interface_exists($contract), message: $contract.' is an interface');
		}
	}//end testEveryContractIsBoundToTheFileService()

	public function testRegisterAliasesEachContractOnTheContext(): void {
		$registered = [];
		$context    = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->exactly(count: count(FilesServiceBindings::BINDINGS)))
			->method('registerServiceAlias')
			->willReturnCallback(
				static function (string $alias, string $target) use (&$registered, &$context): IRegistrationContext {
					$registered[$alias] = $target;
					return $context;
				}
			);

		(new FilesServiceBindings())->register(context: $context);

		$this->assertSame(expected: FilesServiceBindings::BINDINGS, actual: $registered);
	}//end testRegisterAliasesEachContractOnTheContext()
}//end class
