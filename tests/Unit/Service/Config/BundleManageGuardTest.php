<?php

/**
 * BundleManageGuard refuses a bundle that would overwrite a register or schema
 * the installer may not manage, and a bundle that seeds objects, unless an
 * administrator installs it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Config;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Config\BundleManageCaller;
use OCA\OpenRegister\Service\Config\BundleManageGuard;
use OCA\OpenRegister\Service\RegisterSchemaMappers;
use OCA\OpenRegister\Service\Rbac\SchemaManageGate;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Config\BundleManageGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaManageGate::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Config\BundleManageCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterSchemaMappers::class)]
class BundleManageGuardTest extends TestCase {
	private RegisterMapperInterface&MockObject $registers;

	private SchemaMapperInterface&MockObject $schemas;

	private IUserSession&MockObject $session;

	private IGroupManager&MockObject $groups;

	private BundleManageGuard $guard;

	/**
	 * Whether the caller is an administrator.
	 *
	 * @var bool
	 */
	private bool $admin = false;

	/**
	 * The caller's groups.
	 *
	 * @var list<string>
	 */
	private array $userGroups = ['editors'];

	protected function setUp(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');

		$this->registers = $this->createMock(RegisterMapperInterface::class);
		$this->schemas   = $this->createMock(SchemaMapperInterface::class);
		$this->session   = $this->createMock(IUserSession::class);
		$this->session->method('getUser')->willReturn($user);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->groups->method('isAdmin')->willReturnCallback(fn (): bool => $this->admin);
		$this->groups->method('getUserGroupIds')->willReturnCallback(fn (): array => $this->userGroups);
		$this->guard = new BundleManageGuard(new RegisterSchemaMappers($this->registers, $this->schemas), new BundleManageCaller($this->session, $this->groups));
	}

	/**
	 * A register whose manage rule names these groups (none: no rule).
	 *
	 * @param list<mixed>|null $manage The manage rule.
	 */
	private static function register(?array $manage): Register {
		$register = new Register();
		$register->setAuthorization($manage === null ? null : ['manage' => $manage]);
		return $register;
	}

	/**
	 * A schema whose manage rule names these groups (none: no rule).
	 *
	 * @param list<mixed>|null $manage The manage rule.
	 */
	private static function schema(?array $manage): Schema {
		$schema = new Schema();
		$schema->setAuthorization($manage === null ? null : ['manage' => $manage]);
		return $schema;
	}

	public function testAnAdministratorMayOverwriteAnything(): void {
		$this->admin = true;
		$this->registers->expects($this->never())->method('findAllByIdentifier');
		$this->schemas->expects($this->never())->method('findAllByIdentifier');

		$this->guard->assertAllowed(['components' => ['registers' => ['publicatie' => ['slug' => 'publicatie']], 'schemas' => ['publication' => []]]]);
		$this->addToAssertionCount(1);
	}

	public function testANewRegisterAndSchemaPass(): void {
				$this->registers->method('findAllByIdentifier')->willReturn([]);
		$this->schemas->method('findAllByIdentifier')->willReturn([]);

		$this->guard->assertAllowed(['components' => ['registers' => ['nieuw' => []], 'schemas' => ['nieuw-schema' => []]]]);
		$this->addToAssertionCount(1);
	}

	public function testAnExistingRegisterTheCallerCannotManageIsRefused(): void {
				$this->registers->method('findAllByIdentifier')->willReturn([self::register(['publishers'])]);

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('may not manage');
		$this->guard->assertAllowed(['components' => ['registers' => ['publicatie' => ['slug' => 'publicatie']]]]);
	}

	public function testAnExistingSchemaTheCallerCannotManageIsRefused(): void {
				$this->schemas->method('findAllByIdentifier')->willReturn([self::schema(null)]);

		$this->expectException(NotAuthorizedException::class);
		$this->guard->assertAllowed(['components' => ['schemas' => [['slug' => 'publication']]]]);
	}

	public function testOneUnmanageableRowAmongSeveralIsEnough(): void {
				$this->registers->method('findAllByIdentifier')->willReturn([self::register(['editors']), self::register(['publishers'])]);

		$this->expectException(NotAuthorizedException::class);
		$this->guard->assertAllowed(['components' => ['registers' => ['publicatie' => []]]]);
	}

	public function testAFailedLookupFailsClosed(): void {
				$this->registers->method('findAllByIdentifier')->willThrowException(new \RuntimeException('db down'));

		$this->expectException(NotAuthorizedException::class);
		$this->guard->assertAllowed(['components' => ['registers' => ['publicatie' => []]]]);
	}

	public function testAManagerMayOverwriteTheirRegisterAndSchema(): void {
				$this->registers->method('findAllByIdentifier')->willReturn([self::register(['editors'])]);
		$this->schemas->method('findAllByIdentifier')->willReturn([self::schema([['group' => 'editors']])]);

		$this->guard->assertAllowed(['components' => ['registers' => ['publicatie' => []], 'schemas' => ['publication' => []]]]);
		$this->addToAssertionCount(1);
	}

	public function testBothTheSlugAndTheKeyOfADocumentAreJudged(): void {
				$asked = [];
		$this->registers->method('findAllByIdentifier')->willReturnCallback(
			static function (string $identifier) use (&$asked): array {
				$asked[] = $identifier;
				return [];
			}
		);

		$this->guard->assertAllowed(['components' => ['registers' => ['harmless' => ['slug' => 'publicatie']]]]);

		$this->assertSame(['publicatie', 'harmless'], $asked);
	}

	/**
	 * The importer resolves a schema by uuid, numeric id or slug in any case; each is passed on as written.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function importerIdentifiers(): array {
		return [
			'upper-case uuid' => ['5F1C9D0E-1111-4222-8333-944455556666'],
			'numeric id'      => ['12'],
			'case variant'    => ['Publication'],
		];
	}

	#[DataProvider('importerIdentifiers')]
	public function testAnySchemaIdentifierTheImporterResolvesIsJudged(string $identifier): void {
				$this->schemas->expects($this->once())->method('findAllByIdentifier')
			->with($identifier)
			->willReturn([self::schema(['publishers'])]);

		$this->expectException(NotAuthorizedException::class);
		$this->guard->assertAllowed(['components' => ['schemas' => [['slug' => $identifier]]]]);
	}

	#[DataProvider('importerIdentifiers')]
	public function testAnyRegisterIdentifierTheImporterResolvesIsJudged(string $identifier): void {
				$this->registers->expects($this->once())->method('findAllByIdentifier')
			->with($identifier)
			->willReturn([self::register(null)]);

		$this->expectException(NotAuthorizedException::class);
		$this->guard->assertAllowed(['components' => ['registers' => [['slug' => $identifier]]]]);
	}

	/**
	 * A non-administrator may not seed objects at all, even into the bundle's own new definitions.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function seedBundles(): array {
		$object = [['@self' => ['register' => 'nieuw', 'schema' => 'nieuw-schema']]];
		return [
			'components.objects'              => [['components' => ['objects' => $object]]],
			'top-level objects'               => [['objects' => $object]],
			'x-openregister.seedData.objects' => [['x-openregister' => ['seedData' => ['objects' => ['nieuw-schema' => $object]]]]],
		];
	}

	#[DataProvider('seedBundles')]
	public function testANonAdminMayNotSeedObjectsInAnyBucket(array $bundle): void {
				$this->registers->method('findAllByIdentifier')->willReturn([]);
		$this->schemas->method('findAllByIdentifier')->willReturn([]);

		$this->expectException(NotAuthorizedException::class);
		$this->expectExceptionMessage('seeds objects');
		$this->guard->assertAllowed($bundle);
	}

	public function testEmptySeedBucketsPass(): void {
		
		$this->guard->assertAllowed(['components' => ['objects' => []], 'objects' => [], 'x-openregister' => ['seedData' => ['objects' => []]]]);
		$this->addToAssertionCount(1);
	}

	public function testASeedPathThatRunsIntoAScalarPasses(): void {
		$this->guard->assertAllowed(['components' => 'none', 'x-openregister' => ['seedData' => 'none']]);
		$this->addToAssertionCount(1);
	}

	public function testAnAdministratorMaySeedObjects(): void {
		$this->admin = true;

		$this->guard->assertAllowed(['objects' => [['@self' => ['schema' => 'x']]]]);
		$this->addToAssertionCount(1);
	}

	public function testEveryImporterSeedBucketIsListed(): void {
		// The import reads its seed buckets in ImportHandler and in the ListedObjectsPass it hands the bundle to.
		$importer = '';
		foreach (['ImportHandler.php', 'ListedObjectsPass.php'] as $file) {
			$importer .= (string)file_get_contents(__DIR__ . '/../../../../lib/Service/Configuration/' . $file);
		}

		foreach (["['components']['objects']", "['objects']", "['x-openregister']['seedData']"] as $read) {
			$this->assertStringContainsString($read, $importer, 'The import reads ' . $read);
		}

		$this->assertSame(
			[['components', 'objects'], ['objects'], ['x-openregister', 'seedData', 'objects']],
			BundleManageGuard::SEED_OBJECT_PATHS
		);
	}

	/**
	 * Manage rules and caller groups, for the parity check with SchemaManageGate.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: list<string>}>
	 */
	public static function manageCases(): array {
		return [
			'no authorization'         => [null, ['editors']],
			'no manage rule'           => [['read' => ['editors']], ['editors']],
			'empty manage rule'        => [['manage' => []], ['editors']],
			'manage rule not a list'   => [['manage' => 'editors'], ['editors']],
			'named group'              => [['manage' => ['editors']], ['editors']],
			'group entry'              => [['manage' => [['group' => 'editors']]], ['editors']],
			'other group'              => [['manage' => ['publishers']], ['editors']],
			'caller in no group'       => [['manage' => ['editors']], []],
			'one of several'           => [['manage' => ['publishers', ['group' => 'editors']]], ['editors', 'x']],
			'non-string entries'       => [['manage' => [1, null, ['group' => 2]]], ['1', '2']],
		];
	}

	/**
	 * The guard's manage verdict is SchemaManageGate's, for schemas and registers alike.
	 *
	 * @param array<string, mixed>|null $authorization The authorization block.
	 * @param list<string>              $userGroups    The caller's groups.
	 */
	#[DataProvider('manageCases')]
	public function testTheManageVerdictIsTheSchemaManageGates(?array $authorization, array $userGroups): void {
		$this->userGroups = $userGroups;
		$gate = new SchemaManageGate($this->session, $this->groups, $this->schemas);

		$schema = new Schema();
		$schema->setAuthorization($authorization);
		$register = new Register();
		$register->setAuthorization($authorization);

		$this->schemas->method('findAllByIdentifier')->willReturn([$schema]);
		$this->registers->method('findAllByIdentifier')->willReturn([$register]);

		$this->assertSame($gate->mayManage($schema), $this->passes(['components' => ['schemas' => ['s' => []]]]));
		$this->assertSame($gate->mayManageRegister($register), $this->passes(['components' => ['registers' => ['r' => []]]]));
	}

	public function testWithoutASessionAnExistingDefinitionIsRefused(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$guard = new BundleManageGuard(new RegisterSchemaMappers($this->registers, $this->schemas), new BundleManageCaller($session, $this->groups));
		$this->schemas->method('findAllByIdentifier')->willReturn([self::schema(['editors'])]);

		$this->expectException(NotAuthorizedException::class);
		$guard->assertAllowed(['components' => ['schemas' => ['publication' => []]]]);
	}

	/**
	 * Whether the guard lets the bundle through.
	 *
	 * @param array<string, mixed> $bundle The bundle.
	 */
	private function passes(array $bundle): bool {
		try {
			$this->guard->assertAllowed($bundle);
		} catch (NotAuthorizedException $e) {
			return false;
		}

		return true;
	}
}
