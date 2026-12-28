<?php

/**
 * ObjectGrants delegates each grant operation to the existing service, unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Rbac\ClaimReach;
use OCA\OpenRegister\Service\Rbac\DefinitionWriteRightsInterface;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Service\Rbac\GrantRequest;
use OCA\OpenRegister\Service\Rbac\GrantRightsServices;
use OCA\OpenRegister\Service\Rbac\GrantServices;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrants;
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipServiceInterface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipReassignment;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantIssue;
use OCA\OpenRegister\Service\Rbac\TokenGrantValidator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * The grants port is a facade: same arguments in, same result or failure out.
 */
final class ObjectGrantsTest extends TestCase {

	/**
	 * Ownership service.
	 *
	 * @var ObjectOwnershipServiceInterface&MockObject
	 */
	private ObjectOwnershipServiceInterface&MockObject $ownership;

	/**
	 * Sharing service.
	 *
	 * @var ObjectSharingServiceInterface&MockObject
	 */
	private ObjectSharingServiceInterface&MockObject $sharing;

	/**
	 * Grant resolver.
	 *
	 * @var ObjectGrantResolverInterface&MockObject
	 */
	private ObjectGrantResolverInterface&MockObject $resolver;

	/**
	 * Definition write rights.
	 *
	 * @var DefinitionWriteRightsInterface&MockObject
	 */
	private DefinitionWriteRightsInterface&MockObject $rights;

	/**
	 * Permission catalogue.
	 *
	 * @var PermissionCatalogueInterface&MockObject
	 */
	private PermissionCatalogueInterface&MockObject $catalogue;

	/**
	 * Token grant validator.
	 *
	 * @var TokenGrantValidator&MockObject
	 */
	private TokenGrantValidator&MockObject $tokens;

	/**
	 * The organisation special rights.
	 *
	 * @var OrganisationSpecialRightsInterface&MockObject
	 */
	private OrganisationSpecialRightsInterface&MockObject $specialRights;

	/**
	 * The facade under test.
	 *
	 * @var ObjectGrants
	 */
	private ObjectGrants $grants;

	public function testClaimAndReassignGoToTheOwnershipService(): void {
		$record       = $this->blank(class: OwnedRecord::class);
		$reassignment = $this->blank(class: OwnershipReassignment::class);
		$this->ownership->expects($this->once())->method('claim')->with($record, ClaimReach::Family)->willReturn(['claimed' => 1]);
		$this->ownership->expects($this->once())->method('reassign')->with(['u-1'], $reassignment)->willReturn(['moved' => 1]);

		$this->assertSame(['claimed' => 1], $this->grants->claim(record: $record, reach: ClaimReach::Family));
		$this->assertSame(['moved' => 1], $this->grants->reassign(identifiers: ['u-1'], reassignment: $reassignment));
	}

	public function testHandOverReassignsTheRecordsAloneToTheNewOwner(): void {
		$this->ownership->expects($this->once())->method('reassign')->with(
			['u-1', 'u-2'],
			$this->callback(static fn (OwnershipReassignment $reassignment): bool => $reassignment->newOwner === 'pieter' && $reassignment->cascade === false)
		)->willReturn(['failed' => []]);

		$this->assertSame(['failed' => []], $this->grants->handOver(identifiers: ['u-1', 'u-2'], newOwner: 'pieter'));
	}

	public function testGrantRevokeAndListGoToTheSharingService(): void {
		$object  = new ObjectEntity();
		$request = $this->blank(class: GrantRequest::class);
		$this->sharing->expects($this->once())->method('grantWithTerms')->with($object, $request)->willReturn(['id' => 's-1']);
		$this->sharing->expects($this->once())->method('revoke')->with($object, 's-1');
		$this->sharing->expects($this->once())->method('listGrants')->with($object)->willReturn([['id' => 's-1']]);

		$this->assertSame(['id' => 's-1'], $this->grants->grant(object: $object, request: $request));
		$this->grants->revoke(object: $object, shareId: 's-1');
		$this->assertSame([['id' => 's-1']], $this->grants->grantsOf(object: $object));
	}

	public function testASharingRefusalReachesTheCallerUnchanged(): void {
		$this->sharing->method('revoke')->willThrowException(new RuntimeException('not yours'));

		$this->expectExceptionMessage('not yours');
		$this->grants->revoke(object: new ObjectEntity(), shareId: 's-1');
	}

	public function testIsGrantedAsksTheResolverForThatAction(): void {
		$lookup = $this->blank(class: GrantLookup::class);
		$this->resolver->expects($this->once())->method('isGranted')->with($lookup, 'update')->willReturn(true);

		$this->assertTrue($this->grants->isGranted(lookup: $lookup, action: 'update'));
	}

	public function testDefinitionRightsVerbsAndTokenRefusalsComeFromTheirServices(): void {
		$issue = $this->blank(class: TokenGrantIssue::class);
		$this->rights->method('mayManage')->with(['manage' => ['editors']])->willReturn(false);
		$this->catalogue->method('verbs')->willReturn(['read', 'update']);
		$this->tokens->method('refusalFor')->with($issue)->willReturn('lapsed');

		$this->assertFalse($this->grants->mayManageDefinition(authorization: ['manage' => ['editors']]));
		$this->assertSame(['read', 'update'], $this->grants->verbs());
		$this->assertSame('lapsed', $this->grants->tokenGrantRefusal(issue: $issue));
	}

	public function testMayUseAsksTheSpecialRightsForThatOrganisation(): void {
		$this->specialRights->expects($this->once())->method('mayUse')->with('llm_use', 'alice', 'org-1')->willReturn(false);

		$this->assertFalse($this->grants->mayUse(right: ObjectGrantsInterface::LLM_USE, userId: 'alice', organisationUuid: 'org-1'));
	}

	public function testTheSpecialRightLiteralsEqualTheSpecialRightsService(): void {
		$this->assertSame(OrganisationSpecialRightsInterface::AGENT_USE, ObjectGrantsInterface::AGENT_USE);
		$this->assertSame(OrganisationSpecialRightsInterface::LLM_USE, ObjectGrantsInterface::LLM_USE);
	}

	public function testTheTokenGrantKeyLiteralEqualsTheTokenGrants(): void {
		$this->assertSame(TokenGrant::KEY, ObjectGrantsInterface::TOKEN_GRANT_KEY);
	}

	/**
	 * An instance of a final value class, built without its constructor: only its identity matters here.
	 *
	 * @param class-string<T> $class The value class.
	 *
	 * @return T
	 *
	 * @template T of object
	 */
	private function blank(string $class): object {
		return (new ReflectionClass($class))->newInstanceWithoutConstructor();
	}

	protected function setUp(): void {
		$this->ownership = $this->createMock(ObjectOwnershipServiceInterface::class);
		$this->sharing   = $this->createMock(ObjectSharingServiceInterface::class);
		$this->resolver  = $this->createMock(ObjectGrantResolverInterface::class);
		$this->rights    = $this->createMock(DefinitionWriteRightsInterface::class);
		$this->catalogue = $this->createMock(PermissionCatalogueInterface::class);
		$this->tokens    = $this->createMock(TokenGrantValidator::class);
		$this->specialRights = $this->createMock(OrganisationSpecialRightsInterface::class);
		$this->grants    = new ObjectGrants(
			services: new GrantServices(
				ownership: $this->ownership,
				sharing: $this->sharing,
				grants: $this->resolver,
				rights: new GrantRightsServices(definitionRights: $this->rights, catalogue: $this->catalogue)
			),
			tokens: $this->tokens,
			specialRights: $this->specialRights
		);
	}
}
