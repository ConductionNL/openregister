<?php

/**
 * Unit tests for PartyMergeReversal: undoing a party merge moves links back, restores
 * absorbed links, and leaves links of other operations alone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Listener\Support\PartyMergeMemos;
use OCA\OpenRegister\Listener\Support\PartyMergeReversal;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Moved links go back to their old party, absorbed links are re-inserted, and the memo is dropped.
 */
class PartyMergeReversalTest extends TestCase {

	/**
	 * The link mapper.
	 *
	 * @var ContactLinkMapperInterface&MockObject
	 */
	private ContactLinkMapperInterface&MockObject $links;

	protected function setUp(): void {
		$this->links = $this->createMock(ContactLinkMapperInterface::class);
	}

	/**
	 * A link to the survivor carrying the given memo and other metadata.
	 *
	 * @param array<string, mixed> $memo  The merge memo.
	 * @param array<string, mixed> $other Other metadata kept beside it.
	 *
	 * @return ContactLink
	 */
	private function link(array $memo, array $other = []): ContactLink {
		$link = new ContactLink();
		$link->setPartyUuid('survivor');
		$link->setContactUid(ContactLink::partyUid(partyUuid: 'survivor'));
		$link->setMetadata((string)json_encode($other + [PartyMergeMemos::KEY => $memo]));
		return $link;
	}

	private function reverse(ContactLink ...$found): void {
		$this->links->method('findByOperationMemo')->with('op-1')->willReturn($found);
		(new PartyMergeReversal($this->links, new PartyMergeMemos()))->reverse('op-1');
	}

	public function testAMovedLinkGoesBackToItsOldPartyWithoutTheMemo(): void {
		$link = $this->link(['operation' => 'op-1', 'mode' => 'moved', 'from' => 'old'], ['source' => 'import']);
		$this->links->expects($this->once())->method('update')->with($link);
		$this->links->expects($this->never())->method('insert');

		$this->reverse($link);

		$this->assertSame('old', $link->getPartyUuid());
		$this->assertSame(ContactLink::partyUid(partyUuid: 'old'), $link->getContactUid());
		$this->assertSame('{"source":"import"}', $link->getMetadata());
	}

	public function testAMovedLinkWithOnlyTheMemoEndsWithNoMetadata(): void {
		$link = $this->link(['operation' => 'op-1', 'from' => 'old']);

		$this->reverse($link);

		$this->assertNull($link->getMetadata());
	}

	public function testALinkOfAnotherOperationIsLeftAlone(): void {
		$link = $this->link(['operation' => 'op-2', 'from' => 'old']);
		$this->links->expects($this->never())->method('update');

		$this->reverse($link);

		$this->assertSame('survivor', $link->getPartyUuid());
	}

	public function testAMemoWithoutAFromPartyChangesNothing(): void {
		$this->links->expects($this->never())->method('update');
		$this->links->expects($this->never())->method('insert');

		$this->reverse(
			$this->link(['operation' => 'op-1', 'mode' => 'moved']),
			$this->link(['operation' => 'op-1', 'mode' => 'absorbed', 'absorbed' => ['role' => 'x']])
		);
	}

	public function testAnAbsorbedLinkIsReinsertedForTheOldPartyAndTheSurvivorLosesTheMemo(): void {
		$inserted = null;
		$this->links->method('newPartyLink')->willReturnCallback(static fn (): ContactLink => new ContactLink());
		$this->links->expects($this->once())->method('insert')->willReturnCallback(static function (ContactLink $restored) use (&$inserted): ContactLink {
			$inserted = $restored;
			return $restored;
		});
		$survivor = $this->link([
			'operation' => 'op-1',
			'mode'      => 'absorbed',
			'from'      => 'old',
			'absorbed'  => [
				'objectUuid'   => 'obj-9',
				'partyKind'    => ' person ',
				'registerId'   => '4',
				'schemaId'     => '12',
				'role'         => 'applicant',
				'displayName'  => '',
				'email'        => 'a@example.org',
				'primaryParty' => true,
				'linkedBy'     => 'admin',
				'validFrom'    => '2026-01-01',
				'validUntil'   => 'not a date',
			],
		]);
		$this->links->expects($this->once())->method('update')->with($survivor);

		$this->reverse($survivor);

		$this->assertInstanceOf(ContactLink::class, $inserted);
		$this->assertSame('obj-9', $inserted->getObjectUuid());
		$this->assertSame('old', $inserted->getPartyUuid());
		$this->assertSame(ContactLink::partyUid(partyUuid: 'old'), $inserted->getContactUid());
		$this->assertSame('person', $inserted->getPartyKind());
		$this->assertSame(4, $inserted->getRegisterId());
		$this->assertSame(12, $inserted->getSchemaId());
		$this->assertSame('applicant', $inserted->getRole());
		$this->assertNull($inserted->getDisplayName());
		$this->assertSame('a@example.org', $inserted->getEmail());
		$this->assertTrue($inserted->getPrimaryParty());
		$this->assertSame('admin', $inserted->getLinkedBy());
		$this->assertSame('2026-01-01', $inserted->getValidFrom()?->format('Y-m-d'));
		$this->assertNull($inserted->getValidUntil());
		$this->assertNotNull($inserted->getLinkedAt());
		$this->assertSame('survivor', $survivor->getPartyUuid());
		$this->assertNull($survivor->getMetadata());
	}

	public function testAnAbsorbedLinkWithoutItsSnapshotIsNotRestored(): void {
		$this->links->expects($this->never())->method('insert');
		$this->links->expects($this->never())->method('update');

		$this->reverse($this->link(['operation' => 'op-1', 'mode' => 'absorbed', 'from' => 'old', 'absorbed' => 'gone']));
	}
}
