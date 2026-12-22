<?php

/**
 * What a register's RBAC declarations mean for the generated OpenAPI document.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/oas-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Authorization\RbacGroupCollector;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use OCA\OpenRegister\Service\Rbac\EffectiveAuthorization;
use OCA\OpenRegister\Service\Schemas\SchemaCatalogue;
use Psr\Log\LoggerInterface;

/**
 * Turns a schema's authorization block into scopes, security requirements and
 * a describable property list.
 *
 * 🔴 A DESCRIPTION IS A DISCLOSURE. The document names every property of
 * every schema, so a property the caller may not read must not appear in it
 * either: `maySummarise()` is the same question the aggregation surface asks,
 * deliberately, because two answers to "may this be named" is how a field
 * stays hidden in one place and listed in another.
 *
 * Kept apart from {@see OasService} because that class is about the SHAPE of
 * the document — paths, operations, parameters, references — and this is
 * about who may see what. They were one class only because the generator
 * grew the RBAC questions as it went.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) Carried from `OasService`, unchanged:
 * the named declaration readers this leans on are the ones `phpmd.xml`
 * excepts by name.
 *
 * @spec openspec/specs/oas-generation/spec.md
 */
class OasRbacAnnotator {

	/**
	 * The response an operation answers when the caller lacks the required group.
	 *
	 * @var array<string, mixed>
	 */
	private const FORBIDDEN_RESPONSE = [
		'description' => 'Forbidden — user does not have the required group membership for this action',
		'content' => [
			'application/json' => [
				'schema' => ['$ref' => '#/components/schemas/Error'],
			],
		],
	];

	/**
	 * The block a schema is actually governed by.
	 *
	 * @var EffectiveAuthorization
	 */
	private EffectiveAuthorization $authorization;

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface           $registerMapper Resolves the register a schema's authorization falls back to.
	 * @param LoggerInterface|null     $logger         Where an unreadable rule is noted.
	 * @param PropertyRbacHandlerInterface|null $propertyRbac   Withholds a property the caller may not read.
	 */
	public function __construct(
		RegisterMapperInterface $registerMapper,
		private readonly ?LoggerInterface $logger = null,
		private readonly ?PropertyRbacHandlerInterface $propertyRbac = null,
	) {
		$this->authorization = new EffectiveAuthorization(registerMapper: $registerMapper);
	}//end __construct()

	/**
	 * Extract unique RBAC groups from schema-level and property-level authorization rules
	 *
	 * Collects groups from the schema's authorization field (CRUD-level access control)
	 * and from individual property authorization rules (field-level access control).
	 *
	 * @param object $schema The schema object
	 *
	 * @return array{createGroups: string[], readGroups: string[], updateGroups: string[], deleteGroups: string[]}
	 *                                                                                                             Unique groups per CRUD action
	 *
	 * @spec openspec/specs/deprecate-published-metadata/spec.md
	 */
	public function extractSchemaGroups(object $schema): array {
		$perAction = ['create' => [], 'read' => [], 'update' => [], 'delete' => []];

		// Step 1: the effective authorization (schema-level, or the register cascade).
		$effectiveAuth = $this->authorization->forSchema(schema: $schema);
		if (is_array($effectiveAuth) === true && empty($effectiveAuth) === false) {
			$this->collectGroups(block: $effectiveAuth, into: $perAction);
		}

		// Step 2: the property-level authorization, which can name groups the
		// schema-level block does not.
		$this->collectPropertyGroups(schema: $schema, into: $perAction);

		return $this->groupsByAction(perAction: $perAction);
	}//end extractSchemaGroups()

	/**
	 * Collect the groups the schema's property-level authorization blocks name.
	 *
	 * @param object                            $schema The schema.
	 * @param array<string, array<int, string>> $into   Groups per action, added to in place.
	 *
	 * @return void
	 */
	private function collectPropertyGroups(object $schema, array &$into): void {
		foreach (($schema->getProperties() ?? []) as $propertyDefinition) {
			if (is_array($propertyDefinition) === false) {
				continue;
			}

			$auth = ($propertyDefinition['authorization'] ?? null);
			if (is_array($auth) === false) {
				continue;
			}

			$this->collectGroups(block: $auth, into: $into);
		}
	}//end collectPropertyGroups()

	/**
	 * The collected groups per action, each once, keyed as the OAS builder reads them.
	 *
	 * @param array<string, array<int, string>> $perAction Groups per action.
	 *
	 * @return array<string, array<int, string>> The create, read, update and delete groups.
	 */
	private function groupsByAction(array $perAction): array {
		return [
			'createGroups' => array_values(array_unique($perAction['create'])),
			'readGroups' => array_values(array_unique($perAction['read'])),
			'updateGroups' => array_values(array_unique($perAction['update'])),
			'deleteGroups' => array_values(array_unique($perAction['delete'])),
		];
	}//end groupsByAction()

