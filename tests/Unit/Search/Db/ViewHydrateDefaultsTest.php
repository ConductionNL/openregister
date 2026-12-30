<?php

/**
 * View::hydrate() sets each property from the array, and the documented default when the array has none.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Db;

use OCA\OpenRegister\Search\Db\View;
use PHPUnit\Framework\TestCase;

/**
 * Hydrating a view from an array.
 */
class ViewHydrateDefaultsTest extends TestCase {

	/**
	 * An empty array leaves the flags false, the lists empty and the rest null.
	 *
	 * @return void
	 */
	public function testAnEmptyArrayTakesTheDefaults(): void {
		$view = (new View())->hydrate([]);

		self::assertNull($view->getUuid());
		self::assertNull($view->getName());
		self::assertNull($view->getOwner());
		self::assertFalse($view->getIsPublic());
		self::assertFalse($view->getIsDefault());
		self::assertSame([], $view->getQuery());
		self::assertSame([], $view->getSharedWith());
		self::assertSame([], $view->getFavoredBy());
	}//end testAnEmptyArrayTakesTheDefaults()

	/**
	 * Every key the array carries wins over its default.
	 *
	 * @return void
	 */
	public function testGivenValuesWinOverTheDefaults(): void {
		$view = (new View())->hydrate(
			[
				'uuid' => 'view-1',
				'name' => 'Open cases',
				'owner' => 'alice',
				'isPublic' => true,
				'query' => ['status' => 'open'],
				'sharedWith' => ['group-a'],
			]
		);

		self::assertSame('view-1', $view->getUuid());
		self::assertSame('Open cases', $view->getName());
		self::assertSame('alice', $view->getOwner());
		self::assertTrue($view->getIsPublic());
		self::assertFalse($view->getIsDefault());
		self::assertSame(['status' => 'open'], $view->getQuery());
		self::assertSame(['group-a'], $view->getSharedWith());
	}//end testGivenValuesWinOverTheDefaults()
}//end class
