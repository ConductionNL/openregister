<?php

/**
 * The shipped report-templates schema offers a template only to its audience.
 *
 * The objects API lists and reads templates under the schema's authorization
 * block, so the block decides who sees a template: everyone in the template's
 * organisation when it names no groups, otherwise only members of a named
 * group, and nobody whose active organisation switched it off. Writes are for
 * administrators (and, by the owner bypass, the template's owner).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/report-template-audience/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\Rbac\MemberOfResolver;
use OCA\OpenRegister\Service\Rbac\SchemaRegisterLookup;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for the audience rules of the shipped report-templates schema.
 */
class ReportTemplateAudienceListingTest extends TestCase {

	/**
	 * The schema's authorization block as shipped.
	 *
	 * @return array<string, mixed>
	 */
	private static function authorization(): array {
		$descriptor = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/report_templates_register.json'), true);
		return $descriptor['components']['schemas']['report-templates']['authorization'];
	}//end authorization()

	/**
	 * The shipped schema.
	 *
	 * @return Schema
	 */
	private static function schema(): Schema {
		$descriptor = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/report_templates_register.json'), true);
		$schema     = new Schema();
		$schema->setId(31);
		$schema->setSlug('report-templates');
		$schema->setProperties($descriptor['components']['schemas']['report-templates']['properties']);
		$schema->setAuthorization(self::authorization());
		return $schema;
	}//end schema()

	/**
	 * A real permission handler for one user in the given groups, with deny enforcing.
	 *
	 * @param array<int, string> $groups       The user's groups.
	 * @param string             $organisation The user's active organisation.
	 *
	 * @return PermissionHandler
	 */
	private function handlerFor(array $groups, string $organisation): PermissionHandler {
		$user = $this->createStub(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createStub(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$users = $this->createStub(originalClassName: IUserManager::class);
		$users->method('get')->willReturn($user);
		$groupManager = $this->createStub(originalClassName: IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);
		$groupManager->method('isAdmin')->willReturn(in_array('admin', $groups, true));
		$groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $who, string $group): bool => in_array($group, $groups, true)
		);

		$appConfig = $this->createStub(originalClassName: IAppConfig::class);
		$appConfig->method('getValueBool')->willReturnCallback(
			static fn (string $app, string $key, bool $default=false): bool => $default
		);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => ($key === 'deny_enforcement' ? 'enforcing' : $default)
		);

		$schemas   = $this->createStub(originalClassName: SchemaMapper::class);
		$registers = $this->createStub(originalClassName: RegisterMapper::class);
		$objects   = $this->createStub(originalClassName: MagicMapper::class);
		$evaluator = new OperatorEvaluator(logger: new NullLogger());
		$container = $this->createStub(originalClassName: ContainerInterface::class);
		$matcher   = new ConditionMatcher(
			users: new ConditionUserResolvers(userSession: $session, groupManager: $groupManager, memberOfResolver: new MemberOfResolver(lookup: new SchemaRegisterLookup(schemas: $schemas, registers: $registers), container: $container, operators: $evaluator, logger: new NullLogger())),
			container: $container,
			operatorEvaluator: $evaluator,
			logger: new NullLogger()
		);

		$handler = PermissionHandlerFactory::create(
			userSession: $session,
			userManager: $users,
			groupManager: $groupManager,
			schemaMapper: $schemas,
			objectEntityMapper: $objects,
			conditionMatcher: $matcher,
			appConfig: $appConfig,
			logger: new NullLogger(),
			container: $container,
		);

		$active = new Organisation();
		$active->setUuid($organisation);
		$organisations = $this->createStub(originalClassName: OrganisationServiceInterface::class);
		$organisations->method('getActiveOrganisation')->willReturn($active);

		$container->method('get')->willReturnCallback(
			static function (string $id) use ($handler, $registers, $objects, $organisations) {
				if ($id === OrganisationServiceInterface::class) {
					return $organisations;
				}

				if ($id === PermissionHandlerInterface::class) {
					return $handler;
				}

				if ($id === RegisterMapper::class) {
					return $registers;
				}

				if ($id === MagicMapper::class) {
					return $objects;
				}

				throw new RuntimeException('Not in this test: ' . $id);
			}
		);

