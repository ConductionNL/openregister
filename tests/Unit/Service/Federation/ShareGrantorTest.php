<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Federation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Federation;

use OCA\OpenRegister\Db\FederatedShare;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Federation\ShareGrantor;
use OCA\OpenRegister\Service\Federation\ShareTargets;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Rbac\SchemaManageGate;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Which shares a caller may grant.
 */
#[CoversClass(\OCA\OpenRegister\Service\Federation\ShareGrantor::class)]
#[UsesClass(\OCA\OpenRegister\Db\FederatedShare::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
class ShareGrantorTest extends TestCase {

	/** @var IUserSession&MockObject */
	private IUserSession $session;

	/** @var SchemaManageGate&MockObject */
	private SchemaManageGate $gate;

	/** @var ShareTargets&MockObject */
	private ShareTargets $targets;

	/** @var OrganisationService&MockObject */
	private OrganisationService $organisations;

	private ShareGrantor $grantor;

	private Schema $schema;

	private Register $register;

	protected function setUp(): void {
		$this->session       = $this->createMock(IUserSession::class);
		$this->gate          = $this->createMock(SchemaManageGate::class);
		$this->targets       = $this->createMock(ShareTargets::class);
		$this->organisations = $this->createMock(OrganisationService::class);
		$this->schema        = new Schema();
		$this->register      = new Register();
		$this->targets->method('schema')->willReturn($this->schema);
		$this->targets->method('register')->willReturn($this->register);
		$this->signIn(uid: 'alice');
		$this->grantor = new ShareGrantor($this->session, $this->organisations, $this->gate, $this->targets);
	}

	private function signIn(?string $uid): void {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$this->session->method('getUser')->willReturn($user);
	}

	private function share(string $scope, string $permissions): FederatedShare {
		return (new FederatedShare())->hydrate(
			object: ['scope' => $scope, 'permissions' => $permissions, 'register' => 'zaken', 'schema' => 'zaak', 'objectUri' => 'zaak-1']
		);
	}

	public function testWithoutASessionNothingIsGranted(): void {
		$this->session = $this->createMock(IUserSession::class);
		$this->signIn(uid: null);
		$grantor = new ShareGrantor($this->session, $this->organisations, $this->gate, $this->targets);
		$this->gate->method('mayManage')->willReturn(true);
		$this->targets->method('callerReadsObject')->willReturn(true);

		$this->assertNotNull($grantor->refusal(share: $this->share(scope: 'object', permissions: 'read')));
		$this->assertNotNull($grantor->refusal(share: $this->share(scope: 'schema', permissions: 'read')));
		$this->assertNull($grantor->userId());
	}

	/** @return array<string, array{string, string}> */
	public static function manageScopes(): array {
		return [
			'schema read' => ['schema', 'read'],
			'schema read-write' => ['schema', 'read-write'],
			'query read' => ['query', 'read'],
			'query read-write' => ['query', 'read-write'],
			'object read-write' => ['object', 'read-write'],
		];
	}

	#[DataProvider('manageScopes')]
	public function testAShareOfAWholeSchemaOrAWriteShareNeedsTheManageRight(string $scope, string $permissions): void {
		$this->targets->method('callerReadsObject')->willReturn(true);
		$this->gate->method('mayManage')->willReturnCallback(fn (Schema $s): bool => false);

		$this->assertSame(
			'This share needs the right to manage its schema',
			$this->grantor->refusal(share: $this->share(scope: $scope, permissions: $permissions))
		);
	}

	#[DataProvider('manageScopes')]
	public function testASchemaManagerMayGrantIt(string $scope, string $permissions): void {
		$this->gate->expects($this->once())->method('mayManage')->with($this->identicalTo($this->schema))->willReturn(true);

		$this->assertNull($this->grantor->refusal(share: $this->share(scope: $scope, permissions: $permissions)));
	}

