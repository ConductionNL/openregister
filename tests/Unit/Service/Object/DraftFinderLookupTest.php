<?php

/**
 * Unit tests for how DraftFinderLookup reads drafts: what it asks the object store.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Contract\ObjectFindOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftAddress;
use OCA\OpenRegister\Service\Object\DraftFinder;
use OCA\OpenRegister\Service\Object\DraftListLens;
use OCA\OpenRegister\Service\Object\DraftOwner;
use OCA\OpenRegister\Service\Object\OwnDraftSearch;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * The owner's draft is read without RBAC, multitenancy or an audit entry, and listed through the draft lens.
 *
 * DraftFinderTest covers which draft is returned; this test covers what the lookup asks for.
 */
class DraftFinderLookupTest extends TestCase {

	/**
	 * A register with id 10.
	 *
	 * @var Register
	 */
	private Register $register;

	/**
	 * A schema with id 1.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	protected function setUp(): void {
		$this->register = new Register();
		$this->register->setId(10);
		$this->schema = new Schema();
		$this->schema->setId(1);
	}//end setUp()

	public function testADraftIsReadInItsDestinationWithoutRbacMultitenancyOrAudit(): void {
		$calls   = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturnCallback(
			static function (string|int $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$calls): ?ObjectEntity {
				$calls[] = ['id' => $id, 'options' => $options, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return null;
			}
		);

		$finder = new DraftFinder(objects: $objects);
		$found  = $finder->own(
			address: new DraftAddress(register: $this->register, schema: $this->schema, draftId: 'draft-1'),
			owner: DraftOwner::portalSubject(subjectRef: 'subject-1')
		);

		$this->assertNull($found);
		$this->assertSame('draft-1', $calls[0]['id']);
		$this->assertSame($this->register, $calls[0]['options']->register);
		$this->assertSame($this->schema, $calls[0]['options']->schema);
		$this->assertFalse($calls[0]['options']->audit, 'Looking up a draft must not write an audit entry.');
		$this->assertFalse($calls[0]['rbac']);
		$this->assertFalse($calls[0]['multitenancy']);
	}//end testADraftIsReadInItsDestinationWithoutRbacMultitenancyOrAudit()

	public function testNoOwnerAsksNothing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');

		$finder = new DraftFinder(objects: $objects);

		$this->assertNull($finder->own(
			address: new DraftAddress(register: $this->register, schema: $this->schema, draftId: 'draft-1'),
			owner: null
		));
	}//end testNoOwnerAsksNothing()

	public function testTheOwnersDraftsAreListedThroughTheDraftLensWithoutRbacOrMultitenancy(): void {
		$calls   = [];
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('searchObjects')->willReturnCallback(
			static function (array $query = [], bool $_rbac = true, bool $_multitenancy = true) use (&$calls): array {
				$calls[] = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return [];
			}
		);

		$finder = new DraftFinder(objects: $objects);
		$found  = $finder->newest(
			search: new OwnDraftSearch(register: $this->register, schema: $this->schema, owner: DraftOwner::portalSubject(subjectRef: 'subject-1'))
		);

		$this->assertNull($found);
		$this->assertSame('true', $calls[0]['query'][DraftListLens::PARAMETER], 'A list hides drafts unless the lens asks for them.');
		$this->assertFalse($calls[0]['rbac']);
		$this->assertFalse($calls[0]['multitenancy']);
	}//end testTheOwnersDraftsAreListedThroughTheDraftLensWithoutRbacOrMultitenancy()
}//end class
