<?php

/**
 * The shipped DSAR registers: every policy-pack property is labelled, the denial ground is a generic key list.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Compliance\IdentityVerifyProviderIdsInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\RegulatorEscalateProviderIdsInterface;
use OCA\OpenRegister\Service\Gdpr\Lifecycle\DenialFinaliseGuard;
use OCA\OpenRegister\Service\Gdpr\Policy\DsarPolicyPackResolver;
use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/dsar_policy_pack_register.json and data_subject_request_register.json as shipped.
 */
class DsarRegisterJsonTest extends TestCase {
	/**
	 * One schema of a shipped register file.
	 *
	 * @param string $file   The register file under lib/Settings.
	 * @param string $schema The schema key.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $file, string $schema): array {
		$decoded = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/'.$file), true);
		$this->assertIsArray($decoded, $file.' must be valid JSON');
		$this->assertIsArray($decoded['components']['schemas'][$schema] ?? null, $schema.' must be declared in '.$file);

		return $decoded['components']['schemas'][$schema];
	}//end schema()

	/**
	 * Every property path under a schema node, descending into object properties and array items.
	 *
	 * @param array<string, mixed> $node The schema node.
	 * @param string               $path The path so far.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function propertiesOf(array $node, string $path): array {
		$found = [];
		foreach (($node['properties'] ?? []) as $name => $property) {
			$here         = $path.'.'.$name;
			$found[$here] = $property;
			$found        = array_merge($found, $this->propertiesOf(node: $property, path: $here));
			if (is_array($property['items'] ?? null) === true) {
				$found = array_merge($found, $this->propertiesOf(node: $property['items'], path: $here.'[]'));
			}
		}

		return $found;
	}//end propertiesOf()

	/**
	 * Every property of the policy pack, nested collection items included, carries a title and a description.
	 *
	 * @spec openspec/specs/dsar-policy-pack/spec.md#scenario-every-pack-property-is-human-labelled
	 *
	 * @return void
	 */
	public function testEveryPolicyPackPropertyIsHumanLabelled(): void {
		$properties = $this->propertiesOf(node: $this->schema(file: 'dsar_policy_pack_register.json', schema: 'dsarPolicyPack'), path: 'dsarPolicyPack');

		$nested = array_filter(array_keys($properties), static fn (string $path): bool => str_contains($path, '[]'));
		$this->assertNotSame([], $nested, 'the collections must declare item properties to label');

		foreach ($properties as $path => $property) {
			$this->assertNotSame('', trim((string)($property['title'] ?? '')), $path.' has no title');
			$this->assertNotSame('', trim((string)($property['description'] ?? '')), $path.' has no description');
		}
	}//end testEveryPolicyPackPropertyIsHumanLabelled()

	/**
	 * Every property of the extended data-subject-request case carries a title for its label and a description for its help text.
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-every-added-property-is-human-labelled
	 *
	 * @return void
	 */
	public function testEveryCasePropertyIsHumanLabelled(): void {
		$case       = $this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest');
		$properties = $this->propertiesOf(node: $case, path: 'dataSubjectRequest');

		foreach (['handler', 'receivedAt', 'dueAt', 'closedAt', 'dpiaRequired', 'denialGround', 'regulatorReference'] as $added) {
			$this->assertArrayHasKey('dataSubjectRequest.'.$added, $properties);
		}

		foreach ($properties as $path => $property) {
			$this->assertNotSame('', trim((string)($property['title'] ?? '')), $path.' has no title');
			$this->assertNotSame('', trim((string)($property['description'] ?? '')), $path.' has no description');
		}
	}//end testEveryCasePropertyIsHumanLabelled()

