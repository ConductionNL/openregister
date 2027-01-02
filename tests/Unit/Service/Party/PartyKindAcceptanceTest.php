<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Party;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Party\PartyDefinition;
use OCA\OpenRegister\Service\Party\PartyKindAcceptance;
use OCA\OpenRegister\Service\Party\PartyLinkRequest;
use OCA\OpenRegister\Service\Party\PartyLinkTarget;
use OCA\OpenRegister\Service\Party\TrustedPartyReaderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A party is linked only in a kind, and a role of that kind, that the object's schema accepts.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */
#[CoversClass(PartyKindAcceptance::class)]
final class PartyKindAcceptanceTest extends TestCase {

	private static function schema(array $kinds): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['partyKinds' => $kinds]);

		return $schema;
	}//end schema()

	private static function request(?string $role, ?string $linkedBy = null): PartyLinkRequest {
		return new PartyLinkRequest(new PartyLinkTarget('object-1', 1, 2), 'party-1', $role, $linkedBy);
	}//end request()

	/**
	 * A reader that finds party-1 as a party of the kind, scoped or unscoped as the test expects.
	 */
	private function parties(?string $kind, bool $unscoped = false): TrustedPartyReaderInterface {
		$parties = $this->createMock(TrustedPartyReaderInterface::class);
		$party   = new ObjectEntity();
		$party->setUuid('party-1');
		$parties->expects($unscoped === true ? $this->once() : $this->never())->method('findUnscoped')->with('party-1')->willReturn($party);
		$parties->expects($unscoped === true ? $this->never() : $this->any())->method('find')->with('party-1')->willReturn($party);
		$parties->method('definitionFor')->willReturn($kind === null ? null : new PartyDefinition(kind: $kind));

		return $parties;
	}//end parties()

	private function refusal(PartyKindAcceptance $acceptance, PartyLinkRequest $request, ?Schema $schema): Exception {
		try {
			$acceptance->assertAccepted($request, $schema);
		} catch (Exception $e) {
			return $e;
		}

		self::fail('The party must be refused.');
	}//end refusal()

	public function testNoSchemaOrNoDeclaredKindsAcceptsWithoutReadingTheParty(): void {
		$parties = $this->createMock(TrustedPartyReaderInterface::class);
		$parties->expects($this->never())->method('find');
		$acceptance = new PartyKindAcceptance($parties);

		$acceptance->assertAccepted(self::request('initiator'), null);
		$acceptance->assertAccepted(self::request('initiator'), self::schema([]));
		$this->addToAssertionCount(1);
	}//end testNoSchemaOrNoDeclaredKindsAcceptsWithoutReadingTheParty()

	public function testADeclaredKindAndRoleIsAccepted(): void {
		$acceptance = new PartyKindAcceptance($this->parties('person'));

		$acceptance->assertAccepted(self::request('initiator'), self::schema([['key' => 'person', 'roles' => ['initiator', 'contact']]]));
		$acceptance->assertAccepted(self::request(null), self::schema([['key' => 'person', 'roles' => ['initiator']]]));
		$acceptance->assertAccepted(self::request('anything'), self::schema([['key' => 'person']]));
		$this->addToAssertionCount(1);
	}//end testADeclaredKindAndRoleIsAccepted()

	public function testAnUndeclaredKindIsRefusedNamingEveryKind(): void {
		$e = $this->refusal(new PartyKindAcceptance($this->parties('company')), self::request(null), self::schema([['key' => 'person'], ['key' => 'household']]));

		$this->assertSame(400, $e->getCode());
		$this->assertSame('Party kind "company" is not one of: person, household', $e->getMessage());
	}//end testAnUndeclaredKindIsRefusedNamingEveryKind()

	public function testARoleTheKindDoesNotHoldIsRefused(): void {
		$e = $this->refusal(new PartyKindAcceptance($this->parties('person')), self::request('owner'), self::schema([['key' => 'person', 'roles' => ['initiator', 'contact']]]));

		$this->assertSame(400, $e->getCode());
		$this->assertSame('Party kind "person" holds only the roles: initiator, contact', $e->getMessage());
	}//end testARoleTheKindDoesNotHoldIsRefused()

	public function testAnUnknownPartyIs404(): void {
		$parties = $this->createMock(TrustedPartyReaderInterface::class);
		$parties->method('find')->willReturn(null);

		$e = $this->refusal(new PartyKindAcceptance($parties), self::request(null), self::schema([['key' => 'person']]));

		$this->assertSame([404, 'Party not found'], [$e->getCode(), $e->getMessage()]);
	}//end testAnUnknownPartyIs404()

	public function testAnObjectWithoutAPartyModelIs400(): void {
		$e = $this->refusal(new PartyKindAcceptance($this->parties(null)), self::request(null), self::schema([['key' => 'person']]));

		$this->assertSame(400, $e->getCode());
		$this->assertSame('Object "party-1" is not a party: its schema declares no party model', $e->getMessage());
	}//end testAnObjectWithoutAPartyModelIs400()

	public function testANamedLinkerReadsThePartyUnscoped(): void {
		$acceptance = new PartyKindAcceptance($this->parties('person', unscoped: true));

		$acceptance->assertAccepted(self::request('initiator', 'import'), self::schema([['key' => 'person']]));
	}//end testANamedLinkerReadsThePartyUnscoped()
}//end class
