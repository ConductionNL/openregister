<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Import\ImportPreviewMatching;
use OCA\OpenRegister\Service\Import\MatchResolver;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The Configuration callers of Core reach it through lib/Kernel/Contracts/Core/ (wave 6 package Y16, third slice).
 *
 * The import preview asks the Kernel port MatchLookupInterface for the objects a row's match key
 * hits; Core's CoreServiceBindings binds the port to MatchResolver.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/core.md
 */
final class Y16MatchLookupPortTest extends TestCase {

	/**
	 * The preview's matching bundle types its lookup against the Kernel port.
	 *
	 * @return void
	 */
	public function testThePreviewAsksTheKernelPort(): void {
		$constructor = (new ReflectionClass(objectOrClass: ImportPreviewMatching::class))->getConstructor();
		$this->assertNotNull(actual: $constructor);
		$this->assertSame(expected: MatchLookupInterface::class, actual: (string) $constructor->getParameters()[0]->getType());
	}//end testThePreviewAsksTheKernelPort()

	/**
	 * MatchResolver implements the port, and Core binds the port to it.
	 *
	 * @return void
	 */
	public function testCoreBindsThePortToMatchResolver(): void {
		$resolver = new ReflectionClass(objectOrClass: MatchResolver::class);
		$this->assertTrue(condition: $resolver->implementsInterface(interface: MatchLookupInterface::class));
		$this->assertSame(expected: MatchResolver::class, actual: CoreServiceBindings::bindings()[MatchLookupInterface::class] ?? null);
	}//end testCoreBindsThePortToMatchResolver()

	/**
	 * The preview normalises its match key through the Kernel, not through MatchResolver.
	 *
	 * @return void
	 */
	public function testThePreviewServiceNamesNoCoreMatchClass(): void {
		$source = (string) file_get_contents(filename: __DIR__ . '/../../../lib/Service/Import/ImportPreviewService.php');
		$this->assertStringNotContainsString(needle: 'MatchResolver', haystack: $source);
		$this->assertStringContainsString(needle: 'MatchKey::normalise(', haystack: $source);
	}//end testThePreviewServiceNamesNoCoreMatchClass()
}//end class
