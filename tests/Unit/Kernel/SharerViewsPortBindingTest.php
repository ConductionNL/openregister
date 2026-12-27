<?php

/**
 * The sharer-views port is answered by Core's SharerFolderAccess, and the
 * sweep job and the user-deleted listener take the port, not the Core class.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\BackgroundJob\SharerAccessSweepJob;
use OCA\OpenRegister\Kernel\Contracts\Core\SharerViewsInterface;
use OCA\OpenRegister\Listener\SharerViewsEndWithUserListener;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

final class SharerViewsPortBindingTest extends TestCase {

	public function testCoreSharerFolderAccessAnswersThePort(): void {
		self::assertTrue(condition: is_subclass_of(object_or_class: SharerFolderAccess::class, class: SharerViewsInterface::class));
		self::assertSame(expected: SharerFolderAccess::class, actual: (CoreServiceBindings::BINDINGS[SharerViewsInterface::class] ?? null));
	}

	public function testTheCallersTakeThePortNotTheCoreClass(): void {
		foreach ([SharerAccessSweepJob::class, SharerViewsEndWithUserListener::class] as $caller) {
			$types = array_map(
				callback: static fn (\ReflectionParameter $p): string => (string)$p->getType(),
				array: (new ReflectionClass(objectOrClass: $caller))->getConstructor()->getParameters()
			);
			self::assertContains(needle: SharerViewsInterface::class, haystack: $types, message: $caller);
			self::assertNotContains(needle: SharerFolderAccess::class, haystack: $types, message: $caller);
		}
	}
}
