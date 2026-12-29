<?php
/**
 * The party services write contact links through the Kernel PartyLinkRecordInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Db\ContactLink;
use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Kernel\Contracts\ContactLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\PartyLinkRecordInterface;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

/**
 * The Processes party classes no longer name the Integrations entity, so it leaves the exposed set.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-holds-a-typed-role-on-an-object-for-a-period-req-prm-001
 */
final class ProcessesPartyLinkRecordPortTest extends TestCase {

	/**
	 * The Processes files that read and write party links.
	 */
	private const PARTY_FILES = [
		'lib/Service/Party/PartyIndicatorGuard.php',
		'lib/Service/Party/PartyMergeCarry.php',
		'lib/Service/Party/PartyLinkWriter.php',
		'lib/Service/Party/PartyRoleService.php',
		'lib/Listener/Support/PartyMergeReversal.php',
	];

	/**
	 * None of the party files names the entity class.
	 *
	 * @return void
	 */
	public function testPartyFilesDoNotNameTheEntity(): void {
		$root = dirname(__DIR__, 3);
		foreach (self::PARTY_FILES as $file) {
			$source = (string) file_get_contents($root . '/' . $file);
			$this->assertStringNotContainsString('use OCA\\OpenRegister\\Db\\ContactLink;', $source, $file);
			$this->assertDoesNotMatchRegularExpression('/\\bnew ContactLink\\b|\\bContactLink::/', $source, $file);
		}
	}//end testPartyFilesDoNotNameTheEntity()

	/**
	 * The entity implements the contract, which keeps the read view the events carry.
	 *
	 * @return void
	 */
	public function testEntityImplementsTheContract(): void {
		$link = new ContactLink();
		$this->assertInstanceOf(PartyLinkRecordInterface::class, $link);
		$this->assertInstanceOf(ContactLinkInterface::class, $link);
		$this->assertSame('party:', ContactLink::PARTY_UID_PREFIX);
		$this->assertSame('party:abc', ContactLink::partyUid(partyUuid: 'abc'));
	}//end testEntityImplementsTheContract()

	/**
	 * The mapper hands out a fresh, unsaved row on every call.
	 *
	 * @return void
	 */
	public function testMapperHandsOutAFreshRow(): void {
		$mapper = new ContactLinkMapper($this->createMock(IDBConnection::class));
		$first  = $mapper->newPartyLink();
		$second = $mapper->newPartyLink();

		$this->assertInstanceOf(ContactLink::class, $first);
		$this->assertNotSame($first, $second);
		$this->assertNull($first->getId());
		$this->assertSame([], $first->getUpdatedFields());
	}//end testMapperHandsOutAFreshRow()
}//end class