	/**
	 * The denial ground offers generic kebab-case keys only, with no statutory wording in the schema.
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-denial-ground-is-a-config-driven-enum-not-hard-coded-wording
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-a-denied-case-records-ground-and-regulator-reference
	 * @spec openspec/specs/dsar-policy-pack/spec.md#scenario-a-denial-ground-shows-jurisdiction-wording-from-the-pack
	 *
	 * @return void
	 */
	public function testDenialGroundIsAGenericKeyEnum(): void {
		$ground = ($this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest')['properties']['denialGround'] ?? null);
		$this->assertIsArray($ground, 'dataSubjectRequest must declare denialGround');
		$this->assertIsArray($ground['enum'] ?? null, 'denialGround must be an enum declared in the schema');
		$this->assertNotSame([], $ground['enum']);

		foreach ($ground['enum'] as $key) {
			$this->assertMatchesRegularExpression('/^[a-z]+(-[a-z]+)*$/', $key, 'a denial ground is a generic key, not wording');
		}

		$this->assertDoesNotMatchRegularExpression(
			'/\b(art(\.|ikel|icle)?\s*\d|§|AVG|UAVG|GDPR\s+art)/i',
			(string)json_encode($ground['enum']),
			'no statutory citation may be baked into the allowed values'
		);
	}//end testDenialGroundIsAGenericKeyEnum()
	/**
	 * Every denial-ground key a case can carry is worded by every seeded pack, and the case schema words none of them.
	 *
	 * The handler picks a generic key on the case; its label and statutory citation are looked up in the
	 * active pack's denialGrounds by that key. So every key must resolve in every pack, to a non-empty label
	 * and citation, and the case schema must not offer wording of its own that could be shown instead.
	 * `not-applicable` is the exception: it means no ground applies, and the refuse transition rejects it,
	 * so no pack words it.
	 *
	 * @spec openspec/specs/dsar-policy-pack/spec.md#scenario-a-denial-ground-shows-jurisdiction-wording-from-the-pack
	 *
	 * @return void
	 */
	public function testEveryDenialGroundKeyIsWordedByEveryPackAndNotByTheCase(): void {
		$case   = $this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest');
		$ground = ($case['properties']['denialGround'] ?? []);
		$keys   = ($ground['enum'] ?? []);
		$this->assertNotSame([], $keys, 'dataSubjectRequest.denialGround must offer keys');

		$wording = array_intersect(array_keys($ground), ['oneOf', 'anyOf', 'x-enum-labels', 'x-enumNames', 'enumNames', 'x-labels']);
		$this->assertSame([], array_values($wording), 'the case schema must not word the denial grounds itself');

		$pack = $this->schema(file: 'dsar_policy_pack_register.json', schema: 'dsarPolicyPack');
		$item = ($pack['properties']['denialGrounds']['items']['properties'] ?? []);
		$mapped = array_values(array_intersect(['key', 'label', 'citation'], array_keys($item)));
		$this->assertSame(['key', 'label', 'citation'], $mapped, 'a pack maps a key to a label and a citation');

		$packs = $this->seededPacks();
		$this->assertNotSame([], $packs);
		foreach ($packs as $slug => $pack) {
			$byKey = array_column(($pack['denialGrounds'] ?? []), null, 'key');
			foreach (array_diff($keys, ['not-applicable']) as $key) {
				$this->assertArrayHasKey($key, $byKey, $slug.' does not word the denial ground '.$key);
				$this->assertNotSame('', trim((string)($byKey[$key]['label'] ?? '')), $slug.' has no label for '.$key);
				$this->assertNotSame('', trim((string)($byKey[$key]['citation'] ?? '')), $slug.' has no citation for '.$key);
			}
		}
	}//end testEveryDenialGroundKeyIsWordedByEveryPackAndNotByTheCase()

	/**
	 * The seeded policy packs of a shipped register file, by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function seededPacks(): array {
		$decoded = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/dsar_policy_pack_register.json'), true);
		$packs   = [];
		foreach (($decoded['x-openregister']['seedData']['objects']['dsarPolicyPack'] ?? []) as $pack) {
			$packs[(string)($pack['slug'] ?? '')] = $pack;
		}

		return $packs;
	}//end seededPacks()

	/**
	 * A pack is a plain object of the dsar-policy-packs register: no handler class, no threshold constant in the resolver.
	 *
	 * @spec openspec/specs/dsar-policy-pack/spec.md#scenario-a-pack-is-stored-as-a-declarative-config-object
	 *
	 * @return void
	 */
	public function testAPackIsAPlainRegisterObject(): void {
		$file    = (string)file_get_contents(__DIR__.'/../../../lib/Settings/dsar_policy_pack_register.json');
		$decoded = json_decode($file, true);
		$this->assertSame(
			['dsarPolicyPack'],
			($decoded['components']['registers']['dsar-policy-packs']['schemas'] ?? null),
			'the pack schema must live in the dsar-policy-packs register'
		);

		$schema = $this->schema(file: 'dsar_policy_pack_register.json', schema: 'dsarPolicyPack');
		$bound = [];
		array_walk_recursive(
			$schema,
			static function ($value) use (&$bound): void {
				if (is_string($value) === true && preg_match('/^\\\\?OCA\\\\/', $value) === 1) {
					$bound[] = $value;
				}
			}
		);
		$this->assertSame([], $bound, 'the pack schema must not bind a PHP handler or service');
		$behaviour = ['x-openregister-lifecycle', 'x-openregister-actions', 'x-openregister-hooks'];
		$this->assertSame([], array_values(array_intersect(array_keys($schema), $behaviour)), 'a pack carries no behaviour of its own');

		$resolver = (string)file_get_contents(__DIR__.'/../../../lib/Service/Gdpr/Policy/DsarPolicyPackResolver.php');
		$this->assertDoesNotMatchRegularExpression('/const\s+[A-Z_]+\s*=\s*-?\d/', $resolver, 'the resolver must not hold a numeric threshold constant');
		$this->assertStringContainsString("REGISTER_SLUG = 'dsar-policy-packs'", $resolver, 'the resolver reads packs from the pack register');
	}//end testAPackIsAPlainRegisterObject()

	/**
	 * The seed ships a jurisdiction-neutral default pack whose values resolve and whose seams point at the fail-closed providers.
	 *
	 * @spec openspec/specs/dsar-policy-pack/spec.md#scenario-fresh-install-has-a-working-default-pack
	 *
	 * @return void
	 */
	public function testTheSeedShipsAWorkingFailClosedDefaultPack(): void {
		$packs = $this->seededPacks();
		$this->assertArrayHasKey('pack-default', $packs, 'the seed must ship a default pack');
		$default = $packs['pack-default'];

		$this->assertSame(DsarPolicyPackResolver::DEFAULT_JURISDICTION, ($default['jurisdiction'] ?? null), 'the resolver falls back to this pack');
		$this->assertGreaterThan(0, $default['deadlineDurationDays'] ?? 0);
		$this->assertGreaterThan(0, $default['extensionDurationDays'] ?? 0);

		$tiers = array_column(($default['escalationTiers'] ?? []), 'offsetDays', 'tier');
		$this->assertSame(['reminder', 'escalation', 'breach'], array_keys($tiers), 'every escalation tier must resolve a boundary');
		foreach ($tiers as $tier => $offset) {
			$this->assertIsInt($offset, $tier.' has no resolvable boundary');
		}

		$this->assertNotSame([], ($default['denialGrounds'] ?? []), 'the default pack must word the denial grounds');
		foreach ($default['denialGrounds'] as $ground) {
			$this->assertNotSame('', trim((string)($ground['label'] ?? '')), ($ground['key'] ?? '?').' has no label');
		}

		$windows = array_column(($default['retentionWindows'] ?? []), 'durationMonths', 'key');
		$this->assertArrayHasKey('standard', $windows);
		$this->assertGreaterThan(0, $windows['standard']);

		$this->assertSame(IdentityVerifyProviderIdsInterface::NULL_PROVIDER_ID, $default['identityVerifyProvider'] ?? null);
		$this->assertSame(RegulatorEscalateProviderIdsInterface::NULL_PROVIDER_ID, $default['regulatorEscalateProvider'] ?? null);
	}//end testTheSeedShipsAWorkingFailClosedDefaultPack()

	/**
	 * Every id, role, token and provider reference in the seeded packs is a placeholder; the NL pack is marked illustrative.
	 *
	 * @spec openspec/specs/dsar-policy-pack/spec.md#scenario-seed-packs-use-only-safe-placeholders
	 *
	 * @return void
	 */
	public function testSeedPacksUseOnlySafePlaceholders(): void {
		$packs = $this->seededPacks();
		$this->assertArrayHasKey('pack-nl-example', $packs, 'the seed must ship the illustrative NL pack');

		$failClosed = [IdentityVerifyProviderIdsInterface::NULL_PROVIDER_ID, RegulatorEscalateProviderIdsInterface::NULL_PROVIDER_ID];
		foreach ($packs as $slug => $pack) {
			foreach (($pack['roleMapping'] ?? []) as $role => $value) {
				$this->assertSame('<role-id>', $value, $slug.' binds role '.$role.' to a real value');
			}

			$this->assertMatchesRegularExpression('/^<[a-z-]+>$/', (string)($pack['privacyOfficerGroup'] ?? ''), $slug.' names a real privacy officer group');
			foreach (['identityVerifyProvider', 'regulatorEscalateProvider'] as $selector) {
				$value = (string)($pack[$selector] ?? '');
				$this->assertTrue(
					$value === '<provider-id>' || in_array($value, $failClosed, true),
					$slug.' '.$selector.' is neither a placeholder nor the fail-closed default: '.$value
				);
			}

			$encoded = (string)json_encode($pack);
			preg_match_all('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $encoded, $uuids);
			foreach ($uuids[0] as $uuid) {
				$this->assertSame('00000000-0000-0000-0000-000000000000', $uuid, $slug.' carries a realistic UUID');
			}

			$secret = '/(token|secret|password|api[_-]?key)"\s*:\s*"(?!YOUR_TOKEN_HERE")/i';
			$this->assertDoesNotMatchRegularExpression($secret, $encoded, $slug.' carries a realistic secret');
		}

		$nl = $packs['pack-nl-example'];
		$this->assertStringContainsString('illustratief', (string)$nl['name'], 'the NL pack must be marked illustrative');
		foreach (($nl['denialGrounds'] ?? []) as $ground) {
			$this->assertStringContainsString('(illustratief)', (string)($ground['citation'] ?? ''), 'an NL citation must not read as authoritative');
		}
	}//end testSeedPacksUseOnlySafePlaceholders()

	/**
	 * The extended case lifecycle keeps `received` as its initial state and fulfilled/refused/closed as its finals.
	 *
	 * @spec openspec/specs/dsar-case-lifecycle/spec.md#scenario-initial-and-final-semantics-are-preserved
	 *
	 * @return void
	 */
	public function testTheCaseLifecycleKeepsItsInitialAndFinalStates(): void {
		$lifecycle = ($this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest')['x-openregister-lifecycle'] ?? null);
		$this->assertIsArray($lifecycle, 'dataSubjectRequest must declare its lifecycle');
		$this->assertSame('status', $lifecycle['field'] ?? null);
		$this->assertSame('received', $lifecycle['initial'] ?? null);
		$this->assertSame(['fulfilled', 'refused', 'closed'], $lifecycle['final'] ?? null);

		foreach (($lifecycle['transitions'] ?? []) as $name => $transition) {
			if (array_intersect($lifecycle['final'], (array)($transition['from'] ?? [])) !== []) {
				$this->assertContains($transition['to'] ?? null, $lifecycle['final'], $name.' must not reopen a final case');
			}
		}
	}//end testTheCaseLifecycleKeepsItsInitialAndFinalStates()

	/**
	 * A case advanced by `assign` and then `collectEvidence` ends in the declared target states.
	 *
	 * The graph is read from the shipped register and walked the way the lifecycle engine
	 * does: a transition applies only from a state it lists, and moves the case to its `to`.
	 *
	 * @spec openspec/specs/dsar-case-lifecycle/spec.md#scenario-case-advances-through-declared-transitions
	 *
	 * @return void
	 */
	public function testAssignThenCollectEvidenceAdvancesTheCaseThroughItsDeclaredStates(): void {
		$lifecycle   = ($this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest')['x-openregister-lifecycle'] ?? []);
		$transitions = ($lifecycle['transitions'] ?? []);
		$state       = $lifecycle['initial'] ?? null;
		$this->assertSame('received', $state);

		$visited = [];
		foreach (['assign', 'collectEvidence'] as $name) {
			$this->assertArrayHasKey($name, $transitions, 'the lifecycle must declare '.$name);
			$this->assertContains($state, $transitions[$name]['from'], $name.' must be allowed from '.$state);
			$state     = $transitions[$name]['to'];
			$visited[] = $state;
		}

		$this->assertSame(['verifying', 'evidence-collection'], $visited);
		$this->assertNotContains('received', $transitions['collectEvidence']['from'], 'a case that was only received cannot collect evidence before it is assigned');
	}//end testAssignThenCollectEvidenceAdvancesTheCaseThroughItsDeclaredStates()

	/**
	 * Finalising a drafted denial is the one way into `refused` from a draft, and it runs behind the denial guard.
	 *
	 * The guard itself allows the transition once a regulatorReference is recorded
	 * (DenialFinaliseGuardTest::testFinaliseAllowedWithRegulatorReference); this pins that the
	 * shipped lifecycle sends finaliseDenial from `denial-drafted` to the final `refused` state
	 * through that guard, and that drafting leaves the case in `denial-drafted`.
	 *
	 * @spec openspec/specs/dsar-case-lifecycle/spec.md#scenario-finalise-denial-succeeds-once-the-reference-is-recorded
	 * @spec openspec/specs/dsar-case-api/spec.md#scenario-transition-endpoint-drives-the-declared-lifecycle
	 *
	 * @return void
	 */
	public function testFinaliseDenialReachesRefusedBehindTheDenialGuard(): void {
		$lifecycle   = ($this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest')['x-openregister-lifecycle'] ?? []);
		$transitions = ($lifecycle['transitions'] ?? []);

		$finalise = ($transitions['finaliseDenial'] ?? null);
		$this->assertIsArray($finalise, 'the lifecycle must declare finaliseDenial');
		$this->assertSame(['denial-drafted'], $finalise['from'] ?? null, 'only a drafted denial can be finalised');
		$this->assertSame('refused', $finalise['to'] ?? null);
		$this->assertContains('refused', $lifecycle['final'] ?? [], 'refused must be a final state');
		$this->assertSame(DenialFinaliseGuard::class, $finalise['requires'] ?? null, 'finalising must run the denial guard');

		$this->assertSame('denial-drafted', $transitions['draftDenial']['to'] ?? null);
		$this->assertArrayNotHasKey('requires', $transitions['draftDenial'] ?? [], 'drafting a denial is not gated');
	}//end testFinaliseDenialReachesRefusedBehindTheDenialGuard()

	/**
	 * The case-management properties added to dataSubjectRequest are all optional, so existing objects stay valid.
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-added-properties-are-optional-and-non-breaking
	 *
	 * @return void
	 */
	public function testAddedCasePropertiesAreOptional(): void {
		$schema = $this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest');
		$this->assertSame(['subjectId', 'type', 'status', 'receivedAt'], $schema['required'] ?? null, 'only the original properties may be required');

		$added = ['handler', 'dueAt', 'closedAt', 'extendedUntil', 'dpiaRequired', 'denialGround', 'regulatorReference', 'evidence', 'redactions'];
		foreach ($added as $property) {
			$this->assertArrayHasKey($property, $schema['properties'], $property.' must be declared');
			$this->assertNotContains($property, $schema['required'], $property.' must stay optional');
		}

		foreach (['subjectId', 'type', 'status', 'receivedAt'] as $original) {
			$this->assertArrayHasKey($original, $schema['properties'], $original.' must not be removed or renamed');
		}
	}//end testAddedCasePropertiesAreOptional()

	/**
	 * The case schema stores the handler and the case timestamps, and leaves the case to ObjectService's own scoping.
	 *
	 * The case is a plain object of the register: no authorization block or configuration may switch RBAC or
	 * multitenancy off for it, and no custom Entity or Mapper may stand in for ObjectService (ADR-001).
	 *
	 * @spec openspec/specs/dsar-case-entity/spec.md#scenario-case-carries-handler-assignment-and-case-timestamps
	 *
	 * @return void
	 */
	public function testTheCaseCarriesItsHandlerAndTimestampsUnderObjectServiceScoping(): void {
		$schema = $this->schema(file: 'data_subject_request_register.json', schema: 'dataSubjectRequest');

		$this->assertSame('string', $schema['properties']['handler']['type'] ?? null, 'the handler is stored as an identifier');
		foreach (['receivedAt', 'dueAt', 'closedAt'] as $timestamp) {
			$this->assertSame('string', $schema['properties'][$timestamp]['type'] ?? null, $timestamp.' must be a string');
			$this->assertSame('date-time', $schema['properties'][$timestamp]['format'] ?? null, $timestamp.' must be a date-time');
		}

		$this->assertArrayNotHasKey('authorization', $schema, 'the case keeps the default authenticated RBAC');
		$this->assertArrayNotHasKey('configuration', $schema, 'no schema configuration may switch multitenancy off');
		$this->assertSame(
			[],
			glob(__DIR__.'/../../../lib/Db/*DataSubjectRequest*.php'),
			'the case is read and written through ObjectService, never a custom Entity or Mapper'
		);
	}//end testTheCaseCarriesItsHandlerAndTimestampsUnderObjectServiceScoping()
}//end class
