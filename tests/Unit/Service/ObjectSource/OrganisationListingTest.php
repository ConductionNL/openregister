<?php

/**
 * OrganisationListingTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\ObjectSource\OrganisationActingUser;
use OCA\OpenRegister\Service\ObjectSource\OrganisationListing;
use OCA\OpenRegister\Service\ObjectSource\OrganisationSourceContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Which organisations the acting user sees: an administrator all of them, a
 * member their own, an anonymous caller none, and a failing read nothing.
 *
 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
 */
class OrganisationListingTest extends TestCase {

	private OrganisationMapperInterface&MockObject $mapper;

	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mocks the listing's context holds.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper  = $this->createMock(OrganisationMapperInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->groups  = $this->createMock(IGroupManager::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Build the listing over the mocks, with no app publication.
	 *
	 * @return OrganisationListing
	 */
	private function listing(): OrganisationListing {
		return new OrganisationListing(
			new OrganisationSourceContext(
				[
					'organisationMapper'  => $this->mapper,
					'actingUser'          => new OrganisationActingUser($this->session, $this->groups),
					'logger'              => $this->logger,
					'organisationService' => $this->createMock(OrganisationServiceInterface::class),
					'publication'         => null,
					'projected'           => [],
				]
			)
		);
	}//end listing()

	/**
	 * Build an organisation.
	 *
	 * @param string      $name     The name.
	 * @param string|null $oin      The OIN.
	 * @param string|null $mergedInto The survivor's uuid when merged away.
	 *
	 * @return Organisation
	 */
	private function organisation(string $name, ?string $oin=null, ?string $mergedInto=null): Organisation {
		$organisation = new Organisation();
		$organisation->setName($name);
		$organisation->setOin($oin);
		$organisation->setMergedInto($mergedInto);
		return $organisation;
	}//end organisation()

	/**
	 * Sign a user in, as an administrator or not.
	 *
	 * @param bool $isAdmin Whether the user is an administrator.
	 *
	 * @return void
	 */
	private function signIn(bool $isAdmin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->session->method('getUser')->willReturn($user);
		$this->groups->method('isAdmin')->with('alice')->willReturn($isAdmin);
	}//end signIn()

	/**
	 * A merged-away organisation is never offered, and a search matches name or OIN, case-insensitively.
	 *
	 * @return void
	 */
	public function testMatchingDropsMergedAndSearchesNameAndOin(): void {
		$town   = $this->organisation(name: 'Gemeente Utrecht', oin: '00000001');
		$other  = $this->organisation(name: 'Acme', oin: '00000002');
		$merged = $this->organisation(name: 'Gemeente Utrecht oud', mergedInto: 'survivor-uuid');
		$all    = [$town, $other, $merged];

		self::assertSame([$town, $other], array_values(OrganisationListing::matching(organisations: $all, search: '')));
		self::assertSame([$town], array_values(OrganisationListing::matching(organisations: $all, search: 'UTRECHT')));
		self::assertSame([$other], array_values(OrganisationListing::matching(organisations: $all, search: '0000002')));
		self::assertSame([], array_values(OrganisationListing::matching(organisations: $all, search: 'nothing like it')));
	}//end testMatchingDropsMergedAndSearchesNameAndOin()

	/**
	 * An administrator sees the mapper's page of every organisation, narrowed by the search.
	 *
	 * @return void
	 */
	public function testAdministratorSeesEveryOrganisationMatchingTheSearch(): void {
		$this->signIn(isAdmin: true);
		$town  = $this->organisation(name: 'Gemeente Utrecht');
		$other = $this->organisation(name: 'Acme');
		$this->mapper->expects(self::once())->method('findAll')->with(5, 10, [])->willReturn([$town, $other]);

		$rows = $this->listing()->visible(query: ['limit' => 5, 'offset' => 10, 'search' => 'acme']);

		self::assertSame([$other], $rows);
	}//end testAdministratorSeesEveryOrganisationMatchingTheSearch()

	/**
	 * A member sees only their own organisations.
	 *
	 * @return void
	 */
	public function testMemberSeesOnlyTheirOwnOrganisations(): void {
		$this->signIn(isAdmin: false);
		$own = $this->organisation(name: 'Own org');
		$this->mapper->expects(self::never())->method('findAll');
		$this->mapper->method('findByUserId')->with('alice')->willReturn([$own]);

		self::assertSame([$own], $this->listing()->visible(query: []));
	}//end testMemberSeesOnlyTheirOwnOrganisations()

	/**
	 * An anonymous caller sees nothing when no app publishes an organisation.
	 *
	 * @return void
	 */
	public function testAnonymousCallerSeesNothingWithoutPublication(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->mapper->expects(self::never())->method('findByUserId');

		self::assertSame([], $this->listing()->visible(query: []));
	}//end testAnonymousCallerSeesNothingWithoutPublication()

	/**
	 * A failing read lists nothing and is logged: the listing fails closed.
	 *
	 * @return void
	 */
	public function testFailedReadFailsClosedAndIsLogged(): void {
		$this->signIn(isAdmin: false);
		$this->mapper->method('findByUserId')->willThrowException(new Exception('db down'));
		$this->logger->expects(self::once())->method('warning')->with(self::stringContains('db down'));

		self::assertSame([], $this->listing()->visible(query: []));
	}//end testFailedReadFailsClosedAndIsLogged()

	/**
	 * Following a uuid returns the organisation the mapper resolves, and null when the read fails.
	 *
	 * @return void
	 */
	public function testFollowedReturnsTheOrganisationOrNullWhenUnreadable(): void {
		$survivor = $this->organisation(name: 'Survivor');
		$this->mapper->method('findByUuidFollowingMerge')->willReturnCallback(
			static function (string $uuid) use ($survivor): Organisation {
				if ($uuid === 'known') {
					return $survivor;
				}

				throw new Exception('not found');
			}
		);
		$this->logger->expects(self::once())->method('debug');

		self::assertSame($survivor, $this->listing()->followed(uuid: 'known'));
		self::assertNull($this->listing()->followed(uuid: 'unknown'));
	}//end testFollowedReturnsTheOrganisationOrNullWhenUnreadable()
}//end class
