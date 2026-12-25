<?php

/**
 * The SchemaMapper the registrar builds verifies declared actions with the full validator.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use InvalidArgumentException;
use OCA\OpenRegister\Db\MapperRegistrar;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Flow\MacroActionValidator;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionValidator;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionValidatorInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCA\OpenRegister\Tests\Unit\Support\ProcessDeclarationChecksDispatcher;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Db\MapperRegistrar
 * @covers \OCA\OpenRegister\Db\SchemaMapper
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionValidator
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionElevation
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionInputSchema
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionShape
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ReferenceLoopCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ReferenceLoops
 * @uses \OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks
 * @uses \OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields
 * @uses \OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaComposition
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ParentReference
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PropertyMerge
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PropertyDelta
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck
 * @uses \OCA\OpenRegister\Db\MapperWiring
 * @uses \OCA\OpenRegister\Db\MagicMapperWiring
 * @uses \OCA\OpenRegister\Db\RegisterMapperWiring
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Db\Tenancy\TenancyServices
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionBody
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionEntry
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionExecution
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionIdentity
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionOffer
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionPresentation
 * @uses \OCA\OpenRegister\Service\ObjectAction\ObjectActionRunPolicy
 * @uses \OCA\OpenRegister\Service\ObjectAction\SchemaRules
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache
 * @uses \OCA\OpenRegister\Listener\ArchivalDeclarationChecksListener
 * @uses \OCA\OpenRegister\Listener\HandoffDeclarationChecksListener
 * @uses \OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener
 * @uses \OCA\OpenRegister\Listener\SchemaDeclarationChecksListener
 * @uses \OCA\OpenRegister\Listener\PartyAnnotationRule
 * @uses \OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck
 * @uses \OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks
 * @uses \OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks
 * @uses \OCA\OpenRegister\Listener\TeamResourcesDeclarationCheckListener
 * @uses \OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener
 * @uses \OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener
 * @uses \OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener
 * @uses \OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener
 * @uses \OCA\OpenRegister\Search\Listener\SearchDeclarationChecksListener
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationCheck
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class MapperRegistrarSchemaActionsTest extends TestCase {

	/**
	 * A schema saved by a non-administrator that declares `elevate`.
	 *
	 * @return Schema
	 */
	private function elevatingSchema(): Schema {
		$schema = new Schema();
		$schema->setConfiguration(
			[
				'x-openregister-action' => [
					'publish' => [
						'name' => 'Publish',
						'description' => 'Publish it.',
						'steps' => [['type' => 'openregister.set-fields']],
						'elevate' => [['register' => 'pub', 'schema' => 'publication', 'verbs' => ['create']]],
					],
				],
			]
		);
		$schema->setAuthorization(['publish' => [['group' => 'redactie']]]);
		return $schema;
	}//end elevatingSchema()

	/**
	 * The SchemaMapper as the registrar's factory builds it, for a signed-in non-administrator.
	 *
	 * @return SchemaMapper
	 */
	private function registeredMapper(): SchemaMapper {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(false);
		$macros = $this->createMock(MacroActionValidator::class);
		$macros->method('refusals')->willReturn([]);

		$services = [
			'OCP\IUserSession' => $session,
			'OCP\IGroupManager' => $groups,
			ObjectActionValidatorInterface::class => new ObjectActionValidator($macros, $session, $groups),
		];
		$dispatcher = new ProcessDeclarationChecksDispatcher(objectActions: $services[ObjectActionValidatorInterface::class]);
		$services['OCP\EventDispatcher\IEventDispatcher'] = $dispatcher;
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$services) {
				$services[$id] ??= $this->createMock($id);
				return $services[$id];
			}
		);

		$context = new RecordingRegistrationContext();
		MapperRegistrar::register(context: $context);

		return $context->factories[SchemaMapper::class]($container);
	}//end registeredMapper()

	/**
	 * A non-administrator's `elevate` declaration is refused by the registered mapper.
	 *
	 * @return void
	 */
	public function testANonAdministratorsElevateIsRefused(): void {
		$validate = new ReflectionMethod(SchemaMapper::class, 'cleanObject');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('only an administrator may declare "elevate"');

		$validate->invoke($this->registeredMapper(), $this->elevatingSchema());
	}//end testANonAdministratorsElevateIsRefused()
}//end class
