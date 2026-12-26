<?php

/**
 * The organisation projection's read and delete scenarios, through the provider.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/organisation-projection/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\OrganisationActingUser;
use OCA\OpenRegister\Service\ObjectSource\OrganisationObjectSourceProvider;
use OCA\OpenRegister\Service\ObjectSource\SourcedTable;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A signed-in non-admin user "alice" reads organisations by uuid.
 */
class OrganisationProjectionScenarioTest extends TestCase {

	/**
	 * The organisation store double.
	 *
	 * @var OrganisationMapper&MockObject
	 */
	private $organisations;

	protected function setUp(): void {
		$this->organisations = $this->createMock(OrganisationMapper::class);
	}//end setUp()

	/**
	 * The provider, acting as alice.
	 *
	 * @return OrganisationObjectSourceProvider The provider.
	 */
	private function provider(): OrganisationObjectSourceProvider {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($alice);

		return new OrganisationObjectSourceProvider(
			organisationMapper: $this->organisations,
			actingUser: new OrganisationActingUser(userSession: $session, groupManager: $this->createMock(IGroupManager::class)),
			logger: $this->createMock(LoggerInterface::class),
			organisationService: $this->createMock(OrganisationService::class)
		);
	}//end provider()

	/**
	 * An organisation, optionally with alice as a member.
	 *
	 * @param string $uuid   The uuid.
	 * @param bool   $member Whether alice belongs to it.
	 *
	 * @return Organisation The organisation.
	 */
	private static function organisation(string $uuid, bool $member): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setName('Organisation ' . $uuid);
		if ($member === true) {
			$organisation->addUser('alice');
		}

		return $organisation;
	}//end organisation()

	/**
	 * The sourced table the provider is asked about.
	 *
	 * @return SourcedTable The table.
	 */
	private static function source(): SourcedTable {
		return new SourcedTable(new RegisterSchema(new Register(), new Schema()));
	}//end source()

	/**
	 * @spec openspec/specs/organisation-projection/spec.md#scenario-a-reference-to-a-merged-organisation-still-resolves
	 */
	public function testAReferenceToAMergedOrganisationStillResolves(): void {
		$this->organisations->expects($this->once())
			->method('findByUuidFollowingMerge')
			->with('merged-away')
			->willReturn(self::organisation('survivor', true));

		$object = $this->provider()->find(source: self::source(), id: 'merged-away');

		$this->assertNotNull($object);
		$this->assertSame('survivor', $object->getUuid(), 'the surviving organisation is returned');
	}

	/**
	 * @spec openspec/specs/organisation-projection/spec.md#scenario-a-denied-organisation-is-reported-as-absent
	 */
	public function testADeniedOrganisationIsReportedAsAbsent(): void {
		$this->organisations->method('findByUuidFollowingMerge')->willReturnCallback(
			static function (string $uuid): Organisation {
				if ($uuid === 'foreign') {
					return self::organisation('foreign', false);
				}

				throw new DoesNotExistException('no such organisation');
			}
		);

		$denied = $this->provider()->find(source: self::source(), id: 'foreign');
		$absent = $this->provider()->find(source: self::source(), id: 'ghost');

		$this->assertNull($denied, 'an organisation alice does not belong to reads as null');
		$this->assertSame($absent, $denied, 'the same as a uuid that does not exist');
	}

	/**
	 * @spec openspec/specs/organisation-projection/spec.md#scenario-a-delete-over-http-does-not-remove-the-organisation
	 */
	public function testADeleteOverHttpDoesNotRemoveTheOrganisation(): void {
		$this->organisations->method('findByUuidFollowingMerge')->willReturn(self::organisation('org-1', true));
		$this->organisations->expects($this->never())->method('delete');

		try {
			$this->provider()->remove(source: self::source(), id: 'org-1');
			$this->fail('the delete must be refused');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('cannot be deleted through the object API', $e->getMessage());
		}

		$this->assertSame('org-1', $this->provider()->find(source: self::source(), id: 'org-1')?->getUuid(), 'the organisation still exists afterwards');
	}
}//end class
