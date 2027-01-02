<?php

/**
 * Conditional field-level security on the caller's active organisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacCaller;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\PropertyRbacRules;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The spec's "Conditional FLS with organisation matching" with its own names.
 */
#[CoversClass(\OCA\OpenRegister\Service\PropertyRbacHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\ConditionMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\ConditionUserResolvers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\OperatorEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyRbacRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyFlags::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyRevealRecorder::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyRuleEvaluation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyWriteOnlyRules::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ProtectedPropertyRead::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\NestedMatchPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\UndeclaredPropertyConditions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\SchemaProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\StateHiddenProperties::class)]
final class PropertyRbacHandlerOrganisationConditionTest extends TestCase {

	/**
	 * A handler for jan, in no group, whose active organisation is org-1, over a real ConditionMatcher.
	 *
	 * @return PropertyRbacHandler
	 */
	private function handlerForJan(): PropertyRbacHandler {
		$jan = $this->createMock(IUser::class);
		$jan->method('getUID')->willReturn('jan');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($jan);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('getUserGroupIds')->willReturn([]);
		$groups->method('isAdmin')->willReturn(false);

		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('getActiveOrganisation')->willReturn($organisation);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($organisations);

		$matcher = new ConditionMatcher(
			new ConditionUserResolvers($session),
			$container,
			new \OCA\OpenRegister\Service\ConditionComparison(new OperatorEvaluator(logger: new NullLogger())),
			new NullLogger()
		);

		$source = $this->createMock(FieldRulesSourceInterface::class);
		$source->method('resolve')->willReturn(new StateFieldRules());

		return new PropertyRbacHandler(
			caller: new PropertyRbacCaller(userSession: $session, groupManager: $groups),
			rules: new PropertyRbacRules(conditionMatcher: $matcher, stateFieldRules: $source),
			logger: new NullLogger()
		);
	}//end handlerForJan()

	/**
	 * An object of the given organisation with a title and an internal note.
	 *
	 * @param string $uuid         The object.
	 * @param string $organisation Its organisation.
	 *
	 * @return array<string, mixed>
	 */
	private static function objectOf(string $uuid, string $organisation): array {
		return [
			'title' => 'Melding '.$uuid,
			'interneAantekening' => 'alleen voor de eigen organisatie',
			'_organisation' => $organisation,
			'@self' => ['id' => $uuid, 'organisation' => $organisation],
		];
	}//end objectOf()

	/**
	 * The note reads on jan's own organisation's object and is stripped from the other organisation's.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#scenario-conditional-fls-with-organisation-matching
	 *
	 * @return void
	 */
	public function testTheNoteIsVisibleOnTheOwnOrganisationsObjectAndStrippedFromTheOther(): void {
		$schema = new Schema();
		$schema->setProperties([
			'title' => ['type' => 'string'],
			'interneAantekening' => [
				'type' => 'string',
				'authorization' => ['read' => [['group' => 'public', 'match' => ['_organisation' => '$organisation']]]],
			],
		]);
		$handler = $this->handlerForJan();

		$own   = $handler->filterReadableProperties($schema, self::objectOf(uuid: 'obj-1', organisation: 'org-1'));
		$other = $handler->filterReadableProperties($schema, self::objectOf(uuid: 'obj-2', organisation: 'org-2'));

		$this->assertSame('alleen voor de eigen organisatie', $own['interneAantekening'] ?? null);
		$this->assertArrayNotHasKey('interneAantekening', $other);
		$this->assertSame('Melding obj-2', $other['title']);
	}//end testTheNoteIsVisibleOnTheOwnOrganisationsObjectAndStrippedFromTheOther()
}//end class
