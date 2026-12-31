<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for value-object methods no test named: SearchReferenceKey
 * (read and write a search reference at the top level or under a parent; a
 * plural key takes only a list; a null resolution removes the key),
 * RelationMap::uuidsBesides / pathHolding, ShareGrantee::holdsAnyOf (a user or
 * one of their groups, with an accepted permission; nobody without a user id),
 * EmailMessageRef and CardDraft.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\CardDraft;
use OCA\OpenRegister\Service\EmailMessageRef;
use OCA\OpenRegister\Service\Object\RelationMap;
use OCA\OpenRegister\Service\Object\SearchReferenceKey;
use OCA\OpenRegister\Service\Sharing\ShareGrantee;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SearchReferenceKey::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\RelationMap::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sharing\ShareGrantee::class)]
#[CoversClass(\OCA\OpenRegister\Service\EmailMessageRef::class)]
#[CoversClass(\OCA\OpenRegister\Service\CardDraft::class)]
final class KeyMapAndDraftObjectsTest extends TestCase {

	public function testATopLevelSingularKey(): void {
		$key = new SearchReferenceKey([null, 'register', false], 'register');

		$this->assertSame('cases', $key->readFrom(['register' => 'cases']));
		$this->assertSame(3, $key->readFrom(['register' => 3]));
		$this->assertSame(['a'], $key->readFrom(['register' => ['a']]));
		$this->assertNull($key->readFrom(['register' => 1.5]));
		$this->assertNull($key->readFrom([]));
		$this->assertSame(['register' => 7, 'x' => 1], $key->writeTo(['register' => 'cases', 'x' => 1], 7));
		$this->assertSame(['x' => 1], $key->writeTo(['register' => 'cases', 'x' => 1], null));
	}

	public function testAPluralKeyUnderAParent(): void {
		$key = new SearchReferenceKey(['@self', 'schemas', true], 'schema');

		$this->assertSame(['a', 'b'], $key->readFrom(['@self' => ['schemas' => ['a', 'b']]]));
		$this->assertNull($key->readFrom(['@self' => ['schemas' => 'a']]));
		$this->assertNull($key->readFrom(['@self' => 'not a holder']));
		$this->assertNull($key->readFrom(['schemas' => ['a']]));
		$this->assertSame(
			['@self' => ['schemas' => [1, 2], 'owner' => 'o'], 'q' => 1],
			$key->writeTo(['@self' => ['schemas' => ['a', 'b'], 'owner' => 'o'], 'q' => 1], [1, 2])
		);
		$this->assertSame(['@self' => ['owner' => 'o']], $key->writeTo(['@self' => ['schemas' => ['a'], 'owner' => 'o']], null));
		$this->assertSame('schema', $key->kind);
	}

	public function testUuidsBesidesTheObjectItself(): void {
		$map = new RelationMap(['owner' => 'u1', 'members' => ['u2', 'u1', '', null, 3, 'self'], 'self' => 'self', 'empty' => []]);

		$this->assertSame(['u1', 'u2', 'self'], array_values($map->uuidsBesides(null)));
		$this->assertSame(['u1', 'u2'], array_values($map->uuidsBesides('self')));
		$this->assertSame([], (new RelationMap([]))->uuidsBesides('x'));
	}

	public function testPathHolding(): void {
		$map = new RelationMap([
			0 => 'skipped-numeric-path-u9',
			'owner' => 'https://example.org/objects/u1',
			'members' => ['u2', 'https://example.org/objects/u3'],
		]);

		$this->assertSame('owner', $map->pathHolding('u1'));
		$this->assertSame('members.1', $map->pathHolding('u3'));
		$this->assertSame('members.0', $map->pathHolding('u2'));
		$this->assertNull($map->pathHolding('u9'));
		$this->assertNull($map->pathHolding(''));
	}

	public function testShareGranteeHoldsAnyOf(): void {
		$entries = [
			['type' => 'user', 'id' => 'sanne', 'permission' => 'read'],
			['type' => 'group', 'id' => 'auditors', 'permission' => 'write'],
			['type' => 'user', 'id' => 'other', 'permission' => 'write'],
		];
		$grantee = new ShareGrantee('sanne', ['auditors']);

		$this->assertTrue($grantee->holdsAnyOf($entries, ['read']));
		$this->assertTrue($grantee->holdsAnyOf($entries, ['write']));
		$this->assertFalse($grantee->holdsAnyOf($entries, ['delete']));
		$this->assertFalse((new ShareGrantee('sanne', []))->holdsAnyOf($entries, ['write']));
		$this->assertFalse((new ShareGrantee('auditors', []))->holdsAnyOf([['type' => 'group', 'id' => 'auditors', 'permission' => 'read']], ['read']));
		$this->assertFalse((new ShareGrantee('', ['auditors']))->holdsAnyOf($entries, ['write']));
		$this->assertFalse($grantee->holdsAnyOf([], ['read']));
	}

	public function testEmailMessageRef(): void {
		$ref = new EmailMessageRef(4, '1234');

		$this->assertSame(1234, $ref->messageNumber());
		$this->assertNull($ref->uidForMatch());
		$withUid = $ref->withUid('<abc@mail>');
		$this->assertSame('<abc@mail>', $withUid->uidForMatch());
		$this->assertNull($ref->uidForMatch());
		$this->assertNull($ref->withUid('')->uidForMatch());
		$this->assertSame(0, (new EmailMessageRef(4, '<id@mail>'))->messageNumber());
	}

	public function testCardDraftDescriptionLinksTheObject(): void {
		$draft = new CardDraft('Review', 9);

		$this->assertSame('[Object: u1](/apps/openregister/objects/u1)', $draft->descriptionFor('u1'));
		$this->assertSame(
			"Check the permit\n\n[Object: u1](/apps/openregister/objects/u1)",
			$draft->withDetails('Check the permit', null)->descriptionFor('u1')
		);
		$this->assertSame('[Object: u1](/apps/openregister/objects/u1)', $draft->withDetails('', null)->descriptionFor('u1'));
	}

	public function testCardDraftBoardAndDueDate(): void {
		$draft = new CardDraft('Review', 9);
		$onBoard = $draft->onBoard(3);

		$this->assertSame(0, $draft->boardId());
		$this->assertSame(3, $onBoard->boardId());
		$this->assertNull($draft->dueDateTime());
		$this->assertNull($draft->withDetails(null, '')->dueDateTime());
		$this->assertNull($draft->withDetails(null, 'not a date')->dueDateTime());
		$this->assertSame('not a date', $draft->withDetails(null, 'not a date')->duedate());
		$this->assertSame('2027-02-01', $onBoard->withDetails(null, '2027-02-01')->dueDateTime()?->format('Y-m-d'));
		$this->assertSame(3, $onBoard->withDetails(null, '2027-02-01')->boardId());
	}
}
