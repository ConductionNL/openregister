<?php

/**
 * Unit tests for CredentialOrganisationGate and CredentialShareRequest.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\CredentialControllerServices;
use OCA\OpenRegister\Controller\Support\CredentialOrganisationGate;
use OCA\OpenRegister\Controller\Support\CredentialPlatform;
use OCA\OpenRegister\Controller\Support\CredentialShareRequest;
use OCA\OpenRegister\Controller\Support\CredentialTokens;
use OCA\OpenRegister\Controller\Support\CredentialVault;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\Core\SharePrincipalsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\CredentialOrganisationGate::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\CredentialShareRequest::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CredentialTokens::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class CredentialOrganisationGateTest extends TestCase {

	private TenancyInterface&MockObject $tenancy;

	private SharePrincipalsInterface&MockObject $shares;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tenancy = $this->createMock(TenancyInterface::class);
		$this->shares  = $this->createMock(SharePrincipalsInterface::class);
	}//end setUp()

	/**
	 * The services bundle; only the tokens bundle is ever read here, so the rest stay unbuilt.
	 *
	 * @return CredentialControllerServices
	 */
	private function services(): CredentialControllerServices {
		return new CredentialControllerServices(
			session: (new \ReflectionClass(ControllerSession::class))->newInstanceWithoutConstructor(),
			vault: (new \ReflectionClass(CredentialVault::class))->newInstanceWithoutConstructor(),
			tokens: new CredentialTokens(
				tokenService: $this->createMock(CredentialAppTokenServiceInterface::class),
				organisationService: $this->tenancy,
				shareDeriver: $this->shares,
			),
			platform: (new \ReflectionClass(CredentialPlatform::class))->newInstanceWithoutConstructor(),
		);
	}//end services()

	/**
	 * A request answering the given parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, $default = null) => $params[$name] ?? $default);

		return $request;
	}//end request()

	/**
	 * The gate over the given request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return CredentialOrganisationGate
	 */
	private function gate(array $params): CredentialOrganisationGate {
		return new CredentialOrganisationGate(services: $this->services(), request: $this->request($params));
	}//end gate()

	/**
	 * A requested organisation that the caller administers is returned trimmed.
	 *
	 * @return void
	 */
	public function testRequestedOrganisationIsGatedAndReturned(): void {
		$this->tenancy->expects(self::once())->method('isOrganisationAdmin')->with('org-1', 'alice')->willReturn(true);
		$this->tenancy->expects(self::never())->method('getActiveOrganisation');

		self::assertSame('org-1', $this->gate(['organisation' => '  org-1 '])->gatedOrganisation('alice'));
	}//end testRequestedOrganisationIsGatedAndReturned()

	/**
	 * A caller who does not administer the organisation gets a 403.
	 *
	 * @return void
	 */
	public function testNonAdministratorIsForbidden(): void {
		$this->tenancy->method('isOrganisationAdmin')->willReturn(false);

		$answer = $this->gate(['organisation' => 'org-1'])->gatedOrganisation('mallory');

		self::assertInstanceOf(JSONResponse::class, $answer);
		self::assertSame(Http::STATUS_FORBIDDEN, $answer->getStatus());
		self::assertSame(['message' => 'Forbidden'], $answer->getData());
	}//end testNonAdministratorIsForbidden()

	/**
	 * Without an organisation in the request, the active one is used and still gated.
	 *
	 * @return void
	 */
	public function testActiveOrganisationIsTheDefaultAndStillGated(): void {
		$active = new Organisation();
		$active->setUuid('org-active');
		$this->tenancy->method('getActiveOrganisation')->willReturn($active);
		$this->tenancy->expects(self::once())->method('isOrganisationAdmin')->with('org-active', 'alice')->willReturn(true);

		self::assertSame('org-active', $this->gate([])->gatedOrganisation('alice'));
	}//end testActiveOrganisationIsTheDefaultAndStillGated()

	/**
	 * With no organisation requested and none active, the request is invalid and nobody is asked.
	 *
	 * @return void
	 */
	public function testNoOrganisationAtAllIsABadRequest(): void {
		$this->tenancy->method('getActiveOrganisation')->willReturn(null);
		$this->tenancy->expects(self::never())->method('isOrganisationAdmin');

		$answer = $this->gate(['organisation' => '   '])->gatedOrganisation('alice');

		self::assertInstanceOf(JSONResponse::class, $answer);
		self::assertSame(Http::STATUS_BAD_REQUEST, $answer->getStatus());
	}//end testNoOrganisationAtAllIsABadRequest()

	/**
	 * A share list that is not an array is a 400 and the deriver is not asked.
	 *
	 * @return void
	 */
	public function testShareListMustBeAnArray(): void {
		$this->shares->expects(self::never())->method('validEntries');
		$request = new CredentialShareRequest(services: $this->services(), request: $this->request(['sharedWith' => 'alice']));

		$answer = $request->requestedShareEntries();

		self::assertInstanceOf(JSONResponse::class, $answer);
		self::assertSame(Http::STATUS_BAD_REQUEST, $answer->getStatus());
		self::assertSame(['message' => 'sharedWith must be an array'], $answer->getData());
	}//end testShareListMustBeAnArray()

	/**
	 * An entry the deriver drops is rejected, not silently ignored.
	 *
	 * @return void
	 */
	public function testInvalidEntryIsRejectedNotDropped(): void {
		$requested = [['type' => 'user', 'id' => 'alice'], ['type' => 'user', 'id' => ' ']];
		$this->shares->method('validEntries')->with($requested)->willReturn([['type' => 'user', 'id' => 'alice']]);
		$request = new CredentialShareRequest(services: $this->services(), request: $this->request(['sharedWith' => $requested]));

		$answer = $request->requestedShareEntries();

		self::assertInstanceOf(JSONResponse::class, $answer);
		self::assertSame(Http::STATUS_BAD_REQUEST, $answer->getStatus());
	}//end testInvalidEntryIsRejectedNotDropped()

	/**
	 * Valid entries get `use` when they carry no permission and keep one they do carry.
	 *
	 * @return void
	 */
	public function testMissingPermissionDefaultsToUse(): void {
		$entries = [['type' => 'user', 'id' => 'alice'], ['type' => 'group', 'id' => 'staff', 'permission' => 'view']];
		$this->shares->method('validEntries')->willReturn($entries);
		$request = new CredentialShareRequest(services: $this->services(), request: $this->request(['sharedWith' => $entries]));

		self::assertSame(
			[['type' => 'user', 'id' => 'alice', 'permission' => 'use'], ['type' => 'group', 'id' => 'staff', 'permission' => 'view']],
			$request->requestedShareEntries()
		);
	}//end testMissingPermissionDefaultsToUse()

	/**
	 * The share answer carries the entries and the derived principal lists, empty when absent.
	 *
	 * @return void
	 */
	public function testSharePayloadCarriesDerivedPrincipalLists(): void {
		$request = new CredentialShareRequest(services: $this->services(), request: $this->request([]));
		$entries = [['type' => 'user', 'id' => 'alice']];

		self::assertSame(
			['sharedWith' => $entries, 'sharedUsers' => ['alice'], 'sharedGroups' => ['staff']],
			$request->sharePayload($entries, ['sharedUsers' => ['alice'], 'sharedGroups' => ['staff']])
		);
		self::assertSame(['sharedWith' => [], 'sharedUsers' => [], 'sharedGroups' => []], $request->sharePayload([], []));
	}//end testSharePayloadCarriesDerivedPrincipalLists()
}//end class