	public function testAnUnresolvableSchemaGrantsNothing(): void {
		$targets = $this->createMock(ShareTargets::class);
		$targets->method('schema')->willReturn(null);
		$this->gate->method('mayManage')->willReturn(true);
		$grantor = new ShareGrantor($this->session, $this->organisations, $this->gate, $targets);

		$this->assertNotNull($grantor->refusal(share: $this->share(scope: 'schema', permissions: 'read')));
	}

	public function testARegisterShareNeedsTheRegisterManageRight(): void {
		$this->gate->method('mayManage')->willReturn(true);
		$this->gate->method('mayManageRegister')->willReturn(false);

		$this->assertSame(
			'Sharing a whole register needs the right to manage that register',
			$this->grantor->refusal(share: $this->share(scope: 'register', permissions: 'read'))
		);
	}

	public function testARegisterManagerMayShareTheRegister(): void {
		$this->gate->expects($this->once())->method('mayManageRegister')->with($this->identicalTo($this->register))->willReturn(true);

		$this->assertNull($this->grantor->refusal(share: $this->share(scope: 'register', permissions: 'read-write')));
	}

	public function testAnUnresolvableRegisterGrantsNothing(): void {
		$targets = $this->createMock(ShareTargets::class);
		$targets->method('register')->willReturn(null);
		$this->gate->method('mayManageRegister')->willReturn(true);
		$grantor = new ShareGrantor($this->session, $this->organisations, $this->gate, $targets);

		$this->assertNotNull($grantor->refusal(share: $this->share(scope: 'register', permissions: 'read')));
	}

	public function testAnObjectReadShareNeedsTheCallersOwnRead(): void {
		$this->gate->method('mayManage')->willReturn(true);
		$this->targets->method('callerReadsObject')->willReturn(false);

		$this->assertSame(
			'Sharing an object needs your own read of that object',
			$this->grantor->refusal(share: $this->share(scope: 'object', permissions: 'read'))
		);
	}

	public function testACallerWhoReadsTheObjectMayShareItForReading(): void {
		$this->gate->expects($this->never())->method('mayManage');
		$share = $this->share(scope: 'object', permissions: 'read');
		$this->targets->expects($this->once())->method('callerReadsObject')->with($this->identicalTo($share))->willReturn(true);

		$this->assertNull($this->grantor->refusal(share: $share));
	}

	public function testAnAdministratorMayAlwaysChangeAShare(): void {
		$this->gate->method('callerIsAdministrator')->willReturn(true);
		$this->gate->method('mayManage')->willReturn(false);

		$this->assertNull($this->grantor->changeRefusal(share: $this->share(scope: 'schema', permissions: 'read')));
	}

	public function testAnyoneElseChangesAShareOnlyWithTheRightsItGrants(): void {
		$this->gate->method('callerIsAdministrator')->willReturn(false);
		$this->gate->method('mayManage')->willReturn(false);

		$this->assertNotNull($this->grantor->changeRefusal(share: $this->share(scope: 'schema', permissions: 'read')));
	}

	public function testTheCreatorIsTheSessionUser(): void {
		$this->assertSame('alice', $this->grantor->userId());
	}

	public function testTheOrganisationIsTheActiveOne(): void {
		$org = new Organisation();
		$org->setUuid('org-a');
		$this->organisations->method('getActiveOrganisation')->willReturn($org);

		$this->assertSame('org-a', $this->grantor->organisation());
	}

	public function testWithoutAnActiveOrganisationThereIsNone(): void {
		$this->organisations->method('getActiveOrganisation')->willReturn(null);

		$this->assertNull($this->grantor->organisation());
	}

	/**
	 * A grantor whose share resolves to this schema.
	 *
	 * @param Schema|null $schema The schema.
	 *
	 * @return ShareGrantor
	 */
	private function grantorFor(?Schema $schema): ShareGrantor {
		$targets = $this->createMock(ShareTargets::class);
		$targets->method('schema')->willReturn($schema);

		return new ShareGrantor($this->session, $this->organisations, $this->gate, $targets);
	}

