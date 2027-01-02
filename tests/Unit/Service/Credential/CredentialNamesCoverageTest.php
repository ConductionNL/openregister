<?php

declare(strict_types=1);

/**
 * CredentialNames Unit Tests.
 *
 * A credential reference that is a name resolves to the one credential with that exact name the
 * caller is admitted to; a uuid, a blank reference or an unknown name passes through unchanged,
 * and two admitted credentials with the same name are refused.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialNames;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for CredentialNames.
 */
class CredentialNamesCoverageTest extends TestCase {

	/**
	 * The object service the credentials are searched in.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * Wire the resolver over a mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
	}//end setUp()

	/**
	 * The resolver over the mocked object service, with multi-tenancy on or off.
	 *
	 * @param bool $multitenancy Whether the lookup filters by organisation.
	 *
	 * @return CredentialNames
	 */
	private function names(bool $multitenancy): CredentialNames {
		return new CredentialNames(objectService: $this->objects, multitenancy: $multitenancy);
	}//end names()

	/**
	 * A credential object with the given uuid and name.
	 *
	 * @param string $uuid The uuid.
	 * @param string $name The name.
	 *
	 * @return ObjectEntity
	 */
	private function credential(string $uuid, string $name): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setObject(['name' => $name]);
		return $object;
	}//end credential()

	/**
	 * A caller admitted to every credential.
	 *
	 * @return callable(string): bool
	 */
	private function admitsAll(): callable {
		return static fn (string $uuid): bool => true;
	}//end admitsAll()

	/**
	 * A uuid and a blank reference are returned unchanged without a search.
	 *
	 * @return void
	 */
	public function testUuidAndBlankAreNotLookedUp(): void {
		$this->objects->expects($this->never())->method('searchObjectsBySlug');

		$uuid = 'ABCDEF01-2345-6789-abcd-ef0123456789';
		$this->assertSame($uuid, $this->names(true)->uuidOf($uuid, $this->admitsAll()));
		$this->assertSame('  ', $this->names(true)->uuidOf('  ', $this->admitsAll()));
	}//end testUuidAndBlankAreNotLookedUp()

	/**
	 * A name is searched in the credential broker's register and schema, without RBAC, with the
	 * caller's multitenancy, trimmed, and resolves to the one credential with exactly that name.
	 *
	 * @return void
	 */
	public function testNameResolvesToTheOneExactMatch(): void {
		$this->objects->expects($this->once())
			->method('searchObjectsBySlug')
			->willReturnCallback(
				function (RegisterSchemaSlugs $target, array $filters, bool $_rbac, bool $_multitenancy): array {
					$this->assertSame(CredentialBrokerStoreInterface::REGISTER, $target->register);
					$this->assertSame(CredentialBrokerStoreInterface::SCHEMA, $target->schema);
					$this->assertSame(['name' => 'github'], $filters);
					$this->assertFalse($_rbac);
					$this->assertFalse($_multitenancy);
					return [
						$this->credential('u-1', 'github'),
						$this->credential('u-2', 'github-old'),
						'not an object',
					];
				}
			);

		$this->assertSame('u-1', $this->names(false)->uuidOf(' github ', $this->admitsAll()));
	}//end testNameResolvesToTheOneExactMatch()

	/**
	 * Credentials the caller is not admitted to are left out, so one admitted match resolves.
	 *
	 * @return void
	 */
	public function testOnlyAdmittedCredentialsCount(): void {
		$this->objects->method('searchObjectsBySlug')->willReturn(
			[
				$this->credential('u-1', 'github'),
				$this->credential('u-2', 'github'),
			]
		);

		$admits = static fn (string $uuid): bool => $uuid === 'u-2';
		$this->assertSame('u-2', $this->names(true)->uuidOf('github', $admits));
	}//end testOnlyAdmittedCredentialsCount()

	/**
	 * Two admitted credentials with the same name are refused rather than guessed between.
	 *
	 * @return void
	 */
	public function testTwoAdmittedMatchesAreRefused(): void {
		$this->objects->method('searchObjectsBySlug')->willReturn(
			[
				$this->credential('u-1', 'github'),
				$this->credential('u-2', 'github'),
			]
		);

		$this->expectException(CredentialAccessDeniedException::class);
		$this->names(true)->uuidOf('github', $this->admitsAll());
	}//end testTwoAdmittedMatchesAreRefused()

	/**
	 * The same uuid found twice counts once.
	 *
	 * @return void
	 */
	public function testDuplicateRowsCountOnce(): void {
		$this->objects->method('searchObjectsBySlug')->willReturn(
			[
				$this->credential('u-1', 'github'),
				$this->credential('u-1', 'github'),
			]
		);

		$this->assertSame('u-1', $this->names(true)->uuidOf('github', $this->admitsAll()));
	}//end testDuplicateRowsCountOnce()

	/**
	 * An unknown name, a failing search and a count result all leave the reference unchanged.
	 *
	 * @return void
	 */
	public function testNoMatchLeavesTheReference(): void {
		$answers = [[], new RuntimeException('search down'), 3];
		$this->objects->method('searchObjectsBySlug')->willReturnCallback(
			static function () use (&$answers): array|int {
				$answer = array_shift($answers);
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $answer;
			}
		);

		$this->assertSame('github', $this->names(true)->uuidOf('github', $this->admitsAll()));
		$this->assertSame('github', $this->names(true)->uuidOf('github', $this->admitsAll()));
		$this->assertSame('github', $this->names(true)->uuidOf('github', $this->admitsAll()));
	}//end testNoMatchLeavesTheReference()
}//end class
