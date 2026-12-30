<?php

/**
 * Unit tests for a saved view's share list.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Db\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Db\View::class)]
class ViewSharedWithTest extends TestCase {

	public function testANewViewIsSharedWithNobodyAndKeepsTheSharesItIsGiven(): void {
		$view = new View();
		$this->assertSame([], $view->getSharedWith());

		$shares = [['type' => 'group', 'id' => 'vergunningen'], ['type' => 'user', 'id' => 'lars']];
		$view->setSharedWith($shares);

		$this->assertSame($shares, $view->getSharedWith());
		$this->assertArrayHasKey('sharedWith', $view->getUpdatedFields());
	}
}
