<?php

/**
 * ReferenceTenantGuard admits the Default Organisation's rows from any organisation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\Calculation\ReferenceTenantGuard;
use OCA\OpenRegister\Service\SharedMasterDataService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Shipped configuration (a case type stamped with the Default Organisation)
 * feeds a reference read from any organisation; every other organisation's
 * rows stay refused.
 */
#[CoversClass(\OCA\OpenRegister\Service\Calculation\ReferenceTenantGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DeclaredPair::class)]
final class ReferenceTenantGuardDefaultOrganisationTest extends TestCase {

	/**
	 * What the collaborators were asked, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * A guard whose configured Default Organisation is `$default`.
	 *
	 * @param string|null|RuntimeException $default The configured uuid, or the failure reading it.
	 *
	 * @return ReferenceTenantGuard The guard.
	 */
	private function guard(string|null|RuntimeException $default): ReferenceTenantGuard {
		$organisations = $this->createMock(OrganisationMapperInterface::class);
		$organisations->method('getDefaultOrganisationFromConfig')->willReturnCallback(
			function () use ($default): ?string {
				$this->calls[] = ['default'];
				if ($default instanceof RuntimeException) {
					throw $default;
				}

				return $default;
			}
		);
		$organisations->method('findParentChain')->willReturnCallback(
			function (string $organisationUuid): array {
				$this->calls[] = ['chain', $organisationUuid];

				return [];
			}
		);

		$shared = $this->createMock(SharedMasterDataService::class);
		$shared->method('holdersForResource')->willReturnCallback(
			function (): array {
				$this->calls[] = ['holders'];

				return [];
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string $message): void {
				$this->calls[] = ['info', $message];
			}
		);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->calls[] = ['warning', $message];
			}
		);

		return new ReferenceTenantGuard($organisations, $shared, $logger);
	}//end guard()

	/**
	 * A referenced object in `$organisation`.
	 *
	 * @param string $organisation Its organisation.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(string $organisation): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid('case-type-1');
		$object->setOrganisation($organisation);

		return $object;
	}//end object()

	/**
	 * A case type in the Default Organisation feeds a case saved in another organisation, without a chain lookup.
	 *
	 * @return void
	 */
	public function testADefaultOrganisationRowIsAdmittedFromAnotherOrganisation(): void {
		$guard = $this->guard(default: 'default-org');

		$this->assertTrue($guard->admits(savingOrganisation: 'zuiddrecht', referenced: self::object('default-org')));
		$this->assertSame([['default']], $this->calls);
	}//end testADefaultOrganisationRowIsAdmittedFromAnotherOrganisation()

	/**
	 * An org-less saver (a write with nobody signed in) reads shipped configuration too.
	 *
	 * @return void
	 */
	public function testADefaultOrganisationRowIsAdmittedFromAnOrgLessSaver(): void {
		$guard = $this->guard(default: 'default-org');

		$this->assertTrue($guard->admits(savingOrganisation: null, referenced: self::object('default-org')));
		$this->assertSame([['default']], $this->calls);
	}//end testADefaultOrganisationRowIsAdmittedFromAnOrgLessSaver()

	/**
	 * firstAdmitted() (the relatedObject and lookup reads) returns the Default Organisation's row.
	 *
	 * @return void
	 */
	public function testFirstAdmittedReturnsTheDefaultOrganisationRow(): void {
		$guard   = $this->guard(default: 'default-org');
		$foreign = self::object('other-org');
		$shipped = self::object('default-org');

		$this->assertSame($shipped, $guard->firstAdmitted(savingOrganisation: 'zuiddrecht', candidates: [$foreign, $shipped]));
	}//end testFirstAdmittedReturnsTheDefaultOrganisationRow()

	/**
	 * Every other organisation's row stays refused, with the Default Organisation configured.
	 *
	 * @return void
	 * @spec openspec/specs/computed-fields/spec.md#scenario-another-organisation-s-row-stays-refused
	 */
	public function testAnotherOrganisationsRowStaysRefused(): void {
		$guard = $this->guard(default: 'default-org');

		$this->assertFalse($guard->admits(savingOrganisation: 'zuiddrecht', referenced: self::object('other-org')));
		$this->assertSame(['default'], $this->calls[0]);
		$this->assertContains(['chain', 'zuiddrecht'], $this->calls);
		$this->assertSame(
			['info', 'Calculation reference to case-type-1 (organisation "other-org") refused for an object in organisation "zuiddrecht".'],
			$this->calls[array_key_last($this->calls)]
		);
	}//end testAnotherOrganisationsRowStaysRefused()

	/**
	 * Another organisation's row stays refused for an org-less saver.
	 *
	 * @return void
	 */
	public function testAnOrgLessSaverStillClaimsNoOtherOrganisationsRow(): void {
		$guard = $this->guard(default: 'default-org');

		$this->assertFalse($guard->admits(savingOrganisation: null, referenced: self::object('other-org')));
	}//end testAnOrgLessSaverStillClaimsNoOtherOrganisationsRow()

	/**
	 * No configured Default Organisation admits nothing extra.
	 *
	 * @return void
	 */
	public function testNoConfiguredDefaultAdmitsNothingExtra(): void {
		$this->assertFalse($this->guard(default: null)->admits(savingOrganisation: 'zuiddrecht', referenced: self::object('default-org')));
		$this->calls = [];
		$this->assertFalse($this->guard(default: '')->admits(savingOrganisation: null, referenced: self::object('default-org')));
	}//end testNoConfiguredDefaultAdmitsNothingExtra()

	/**
	 * An unreadable configuration admits nothing extra and is logged.
	 *
	 * @return void
	 */
	public function testAnUnreadableDefaultAdmitsNothingExtra(): void {
		$guard = $this->guard(default: new RuntimeException('config gone'));

		$this->assertFalse($guard->admits(savingOrganisation: 'zuiddrecht', referenced: self::object('default-org')));
		$this->assertSame(['warning', 'Calculation reference guard: default organisation unreadable: config gone'], $this->calls[1]);
	}//end testAnUnreadableDefaultAdmitsNothingExtra()
}//end class
