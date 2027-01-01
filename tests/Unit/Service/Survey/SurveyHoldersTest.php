<?php

/**
 * Survey and folder-share holder tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Survey
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Survey;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\FolderCaller;
use OCA\OpenRegister\Service\Rbac\FolderSharer;
use OCA\OpenRegister\Service\Survey\InvitationDraft;
use OCA\OpenRegister\Service\Survey\InvitationLinkGrant;
use OCA\OpenRegister\Service\Survey\SurveySibling;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;

/**
 * The small read-only holders a survey invitation and a folder share pass between steps.
 */
final class SurveyHoldersTest extends TestCase {

	/**
	 * A sibling keeps the object it is looked up within and its slug.
	 *
	 * @return void
	 */
	public function testASiblingKeepsItsObjectAndSlug(): void {
		$within  = new ObjectEntity();
		$sibling = new SurveySibling($within, 'second-round');

		$this->assertSame($within, $sibling->within);
		$this->assertSame('second-round', $sibling->slug);
	}//end testASiblingKeepsItsObjectAndSlug()

	/**
	 * A link grant keeps who minted it and the exact moment it expires.
	 *
	 * @return void
	 */
	public function testALinkGrantKeepsItsMinterAndExpiry(): void {
		$expiry = new DateTimeImmutable('2027-01-31T23:59:59+00:00');
		$grant  = new InvitationLinkGrant('coordinator', $expiry);

		$this->assertSame('coordinator', $grant->minter);
		$this->assertSame($expiry, $grant->expiry);
	}//end testALinkGrantKeepsItsMinterAndExpiry()

	/**
	 * A draft keeps the table it is written to and its data unchanged.
	 *
	 * @return void
	 */
	public function testADraftKeepsItsTableAndData(): void {
		$table = new RegisterSchema(new Register(), new Schema());
		$draft = new InvitationDraft($table, ['email' => 'a@example.org', 'round' => 2]);

		$this->assertSame($table, $draft->table);
		$this->assertSame(['email' => 'a@example.org', 'round' => 2], $draft->data);
	}//end testADraftKeepsItsTableAndData()

	/**
	 * A folder sharer keeps the folder's caller and the account it shares with.
	 *
	 * @return void
	 */
	public function testAFolderSharerKeepsItsCallerAndAccount(): void {
		$caller = new FolderCaller($this->createStub(Folder::class), 'alice');
		$sharer = new FolderSharer($caller, 'bob');

		$this->assertSame($caller, $sharer->caller);
		$this->assertSame('alice', $sharer->caller->uid);
		$this->assertSame('bob', $sharer->account);
	}//end testAFolderSharerKeepsItsCallerAndAccount()

	/**
	 * None of them can be changed after it is made.
	 *
	 * @return void
	 */
	public function testTheHoldersAreReadOnly(): void {
		$grant = new InvitationLinkGrant('coordinator', new DateTimeImmutable());

		$this->expectException(\Error::class);
		$grant->minter = 'someone else';
	}//end testTheHoldersAreReadOnly()
}//end class