		return $handler;
	}//end handlerFor()

	/**
	 * Whether alice, active in an organisation, may perform an action on a template.
	 *
	 * @param array<int, string>        $groups       Alice's groups.
	 * @param array<string, mixed>|null $audience     The template's audience, or null for none.
	 * @param string                    $organisation Alice's active organisation.
	 * @param string                    $action       The action.
	 *
	 * @return bool
	 */
	private function allows(array $groups, ?array $audience, string $organisation, string $action='read'): bool {
		$data = ['name' => 'Complaints per officer', 'sections' => [['key' => 'total', 'type' => 'total']]];
		if ($audience !== null) {
			$data['audience'] = $audience;
		}

		$template = new ObjectEntity();
		$template->setUuid('t-1');
		$template->setOwner('bob');
		$template->setOrganisation('org-a');
		$template->setObject($data);

		$handler = $this->handlerFor(groups: $groups, organisation: $organisation);

		return $handler->hasPermission(ask: (new PermissionAsk(schema: self::schema(), action: $action))->askedBy(userId: 'alice', objectOwner: 'bob')->about(object: $template, register: null));
	}//end allows()

	/**
	 * Scenario "Only the audience may render": a user outside the named group is not offered the template.
	 *
	 * @return void
	 */
	public function testAUserOutsideTheAudienceGroupIsNotOfferedTheTemplate(): void {
		$this->assertFalse(condition: $this->allows(groups: ['users'], audience: ['groups' => ['controllers']], organisation: 'org-a'));
	}//end testAUserOutsideTheAudienceGroupIsNotOfferedTheTemplate()

	/**
	 * A member of a named group is offered the template.
	 *
	 * @return void
	 */
	public function testAMemberOfTheAudienceGroupIsOfferedTheTemplate(): void {
		$this->assertTrue(condition: $this->allows(groups: ['users', 'controllers'], audience: ['groups' => ['controllers']], organisation: 'org-a'));
	}//end testAMemberOfTheAudienceGroupIsOfferedTheTemplate()

	/**
	 * A template without an audience is offered to everyone in its organisation, and to nobody outside it.
	 *
	 * @return void
	 */
	public function testATemplateWithoutAudienceIsOfferedWithinItsOrganisation(): void {
		$this->assertTrue(condition: $this->allows(groups: ['users'], audience: null, organisation: 'org-a'));
		$this->assertFalse(condition: $this->allows(groups: ['users'], audience: null, organisation: 'org-b'));
	}//end testATemplateWithoutAudienceIsOfferedWithinItsOrganisation()

	/**
	 * Scenario "Switched off for an organisation": a user of that organisation is not offered it, even in a named group.
	 *
	 * @return void
	 */
	public function testATemplateSwitchedOffForTheOrganisationIsNotOffered(): void {
		$this->assertFalse(condition: $this->allows(groups: ['controllers'], audience: ['groups' => ['controllers'], 'disabledFor' => ['org-a']], organisation: 'org-a'));
		$this->assertFalse(condition: $this->allows(groups: ['users'], audience: ['disabledFor' => ['org-a']], organisation: 'org-a'));
		$this->assertTrue(condition: $this->allows(groups: ['users'], audience: ['disabledFor' => ['org-z']], organisation: 'org-a'));
	}//end testATemplateSwitchedOffForTheOrganisationIsNotOffered()

	/**
	 * Only an administrator may create, change or delete a template that is not their own.
	 *
	 * @return void
	 */
	public function testOnlyAnAdministratorMayWriteSomeoneElsesTemplate(): void {
		foreach (['update', 'delete'] as $action) {
			$this->assertFalse(condition: $this->allows(groups: ['controllers'], audience: null, organisation: 'org-a', action: $action), message: $action);
			$this->assertTrue(condition: $this->allows(groups: ['admin'], audience: null, organisation: 'org-a', action: $action), message: $action);
		}

		$this->assertSame(expected: ['admin'], actual: self::authorization()['create']);
	}//end testOnlyAnAdministratorMayWriteSomeoneElsesTemplate()
}//end class