	/**
	 * Add one authorization block's groups to the per-action lists.
	 *
	 * `manage` is deliberately not among the four: it is not a CRUD action,
	 * and a scope named for it would appear on operations it does not govern.
	 *
	 * @param array<string, mixed>              $block The authorization block.
	 * @param array<string, array<int, string>> $into  The per-action lists, added to in place.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	private function collectGroups(array $block, array &$into): void {
		foreach (array_keys($into) as $action) {
			foreach (($block[$action] ?? []) as $rule) {
				$group = $this->extractGroupFromRule(rule: $rule);
				if ($group !== null) {
					$into[$action][] = $group;
				}
			}
		}
	}//end collectGroups()

	/**
	 * Extract group name from an authorization rule
	 *
	 * Rules can be either a plain string (group name) or an object with a 'group' key.
	 *
	 * @param mixed $rule The authorization rule (string or array)
	 *
	 * @return string|null The group name, or null if not extractable
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	public function extractGroupFromRule($rule): ?string {
		// Delegated so the OAS scope map, the configuration export and group
		// provisioning all read an authorization rule the same way — a divergence
		// here would mean OR advertises one scope set and enforces another.
		return (new RbacGroupCollector())->groupFromRule(rule: $rule);
	}//end extractGroupFromRule()

	/**
	 * Get a human-readable description for an OAuth2 scope based on group name
	 *
	 * @param string $group The Nextcloud group name
	 *
	 * @return string The scope description
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	public function getScopeDescription(string $group): string {
		if ($group === 'admin') {
			return 'Full administrative access';
		}

		if ($group === 'public') {
			return 'Public (unauthenticated) access';
		}

		return 'Access for ' . $group . ' group';
	}//end getScopeDescription()

	/**
	 * Apply RBAC information to an operation
	 *
	 * Always includes `admin` since admin users have access to all endpoints.
	 * Merges in any schema-specific groups for this CRUD action and:
	 *  - appends a human-readable `**Required scopes:**` block to the operation
	 *    description (Markdown rendered by Swagger UI / Redoc);
	 *  - adds a 403 response definition pointing at the standard Error schema;
	 *  - emits a per-operation OpenAPI 3.0 `security` requirement enumerating
	 *    the groups as OAuth2 scopes alongside `basicAuth` as fallback. This
	 *    makes the OAS a machine-readable access audit (see the Scope Audit
	 *    requirement in the rbac-scopes spec) and lets generated client SDKs
	 *    request the right scope set.
	 *
	 * The `security` block is OR-semantics across alternatives in the array
	 * (per the OpenAPI 3.0 spec), so a caller can either present a Bearer token
	 * with one of the listed oauth2 scopes OR fall back to Basic auth. The
	 * registered Nextcloud OAuth2 scope vocabulary is populated globally from
	 * the union of every schema's groups in createOas().
	 *
	 * @param array $operation The operation array (passed by reference)
	 * @param string[] $groups The schema-specific groups that have access to this operation
	 *
	 * @return void
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	public function applyRbacToOperation(array &$operation, array $groups): void {
		$groups = $this->adminFirst(groups: $groups);

		$operation['description'] .= "\n\n**Required scopes:** " . $this->scopeList(groups: $groups);

		// Add 403 response.
		$operation['responses']['403'] = self::FORBIDDEN_RESPONSE;

		// Emit per-operation security requirement: oauth2 with the resolved
		// scope set, OR basicAuth fallback. Two array entries = OR semantics
		// in OpenAPI 3.0.
		$operation['security'] = [
			['oauth2' => $groups],
			['basicAuth' => []],
		];
	}//end applyRbacToOperation()

	/**
	 * The groups with admin first, each once.
	 *
	 * Admin always has access to every endpoint.
	 *
	 * @param array<int, string> $groups The schema's groups.
	 *
	 * @return array<int, string> Admin, then the schema groups, deduplicated in order.
	 */
	private function adminFirst(array $groups): array {
		if (in_array('admin', $groups, true) === false) {
			array_unshift($groups, 'admin');
		}

		return array_values(array_unique($groups));
	}//end adminFirst()

