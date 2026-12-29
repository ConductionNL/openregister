<?php

/**
 * Tests that the party link presence port finds a link by object, party uid and role.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\ContactLink
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-parties-on-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\ContactLink;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLink\PartyLinkPresence;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use OCA\OpenRegister\Db\IntegrationsMapperBindings;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkPresenceInterface;
use OCA\OpenRegister\Service\PersonLinkRef;
use PHPUnit\Framework\TestCase;

/**
 * The port asks the mapper with the party's contact uid and answers whether a row came back.
 */
class PartyLinkPresenceTest extends TestCase {

	/**
	 * A link row found means linked; none found means not linked.
	 *
	 * @return void
	 */
	public function testALinkIsThereOnlyWhenTheMapperFindsOne(): void {
		$links = $this->createMock(originalClassName: ContactLinkMapperInterface::class);
		$links->expects($this->exactly(count: 2))->method(constraint: 'findByObjectContactAndRole')
			->with(new PersonLinkRef(objectUuid: 'obj-1', contactUid: ContactLink::partyUid(partyUuid: 'party-1'), role: 'gemachtigde'))
			->willReturnOnConsecutiveCalls(new ContactLink(), null);

		$presence = new PartyLinkPresence(links: $links);

		$this->assertTrue(condition: $presence->isLinked(objectUuid: 'obj-1', partyUuid: 'party-1', role: 'gemachtigde'));
		$this->assertFalse(condition: $presence->isLinked(objectUuid: 'obj-1', partyUuid: 'party-1', role: 'gemachtigde'));
	}//end testALinkIsThereOnlyWhenTheMapperFindsOne()

	/**
	 * Integrations binds the port to this class in its own map.
	 *
	 * @return void
	 */
	public function testIntegrationsBindsThePort(): void {
		$this->assertSame(expected: PartyLinkPresence::class, actual: IntegrationsMapperBindings::BINDINGS[PartyLinkPresenceInterface::class]);
	}//end testIntegrationsBindsThePort()
}//end class
