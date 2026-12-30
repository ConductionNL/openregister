<?php

declare(strict_types=1);

/**
 * A view saved before presentations existed reads as a table
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Search\Db;

use OCA\OpenRegister\Search\Db\View;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A view with no stored presentation is read back as `viewType: table` with
 * no other presentation block, so it renders exactly as before.
 */
#[CoversClass(\OCA\OpenRegister\Search\Db\View::class)]
#[CoversClass(\OCA\OpenRegister\Search\Db\ViewFormatting::class)]
class ViewLegacyPresentationTest extends TestCase {

	/**
	 * A legacy view (no presentation) reads as a bare table.
	 *
	 * @spec openspec/specs/saved-search-views/spec.md#scenario-legacy-view-still-renders-as-table
	 *
	 * @return void
	 */
	public function testAViewWithoutAPresentationReadsAsATable(): void {
		$view = new View();
		$view->setName('Open meldingen');

		$this->assertSame(['viewType' => 'table'], $view->jsonSerialize()['presentation']);
	}//end testAViewWithoutAPresentationReadsAsATable()

	/**
	 * A presentation without a viewType gets table; a declared one is kept as stored.
	 *
	 * @return void
	 */
	public function testAPresentationKeepsWhatItDeclares(): void {
		$view = new View();
		$view->setPresentation(['kanban' => ['groupByField' => 'status']]);
		$this->assertSame(['kanban' => ['groupByField' => 'status'], 'viewType' => 'table'], $view->jsonSerialize()['presentation']);

		$view->setPresentation(['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']]);
		$this->assertSame(['viewType' => 'kanban', 'kanban' => ['groupByField' => 'status']], $view->jsonSerialize()['presentation']);
	}//end testAPresentationKeepsWhatItDeclares()
}//end class