	public function testASchemaThatDeclaresNothingIsNotFederatable(): void {
		$this->assertSame(
			'This schema does not allow its objects to be shared with another instance',
			$this->grantorFor(new Schema())->federationRefusal(share: $this->share('object', 'read'))
		);
	}

	public function testASchemaThatDeclaresFalseIsNotFederatable(): void {
		$schema = new Schema();
		$schema->setConfiguration(['federatable' => false]);

		$this->assertNotNull($this->grantorFor($schema)->federationRefusal(share: $this->share('schema', 'read')));
	}

	public function testAnUnresolvableSchemaIsNotFederatable(): void {
		$this->assertNotNull($this->grantorFor(null)->federationRefusal(share: $this->share('query', 'read')));
	}

	public function testADeclaredSchemaIsFederatable(): void {
		$schema = new Schema();
		$schema->setConfiguration(['federatable' => true]);

		$this->assertNull($this->grantorFor($schema)->federationRefusal(share: $this->share('object', 'read-write')));
	}

	public function testAFieldListOfDefinedPropertiesIsServed(): void {
		$schema = new Schema();
		$schema->setConfiguration(['federatable' => true]);
		$schema->setProperties(['title' => ['type' => 'string'], 'status' => ['type' => 'string']]);
		$share = $this->share('object', 'read');
		$share->setFields(['title', 'status']);

		$this->assertNull($this->grantorFor($schema)->federationRefusal(share: $share));
	}

	public function testAFieldTheSchemaDoesNotDefineIsRefusedByName(): void {
		$schema = new Schema();
		$schema->setConfiguration(['federatable' => true]);
		$schema->setProperties(['title' => ['type' => 'string']]);
		$share = $this->share('schema', 'read');
		$share->setFields(['title', 'phone']);

		$this->assertSame('This schema has no field named phone', $this->grantorFor($schema)->federationRefusal(share: $share));
	}

	public function testARegisterShareCannotNameFields(): void {
		$share = $this->share('register', 'read');
		$share->setFields(['title']);

		$this->assertSame(
			'A share that names its fields must be a share on one schema',
			$this->grantorForRegister([$this->federatable(true)])->federationRefusal(share: $share)
		);
	}

	/**
	 * A grantor whose register share resolves to these schemas.
	 *
	 * @param array<int, Schema>|null $schemas The register's schemas, null when they do not resolve.
	 *
	 * @return ShareGrantor
	 */
	private function grantorForRegister(?array $schemas): ShareGrantor {
		$targets = $this->createMock(ShareTargets::class);
		$targets->expects($this->never())->method('schema');
		$targets->method('registerSchemas')->willReturn($schemas);

		return new ShareGrantor($this->session, $this->organisations, $this->gate, $targets);
	}

	private function federatable(bool $declared): Schema {
		$schema = new Schema();
		$schema->setConfiguration(['federatable' => $declared]);
		return $schema;
	}

	public function testARegisterShareNeedsEverySchemaToDeclareIt(): void {
		$this->assertNull(
			$this->grantorForRegister([$this->federatable(true), $this->federatable(true)])->federationRefusal(share: $this->share('register', 'read'))
		);
		$this->assertNull($this->grantorForRegister([])->federationRefusal(share: $this->share('register', 'read')));
	}

	public function testARegisterHoldingAnUndeclaredSchemaIsNotFederatable(): void {
		$this->assertSame(
			'This register holds a schema that does not allow its objects to be shared with another instance',
			$this->grantorForRegister([$this->federatable(true), new Schema()])->federationRefusal(share: $this->share('register', 'read'))
		);
	}

	public function testARegisterThatDoesNotResolveIsNotFederatable(): void {
		$this->assertSame(
			'This register cannot be shared with another instance: it or one of its schemas could not be found',
			$this->grantorForRegister(null)->federationRefusal(share: $this->share('register', 'read'))
		);
	}
}
