<?php

/**
 * Direct tests for ObjectActionGate::elevated, OAuth2ClientRegistration::flow and RegisterScopedSchemaResolvers::over,
 * three public methods no unit test called by name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Credential\OAuth2ClientRegistration;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\ObjectAction\ElevatedWrite;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationEntries;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevationScope;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevator;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionGate;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolvers;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class ElevatedRunAndSmallFactoriesDirectTest extends TestCase {

	private function gate(): ObjectActionGate {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(9);

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturnCallback(
			static function (string|int $id) use ($register): Register {
				if ($id !== 'zaken') {
					throw new DoesNotExistException('no register');
				}

				return $register;
			}
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ines');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ObjectActionGate(
			$this->createMock(ObjectAccessInterface::class),
			$session,
			$this->createMock(IL10N::class),
			new ObjectActionElevator(new ObjectActionElevationEntries($registers, $schemas), $session)
		);
	}

	public function testTheOperationRunsWithTheActionsResolvedElevationAndAttribution(): void {
		$definition = ObjectActionDefinition::fromDeclaration('close', [
			'steps' => [],
			'elevate' => [
				['register' => 'zaken', 'schema' => 'zaak', 'verbs' => ['update']],
				['register' => 'gone', 'schema' => 'zaak', 'verbs' => ['delete']],
			],
		]);

		$inside = $this->gate()->elevated(
			$definition,
			static function (): array {
				$update = ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'update'));
				$delete = ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'delete'));

				return [$update, $delete, ObjectActionElevationScope::attributionFor(3, 9, 'update')];
			}
		);

		$this->assertSame([true, false, ['elevatedBy' => 'close', 'triggeredBy' => 'ines', 'runAs' => 'system']], $inside);
		$this->assertFalse(ObjectActionElevationScope::permits(new ElevatedWrite(9, 3, 'update')), 'the elevation ends with the run');
	}

	public function testTheFlowReadsTheRegistrationsClaims(): void {
		$registration = new OAuth2ClientRegistration(['oauth2' => ['defaultScopes' => ['read']]], ['sc' => ['mail', 'calendar']], 'https://x.test/cb');

		$this->assertSame(['mail', 'calendar'], $registration->flow()->scopes(['oauth2' => ['defaultScopes' => ['read']]]));
		$this->assertSame(['read'], (new OAuth2ClientRegistration([], [], ''))->flow()->scopes(['oauth2' => ['defaultScopes' => ['read']]]));
	}

	public function testOverBuildsAResolverOnTheGivenMappers(): void {
		$register = new Register();
		$register->setId(4);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->with('zaken')->willReturn($register);

		$resolver = RegisterScopedSchemaResolvers::over($registers, $this->createMock(SchemaMapperInterface::class));

		$this->assertInstanceOf(RegisterScopedSchemaResolver::class, $resolver);
		$this->assertSame($register, $resolver->resolveRegister('zaken'));
	}
}
