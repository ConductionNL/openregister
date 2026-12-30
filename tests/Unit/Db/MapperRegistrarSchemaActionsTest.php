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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Db\MapperRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionElevation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionInputSchema::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionShape::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceLoopCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceLoops::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\LifecycleAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\CalculationAnnotationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RelationDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\RecordAnnotationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AnnotationFaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ReferenceNormaliser::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ConfigurationFields::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\FacetConfiguration::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyMerge::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDelta::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AccessDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SubjectDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MapperWiring::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionBody::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionEntry::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionExecution::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionOffer::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionPresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionRunPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectAction\SchemaRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ArchivalDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ArchivalDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\HandoffDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ReferenceCardDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\PartyAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\TeamResourcesDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\UniqueHintDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\NotificationDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\AggregationDeclarationCheckListener::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\SearchDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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
