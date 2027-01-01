<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\IntegrationsMapperBindings;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ObjectPartyLinksInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The party services (Processes) read contact links through Kernel types (wave 6 package Y09).
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/integrations.md
 */
final class Y09ProcessesPartyLinksPortTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib/';

	/**
	 * None of the party callers names the Integrations entity or its mapper interface.
	 *
	 * @return void
	 */
	public function testThePartyCallersNameOnlyKernelTypes(): void {
		$files = [
			'Controller/PartyController.php',
			'Service/Party/PartyHolding.php',
			'Service/Party/PartyRecipients.php',
			'Service/Party/PartyRoleServiceInterface.php',
		];
		foreach ($files as $file) {
			$source = (string) file_get_contents(filename: self::LIB . $file);
			$this->assertStringNotContainsString(needle: 'use OCA\\OpenRegister\\Db\\ContactLink;', haystack: $source, message: $file);
			$this->assertStringNotContainsString(needle: 'ContactLinkMapperInterface', haystack: $source, message: $file);
		}
	}//end testThePartyCallersNameOnlyKernelTypes()

	/**
	 * Integrations binds the port to its mapper, and the mapper interface still covers it.
	 *
	 * @return void
	 */
	public function testIntegrationsBindsThePortToItsMapper(): void {
		$this->assertSame(expected: ContactLinkMapper::class, actual: IntegrationsMapperBindings::BINDINGS[ObjectPartyLinksInterface::class]);
		$mapper = new ReflectionClass(objectOrClass: ContactLinkMapperInterface::class);
		$this->assertTrue(condition: $mapper->isSubclassOf(class: ObjectPartyLinksInterface::class));
	}//end testIntegrationsBindsThePortToItsMapper()
}//end class
