<?php

/**
 * The Core ports the Integrations callers of the schema rules and the share filter ask (Y48).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Controller\Support\FederationControllerServices;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaAuthorizationRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SharedObjectPropertiesInterface;
use OCA\OpenRegister\Mcp\BuiltIn\SchemasToolProvider;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Federation\CreatorPropertyFilter;
use OCA\OpenRegister\Service\Rbac\RbacChecks;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCA\OpenRegister\Service\Rbac\SchemaAuthorizationRules;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each port is bound in Core's own map, its callers type against it, and the
 * schema rules answer what the rule objects the schema routes ask answer.
 */
final class IntegrationsCallerPortsTest extends TestCase {

	public function testEachPortIsImplementedAndBoundInCoresMap(): void {
		$this->assertSame(SchemaAuthorizationRules::class, CoreServiceBindings::bindings()[SchemaAuthorizationRulesInterface::class] ?? null);
		$this->assertSame(CreatorPropertyFilter::class, CoreServiceBindings::bindings()[SharedObjectPropertiesInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(SchemaAuthorizationRules::class, SchemaAuthorizationRulesInterface::class));
		$this->assertTrue(is_subclass_of(CreatorPropertyFilter::class, SharedObjectPropertiesInterface::class));
	}

	public function testTheCallersTypeAgainstThePorts(): void {
		$this->assertContains(SchemaAuthorizationRulesInterface::class, $this->constructorTypes(class: SchemasToolProvider::class));
		$this->assertContains(SharedObjectPropertiesInterface::class, $this->constructorTypes(class: FederationControllerServices::class));
	}

	public function testAnOpenEndedExternalGrantIsRefusedAsTheGuardRefusesIt(): void {
		$block = ['read' => [['group' => 'ghost', 'external' => true]]];

		$refusal = (new SchemaAuthorizationRules())->externalGrantRefusal(authorization: $block);

		$this->assertNotNull($refusal);
		$this->assertSame(RbacChecks::externalGrants()->refusalFor($block), $refusal);
		$this->assertNull((new SchemaAuthorizationRules())->externalGrantRefusal(authorization: ['read' => ['hr']]));
	}

	public function testTheCrossOrganisationAnswersAreTheMarkerChangesAnswers(): void {
		$rules  = new SchemaAuthorizationRules();
		$change = RbacRuleChecks::crossOrganisationMarkerChange();
		$wide   = ['read' => ['hr', ['group' => 'public', 'crossOrganisation' => true]]];
		$sent   = (string)json_encode($wide);

		$this->assertSame($change->asStored(authorization: $sent), $rules->authorizationAsStored(authorization: $sent));
		$this->assertTrue($rules->widensCrossOrganisation(old: ['read' => ['hr']], new: $wide));
		$this->assertFalse($rules->widensCrossOrganisation(old: $wide, new: $wide));
	}

	public function testTheOrphanCleanupAnswerIsTheFlagsAnswer(): void {
		$rules    = new SchemaAuthorizationRules();
		$document = ['configuration' => ['orphanCleanup' => true]];

		$this->assertSame(
			RbacRuleChecks::orphanCleanupFlag()->changedBy(schema: new Schema(), document: $document),
			$rules->changesOrphanCleanup(schema: new Schema(), document: $document)
		);
		$this->assertTrue($rules->changesOrphanCleanup(schema: new Schema(), document: $document));
		$this->assertFalse($rules->changesOrphanCleanup(schema: new Schema(), document: ['title' => 'x']));
	}

	/**
	 * The declared parameter types of a class's constructor.
	 *
	 * @param class-string $class The class.
	 *
	 * @return list<string>
	 */
	private function constructorTypes(string $class): array {
		$types = [];
		foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
			$types[] = (string)$parameter->getType();
		}

		return $types;
	}
}
