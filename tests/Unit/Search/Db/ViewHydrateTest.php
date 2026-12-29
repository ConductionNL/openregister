<?php

/**
 * View::hydrate: every field taken from the array, or its default when absent.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Db\View;
use PHPUnit\Framework\TestCase;

/**
 * View::hydrate.
 */
class ViewHydrateTest extends TestCase {

	public function testEveryGivenFieldIsSet(): void {
		$view = (new View())->hydrate(
			[
				'uuid' => 'u-1',
				'name' => 'Open cases',
				'description' => 'All open',
				'owner' => 'ann',
				'isPublic' => true,
				'isDefault' => true,
				'query' => ['status' => 'open'],
				'presentation' => ['layout' => 'table'],
				'sharedWith' => ['bob'],
				'favoredBy' => ['cas'],
			]
		);

		$this->assertSame('u-1', $view->getUuid());
		$this->assertSame('Open cases', $view->getName());
		$this->assertSame('All open', $view->getDescription());
		$this->assertSame('ann', $view->getOwner());
		$this->assertTrue($view->getIsPublic());
		$this->assertTrue($view->getIsDefault());
		$this->assertSame(['status' => 'open'], $view->getQuery());
		$this->assertSame(['layout' => 'table'], $view->getPresentation());
		$this->assertSame(['bob'], $view->getSharedWith());
		$this->assertSame(['cas'], $view->getFavoredBy());
	}

	public function testAnAbsentFieldTakesItsDefault(): void {
		$view = (new View())->hydrate(['name' => 'Bare']);

		$this->assertSame('Bare', $view->getName());
		$this->assertNull($view->getUuid());
		$this->assertNull($view->getOwner());
		$this->assertFalse($view->getIsPublic());
		$this->assertFalse($view->getIsDefault());
		$this->assertSame([], $view->getQuery());
		$this->assertNull($view->getPresentation());
		$this->assertSame([], $view->getSharedWith());
		$this->assertSame([], $view->getFavoredBy());
	}
}//end class
