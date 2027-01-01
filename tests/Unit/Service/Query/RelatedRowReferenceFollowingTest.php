<?php

/**
 * Following a reference property for an order on a field of the referenced object.
 *
 * An order that cannot follow its key is refused naming the order key, never
 * skipped: a skipped order answers the list in an order nobody asked for. A list
 * of references has no single row to sort by, and an order through a property
 * the caller may not read would reveal the hidden values through the sort.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Query;

use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicTableHandler;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Service\Query\PropertyReadGuard;
use OCA\OpenRegister\Service\Query\ReferencedField;
use OCA\OpenRegister\Service\Query\RelatedRowAccess;
use OCA\OpenRegister\Service\Query\RelatedRowFilter;
use OCA\OpenRegister\Service\Query\RelatedRowLookups;
use OCA\OpenRegister\Service\Query\RelatedRowNames;
use OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Service\Query\RelatedRowReferenceFollowing::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\ReferencedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\ReferenceFilterParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowAccess::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Query\RelatedRowNames::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\SchemaRefInRegister::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Query\ReferenceRegister::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Schemas\ReferenceFilterDeclaration::class)]
class RelatedRowReferenceFollowingTest extends TestCase {

	/**
	 * A single readable reference is followed: the referenced schema and a forward filter on the field.
	 *
	 * @return void
	 */
	public function testASingleReadableReferenceIsFollowed(): void {
		[$referenced, $filter] = $this->following(readable: true)->followedForOrder(
			reference: new ReferencedField(schema: $this->request(list: false), property: 'aanvrager', field: 'naam'),
			key: '_order[aanvrager.naam]'
		);

		$this->assertSame(12, $referenced->getId());
		$this->assertSame(RelatedRowFilter::DIRECTION_FORWARD, $filter->direction);
		$this->assertSame('aanvrager', $filter->foreignKey);
		$this->assertFalse($filter->throughList);
	}//end testASingleReadableReferenceIsFollowed()

	/**
	 * A list of references has no single row to sort by, so the order is refused.
	 *
	 * @return void
	 */
	public function testAListReferenceIsRefused(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage("_order[aanvrager.naam] cannot be ordered on: 'aanvrager' holds a list of references.");

		$this->following(readable: true)->followedForOrder(
			reference: new ReferencedField(schema: $this->request(list: true), property: 'aanvrager', field: 'naam'),
			key: '_order[aanvrager.naam]'
		);
	}//end testAListReferenceIsRefused()

	/**
	 * An order through a property the caller may not read is refused without naming why.
	 *
	 * @return void
	 */
	public function testAnUnreadableReferenceIsRefused(): void {
		$this->expectException(RelatedRowFilterNotSupportedException::class);
		$this->expectExceptionMessage('_order[aanvrager.naam] cannot be ordered on.');

		$this->following(readable: false)->followedForOrder(
			reference: new ReferencedField(schema: $this->request(list: false), property: 'aanvrager', field: 'naam'),
			key: '_order[aanvrager.naam]'
		);
	}//end testAnUnreadableReferenceIsRefused()

	/**
	 * A property that is no reference is refused naming the order key, not the facet key the parser speaks of.
	 *
	 * @return void
	 */
	public function testANonReferenceIsRefusedNamingTheOrderKey(): void {
		try {
			$this->following(readable: true)->followedForOrder(
				reference: new ReferencedField(schema: $this->request(list: false), property: 'titel', field: 'naam'),
				key: '_order[titel.naam]'
			);
			$this->fail('An order through a plain property was followed.');
		} catch (RelatedRowFilterNotSupportedException $e) {
			$this->assertStringStartsWith('_order[titel.naam] cannot be ordered on: ', $e->getMessage());
			$this->assertStringContainsString("the property 'titel' is not a reference", $e->getMessage());
			$this->assertStringNotContainsString('_facets', $e->getMessage());
		}
	}//end testANonReferenceIsRefusedNamingTheOrderKey()

	/**
	 * The follower over a schema mapper that knows `person`, with a guard that allows or withholds every read.
	 *
	 * @param bool $readable What the guard answers for every property.
	 *
	 * @return RelatedRowReferenceFollowing The follower.
	 */
	private function following(bool $readable): RelatedRowReferenceFollowing {
		$person  = $this->person();
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findBySlug')->willReturnCallback(static fn (string $slug): array => ($slug === 'person' ? [$person] : []));
		$schemas->method('find')->willReturn($person);

		$guard = $this->createMock(PropertyReadGuard::class);
		$guard->method('mayRead')->willReturn($readable);

		return new RelatedRowReferenceFollowing(
			names: new RelatedRowNames(
				lookups: new RelatedRowLookups(schemaMapper: $schemas, tableHandler: $this->createMock(MagicTableHandler::class)),
				logger: new NullLogger()
			),
			access: new RelatedRowAccess(rbac: $this->createMock(MagicRbacHandler::class), logger: new NullLogger(), guard: $guard)
		);
	}//end following()

	/**
	 * The referenced person schema.
	 *
	 * @return Schema The schema.
	 */
	private function person(): Schema {
		$person = new Schema();
		$person->setId(12);
		$person->setProperties(['woonplaats' => ['type' => 'string'], 'naam' => ['type' => 'string']]);

		return $person;
	}//end person()

	/**
	 * The request schema, whose `aanvrager` holds one person or a list of them.
	 *
	 * @param bool $list Whether `aanvrager` is a list of references.
	 *
	 * @return Schema The schema.
	 */
	private function request(bool $list): Schema {
		$reference = ['type' => 'string', 'format' => 'uuid', '$ref' => 'person'];
		if ($list === true) {
			$reference = ['type' => 'array', 'items' => ['type' => 'string', '$ref' => 'person']];
		}

		$request = new Schema();
		$request->setId(7);
		$request->setProperties(['aanvrager' => $reference, 'titel' => ['type' => 'string']]);

		return $request;
	}//end request()
}//end class
