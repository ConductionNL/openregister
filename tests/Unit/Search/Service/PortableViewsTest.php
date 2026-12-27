<?php

/**
 * PortableViews: a stored view row read into its portable fields, and exported fields restored as a private view.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Kernel\Contracts\Search\PortableViewsInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\SearchWiring;
use OCA\OpenRegister\Search\Service\PortableViews;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Search\Service\PortableViews
 * @uses   \OCA\OpenRegister\Search\Db\View
 */
final class PortableViewsTest extends TestCase {

	/**
	 * A stored row leaves as its name, description, default flag, query and presentation, nothing else.
	 */
	public function testARowBecomesItsPortableFields(): void {
		$views = new PortableViews(views: $this->createMock(ViewMapperInterface::class));

		$fields = $views->fields(
			row: [
				'id' => 4,
				'name' => 'Mijn open zaken',
				'description' => 'Alles wat op mij wacht',
				'owner' => 'alice',
				'is_public' => true,
				'is_default' => true,
				'query' => '{"registers":[3]}',
				'presentation' => '{"type":"table"}',
				'favored_by' => '["bob"]',
			]
		);

		$this->assertSame(
			[
				'name' => 'Mijn open zaken',
				'description' => 'Alles wat op mij wacht',
				'isDefault' => true,
				'query' => ['registers' => [3]],
				'presentation' => ['type' => 'table'],
			],
			$fields
		);
	}//end testARowBecomesItsPortableFields()

	/**
	 * A row without a query still leaves with an empty query.
	 */
	public function testARowWithoutAQueryLeavesWithAnEmptyOne(): void {
		$views = new PortableViews(views: $this->createMock(ViewMapperInterface::class));

		$fields = $views->fields(row: ['id' => 5, 'name' => 'Leeg', 'query' => null]);

		$this->assertSame([], $fields['query']);
		$this->assertFalse($fields['isDefault']);
		$this->assertNull($fields['presentation']);
	}//end testARowWithoutAQueryLeavesWithAnEmptyOne()

	/**
	 * Restored fields are stored as a private view of the new owner, whatever the export said about sharing.
	 */
	public function testRestoredFieldsAreStoredAsAPrivateViewOfTheOwner(): void {
		$inserted = [];
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (View $view) use (&$inserted): View {
				$inserted[] = $view;
				return $view;
			}
		);

		(new PortableViews(views: $mapper))->restorePrivate(
			fields: ['name' => 'Mijn open zaken', 'description' => 7, 'isDefault' => true, 'isPublic' => true, 'query' => ['registers' => ['3']], 'presentation' => 'table'],
			owner: 'carol'
		);

		$this->assertSame('Mijn open zaken', $inserted[0]->getName());
		$this->assertNull($inserted[0]->getDescription());
		$this->assertSame('carol', $inserted[0]->getOwner());
		$this->assertFalse($inserted[0]->getIsPublic());
		$this->assertTrue($inserted[0]->getIsDefault());
		$this->assertSame(['registers' => ['3']], $inserted[0]->getQuery());
		$this->assertNull($inserted[0]->getPresentation());
	}//end testRestoredFieldsAreStoredAsAPrivateViewOfTheOwner()

	/**
	 * Search binds the contract to this class, so the platform's migrator gets it from the container.
	 */
	public function testSearchBindsTheContract(): void {
		$this->assertSame(PortableViews::class, SearchWiring::BINDINGS[PortableViewsInterface::class]);
		$this->assertInstanceOf(PortableViewsInterface::class, new PortableViews(views: $this->createMock(ViewMapperInterface::class)));
	}//end testSearchBindsTheContract()
}//end class
