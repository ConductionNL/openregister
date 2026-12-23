<?php

/**
 * CredentialsSharedWithCaller: which credentials of others a caller may use.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CredentialsSharedWithCaller;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenService;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Sharing\SharePrincipalDeriver;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pins the shared-with-me selection: other owners only, a `use` grant by user or group.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/credential-sharing/spec.md#requirement-shares-are-discoverable-by-owner-and-recipient
 */
final class CredentialsSharedWithCallerTest extends TestCase {
	/**
	 * A credential object with an owner and a share list.
	 *
	 * @param string     $owner      The owner uid.
	 * @param string     $name       The credential name.
	 * @param array|null $sharedWith The share list, or null for none.
	 *
	 * @return ObjectEntity The credential.
	 */
	private function credential(string $owner, string $name, ?array $sharedWith): ObjectEntity {
		$data = ['name' => $name];
		if ($sharedWith !== null) {
			$data['sharedWith'] = $sharedWith;
		}

		$entity = new ObjectEntity();
		$entity->setOwner($owner);
		$entity->setObject($data);

		return $entity;
	}//end credential()

	/**
	 * The subject, reading the given objects for caller bob in the given groups.
	 *
	 * @param array    $objects The objects findAll returns.
	 * @param string[] $groups  Bob's groups.
	 * @param bool     $signed  Whether a session user exists.
	 *
	 * @return CredentialsSharedWithCaller The subject.
	 */
	private function subject(array $objects, array $groups, bool $signed=true): CredentialsSharedWithCaller {
		$user = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signed === true ? $user : null);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('setRegister')->with(CredentialBrokerService::REGISTER)->willReturnSelf();
		$objectService->expects($this->once())->method('setSchema')->with(CredentialBrokerService::SCHEMA)->willReturnSelf();
		$objectService->expects($this->once())->method('findAll')->with([], false, true)->willReturn($objects);

		$args = CredentialControllerFactory::args(
			$this->createMock(IRequest::class),
			$session,
			$groupManager,
			$objectService,
			$this->createMock(CredentialStore::class),
			$this->createMock(ProviderCatalogue::class),
			$this->createMock(CredentialBrokerService::class),
			$this->createMock(CredentialAppTokenService::class),
			$this->createMock(OrganisationService::class),
			new SharePrincipalDeriver(),
			new NullLogger()
		);

		return new CredentialsSharedWithCaller(services: $args[1]);
	}//end subject()

	/**
	 * Names of the listed credentials.
	 *
	 * @param array $listed The serialised credentials.
	 *
	 * @return string[] Their names.
	 */
	private function names(array $listed): array {
		return array_map(static fn (array $row): string => (string) ($row['name'] ?? $row['object']['name'] ?? ''), $listed);
	}//end names()

	/**
	 * A direct user share and a group share for use are listed; others are not.
	 *
	 * @return void
	 */
	public function testListsOnlyCredentialsOthersSharedForUse(): void {
		$objects = [
			$this->credential(owner: 'alice', name: 'direct', sharedWith: [['type' => 'user', 'id' => 'bob', 'permission' => 'use']]),
			$this->credential(owner: 'alice', name: 'group', sharedWith: [['type' => 'group', 'id' => 'ops', 'permission' => 'use']]),
			$this->credential(owner: 'alice', name: 'other-user', sharedWith: [['type' => 'user', 'id' => 'carol', 'permission' => 'use']]),
			$this->credential(owner: 'alice', name: 'other-group', sharedWith: [['type' => 'group', 'id' => 'finance', 'permission' => 'use']]),
			$this->credential(owner: 'alice', name: 'unshared', sharedWith: null),
			$this->credential(owner: 'bob', name: 'own', sharedWith: [['type' => 'user', 'id' => 'bob', 'permission' => 'use']]),
			'not-an-entity',
		];

		$listed = $this->subject(objects: $objects, groups: ['ops'])->listFor(uid: 'bob');

		$this->assertSame(['direct', 'group'], $this->names(listed: $listed));
	}//end testListsOnlyCredentialsOthersSharedForUse()

	/**
	 * Without a session user the caller has no groups, so a group share does not reach them.
	 *
	 * @return void
	 */
	public function testWithoutASessionUserAGroupShareIsNotListed(): void {
		$objects = [
			$this->credential(owner: 'alice', name: 'group', sharedWith: [['type' => 'group', 'id' => 'ops', 'permission' => 'use']]),
			$this->credential(owner: 'alice', name: 'direct', sharedWith: [['type' => 'user', 'id' => 'bob', 'permission' => 'use']]),
		];

		$listed = $this->subject(objects: $objects, groups: ['ops'], signed: false)->listFor(uid: 'bob');

		$this->assertSame(['direct'], $this->names(listed: $listed));
	}//end testWithoutASessionUserAGroupShareIsNotListed()

	/**
	 * Nothing to read means nothing listed.
	 *
	 * @return void
	 */
	public function testNoCredentialsListsNothing(): void {
		$this->assertSame([], $this->subject(objects: [], groups: [])->listFor(uid: 'bob'));
	}//end testNoCredentialsListsNothing()
}//end class
