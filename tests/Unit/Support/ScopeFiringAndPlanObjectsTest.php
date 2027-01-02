<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: UniqueFieldScope (the count
 * filter scopes uniqueness to the write's organisation: an organisation
 * context wins, then a requested organisation the caller may use, then the
 * default for new entities, else only organisationless rows; caller
 * filters win; RBAC and multitenancy are off for the count),
 * RuleFiring's template and channel accessors, SetFieldsPlan::forItem and
 * RuleAttachment::requiresPrior.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Service\Flow\Nodes\SetFieldsPlan;
use OCA\OpenRegister\Service\Object\UniqueFieldScope;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\Rules\RuleAttachment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\UniqueFieldScope::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleFiring::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SetFieldsPlan::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rules\RuleAttachment::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ScopeFiringAndPlanObjectsTest extends TestCase {

	private const OFF = ['_rbac' => false, '_multitenancy' => false];

	public function testWithoutOrganisationsOnlyOrganisationlessRowsCount(): void {
		$scope = new UniqueFieldScope(null);

		$this->assertSame(
			['code' => 'A1', '@self' => ['organisation' => ['isnull' => true]]] + self::OFF,
			$scope->countFilters(['@self' => ['organisation' => 'org-1']], ['code' => 'A1'])
		);
		$this->assertFalse($scope->countsOrganisationlessSeparately());
	}

	public function testARequestedOrganisationTheCallerMayUseScopesTheCount(): void {
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->method('hasAccessToOrganisation')->willReturnCallback(static fn (string $uuid): bool => $uuid === 'org-1');
		$organisations->method('getOrganisationForNewEntity')->willReturn('org-default');
		$scope = new UniqueFieldScope($organisations);

		$this->assertSame(
			['organisation' => ['in' => ['org-1'], 'orNull' => true]],
			$scope->countFilters(['@self' => ['organisation' => 'org-1']], [])['@self']
		);
		$this->assertSame(
			['organisation' => ['in' => ['org-default'], 'orNull' => true]],
			$scope->countFilters(['@self' => ['organisation' => 'org-2']], [])['@self']
		);
		$this->assertSame(
			['organisation' => ['in' => ['org-default'], 'orNull' => true]],
			$scope->countFilters(['@self' => ['organisation' => '']], [])['@self']
		);
		$this->assertSame(
			['organisation' => ['in' => ['org-default'], 'orNull' => true]],
			$scope->countFilters([], [])['@self']
		);
	}

	public function testAnEmptyRequestedOrganisationIsNeverUsed(): void {
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->method('hasAccessToOrganisation')->willReturn(true);
		$organisations->method('getOrganisationForNewEntity')->willReturn('org-default');

		$this->assertSame(
			['organisation' => ['in' => ['org-default'], 'orNull' => true]],
			(new UniqueFieldScope($organisations))->countFilters(['@self' => ['organisation' => '']], [])['@self']
		);
	}

	public function testNoDefaultOrganisationFallsBackToOrganisationless(): void {
		foreach ([null, ''] as $default) {
			$organisations = $this->createMock(OrganisationServiceInterface::class);
			$organisations->method('hasAccessToOrganisation')->willReturn(false);
			$organisations->method('getOrganisationForNewEntity')->willReturn($default);

			$this->assertSame(
				['organisation' => ['isnull' => true]],
				(new UniqueFieldScope($organisations))->countFilters(['@self' => ['organisation' => 'org-9']], [])['@self']
			);
		}
	}

	public function testAnOrganisationContextWinsAndCountsSeparately(): void {
		$organisations = $this->createMock(OrganisationServiceInterface::class);
		$organisations->expects($this->never())->method('getOrganisationForNewEntity');
		$scope = new UniqueFieldScope($organisations);

		(new OrganisationContext())->run('org-ctx', function () use ($scope): void {
			$this->assertTrue($scope->countsOrganisationlessSeparately());
			$this->assertSame(
				['organisation' => ['in' => ['org-ctx'], 'orNull' => true]],
				$scope->countFilters(['@self' => ['organisation' => 'org-1']], [])['@self']
			);
			$this->assertSame(
				['organisation' => ['in' => ['org-ctx'], 'orNull' => true]],
				(new UniqueFieldScope(null))->countFilters([], [])['@self']
			);
		});
		$this->assertFalse($scope->countsOrganisationlessSeparately());
	}

	public function testCallerFiltersWinOverTheAddedOnes(): void {
		$filters = (new UniqueFieldScope(null))->countFilters([], ['@self' => ['deleted' => null], '_rbac' => true, 'code' => 'A1']);

		$this->assertSame(['deleted' => null], $filters['@self']);
		$this->assertTrue($filters['_rbac']);
		$this->assertFalse($filters['_multitenancy']);
		$this->assertSame('A1', $filters['code']);
	}

	public function testRuleFiringTemplatesAndChannels(): void {
		$object = new ObjectEntity();
		$object->setObject(['title' => 'Aanvraag']);
		$schema = new Schema();
		$schema->setSlug('aanvraag');

		$bare = new RuleFiring(new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('rule-1', [], $schema, 'object_created'), $object, []);
		$this->assertSame('rule-1', $bare->subjectTemplate());
		$this->assertNull($bare->messageTemplate());
		$this->assertSame([], $bare->recipientsSpec());
		$this->assertFalse($bare->hasChannel('email'));
		$this->assertSame('Aanvraag', $bare->data['title']);
		$this->assertSame('aanvraag', $bare->schemaSlug);

		$spec = ['subject' => 'Nieuw', 'message' => 'Er is iets', 'recipients' => 'owner'];
		$firing = new RuleFiring(new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('rule-2', $spec, $schema, 'object_created'), $object, []);
		$firing->channels = ['notification', 'email'];
		$this->assertSame('Nieuw', $firing->subjectTemplate());
		$this->assertSame('Er is iets', $firing->messageTemplate());
		$this->assertSame(['owner'], $firing->recipientsSpec());
		$this->assertTrue($firing->hasChannel('email'));
		$this->assertFalse($firing->hasChannel('talk'));
	}

	public function testAPlanForAnItemIsACopy(): void {
		$plan = new SetFieldsPlan(['set' => ['a' => 1], 'remove' => 'b', 'keepOnlySet' => 'yes'], ['ctx' => 1], 3);

		$this->assertSame(['a' => 1], $plan->set);
		$this->assertSame(['b'], $plan->remove);
		$this->assertSame([], $plan->compute);
		$this->assertSame([], $plan->rename);
		$this->assertFalse($plan->keepOnlySet);
		$this->assertSame(0, $plan->itemIndex());

		$second = $plan->forItem(2);
		$this->assertNotSame($plan, $second);
		$this->assertSame(2, $second->itemIndex());
		$this->assertSame(0, $plan->itemIndex());
		$this->assertSame(['a' => 1], $second->set);
		$this->assertSame(3, $second->itemCount);
		$this->assertTrue((new SetFieldsPlan(['keepOnlySet' => true], [], 1))->keepOnlySet);
	}

	public function testOnlyATrueFlagRequiresAPriorDocument(): void {
		$this->assertTrue((new RuleAttachment('r', ['requiresPrior' => true], 'approve'))->requiresPrior());
		$this->assertFalse((new RuleAttachment('r', ['requiresPrior' => 'true'], 'approve'))->requiresPrior());
		$this->assertFalse((new RuleAttachment('r', [], null))->requiresPrior());
	}
}