	/**
	 * The groups as a list of inline code fragments.
	 *
	 * @param array<int, string> $groups The groups.
	 *
	 * @return string The list.
	 */
	private function scopeList(array $groups): string {
		return implode(
			', ',
			array_map(
				static function (string $group): string {
					return '`' . $group . '`';
				},
				$groups
			)
		);
	}//end scopeList()

	/**
	 * Whether this caller may be told that a property exists.
	 *
	 * Asks the ONE thing that already decides property reads, through the same
	 * `AggregateVisibility` #3938 introduced for exactly this. Neither this
	 * class nor the GraphQL mapper holds a rule of its own; two answers to
	 * "may this person see this field" drift, and the wider one discloses.
	 *
	 * An administrator receives the complete description, because they already
	 * bypass property-level reads everywhere else. Making the OpenAPI document
	 * the one place they cannot see the schema would be a second answer to a
	 * question `PropertyRbacHandler` already answers.
	 *
	 * @param object $schema   The schema.
	 * @param string $property The property name.
	 *
	 * @return bool Whether it may be described.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function mayDescribe(object $schema, string $property): bool {
		if (($schema instanceof Schema) === false) {
			return true;
		}

		return $this->shapeVisibility()->maySummarise(schema: $schema, property: $property);
	}//end mayDescribe()

	/**
	 * The required list, filtered to what this document still describes.
	 *
	 * @param object               $schema    The schema.
	 * @param array<string, mixed> $described The properties this document carries.
	 *
	 * @return array<int, string> The required names.
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	public function describableRequired(object $schema, array $described): array {
		if (method_exists($schema, 'getRequired') === false) {
			return [];
		}

		$required = $schema->getRequired();
		if (is_array($required) === false) {
			return [];
		}

		$kept = [];
		foreach ($required as $name) {
			if (array_key_exists((string)$name, $described) === true) {
				$kept[] = (string)$name;
			}
		}

		return $kept;
	}//end describableRequired()

	/**
	 * The described schema with its governance extensions: classification and catalogue block, and how many
	 * properties were withheld from this reader.
	 *
	 * @param array<string, mixed> $described The described schema.
	 * @param object               $schema    The schema.
	 * @param int                  $withheld  The number of properties withheld.
	 *
	 * @return array<string, mixed> The described schema.
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	public function withGovernance(array $described, object $schema, int $withheld): array {
		return self::withWithheldCount(described: self::withCatalogue(described: $described, schema: $schema), withheld: $withheld);
	}//end withGovernance()

	/**
	 * The described schema with its classification and catalogue block, when set.
	 *
	 * The OpenAPI document does not know its reader, and it is published to
	 * anonymous readers too, so the catalogue's contact person is left out
	 * here: it is read from the schema API by a signed-in caller.
	 *
	 * @param array<string, mixed> $described The described schema.
	 * @param object               $schema    The schema.
	 *
	 * @return array<string, mixed> The described schema.
	 *
	 * @spec openspec/specs/schema-catalogue-metadata/spec.md#requirement-catalogue-metadata-travels-with-the-register
	 */
	private static function withCatalogue(array $described, object $schema): array {
		$serialised = SchemaCatalogue::withoutContact(schema: ['classification' => $schema->getClassification(), 'catalogue' => $schema->getCatalogue()]);
		if ($serialised['classification'] !== null) {
			$described['x-openregister-classification'] = $serialised['classification'];
		}

		if ($serialised['catalogue'] !== null) {
			$described['x-openregister-catalogue'] = $serialised['catalogue'];
		}

		return $described;
	}//end withCatalogue()

	/**
	 * The described schema, marked with how many properties were withheld from it, if any.
	 *
	 * @param array<string, mixed> $described The described schema.
	 * @param int                  $withheld  The number of properties withheld.
	 *
	 * @return array<string, mixed> The described schema.
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	private static function withWithheldCount(array $described, int $withheld): array {
		if ($withheld > 0) {
			// A COUNT, NEVER NAMES. Naming them here would be the leak with an
			// audit trail attached. Saying nothing would be worse in its own
			// way: an integrator reading four properties cannot tell whether
			// that is the whole schema or the part they are allowed to see, and
			// would build as though it were complete. The count says there is
			// more here and it is not yours, without saying what.
			$described['x-openregister-withheld-properties'] = $withheld;
		}

		return $described;
	}//end withWithheldCount()

	/**
	 * The shared answer to "may this person see this field".
	 *
	 * @return AggregateVisibility The answer.
	 *
	 * @spec openspec/specs/oas-generation/spec.md
	 */
	public function shapeVisibility(): AggregateVisibility {
		return new AggregateVisibility(rbac: $this->propertyRbac, logger: $this->logger);
	}//end shapeVisibility()

}//end class
