<?php

/**
 * AuthorizationBlockCheckDirectTest
 *
 * AuthorizationBlockCheck called directly: a schema's own declared actions
 * (x-openregister-action) are exempt from the permission catalogue, in the
 * grants and inside deny, while the deny-against-grants check still sees the
 * whole block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\SchemaMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck;
use OCA\OpenRegister\Exception\AuthorizationBlockException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The schema-save authorization check, without the mapper around it.
 */
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\AuthorizationBlockCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\DeclaredActions::class)]
#[UsesClass(\OCA\OpenRegister\Event\PermissionsDeclaringEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuthorizationEdit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\GrantDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\MetadataConditionFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\PermissionCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RbacChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RecordMetadataConditions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RuleColumns::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\SchemaSave::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\StoredRuleBlocks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\UnknownRuleKeyFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyCollision::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEntryMatcher::class)]
class AuthorizationBlockCheckDirectTest extends TestCase {

	/**
	 * A declared action: name and description present.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const DECLARED = [
		'escalate' => ['name' => 'Escalate', 'description' => 'Hand the case to a team lead.'],
	];

	/**
	 * The check over a database and a dispatcher that declare nothing.
	 *
	 * @return AuthorizationBlockCheck The check.
	 */
	private function check(): AuthorizationBlockCheck {
		return new AuthorizationBlockCheck(
			db: $this->createMock(IDBConnection::class),
			eventDispatcher: $this->createMock(IEventDispatcher::class)
		);
	}//end check()

	/**
	 * A schema with a slug, title, authorization block and configuration.
	 *
	 * @param array      $authorization The block as written.
	 * @param array|null $configuration The schema configuration.
	 * @param string|null $slug         The slug.
	 *
	 * @return Schema The schema.
	 */
	private function schema(array $authorization, ?array $configuration=null, ?string $slug='meldingen'): Schema {
		$schema = new Schema();
		$schema->setTitle('Meldingen titel');
		$schema->setSlug($slug);
		$schema->setAuthorization($authorization);
		$schema->setConfiguration($configuration ?? []);

		return $schema;
	}//end schema()

	/**
	 * The message a refused save carries, or null when the save passes.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null The message.
	 */
	private function refusal(Schema $schema): ?string {
		try {
			$this->check()->check(schema: $schema);
		} catch (AuthorizationBlockException $exception) {
			return $exception->getMessage();
		}

		return null;
	}//end refusal()

	/**
	 * No block and a block of canonical verbs both pass.
	 *
	 * @return void
	 */
	public function testAnEmptyOrCanonicalBlockPasses(): void {
		$this->assertNull($this->refusal($this->schema(authorization: [])));
		$this->assertNull($this->refusal($this->schema(authorization: ['read' => ['public'], 'update' => ['editors']])));
	}//end testAnEmptyOrCanonicalBlockPasses()

	/**
	 * A verb nobody declares is refused, and the message names the schema by its slug.
	 *
	 * @return void
	 */
	public function testAnUndeclaredVerbIsRefusedNamingTheSchemaSlug(): void {
		$message = $this->refusal($this->schema(authorization: ['escalate' => ['leads']]));

		$this->assertNotNull($message);
		$this->assertStringContainsString('The schema "meldingen"', $message);
		$this->assertStringContainsString('"escalate"', $message);
	}//end testAnUndeclaredVerbIsRefusedNamingTheSchemaSlug()

	/**
	 * Without a slug the message falls back to the title.
	 *
	 * @return void
	 */
	public function testWithoutASlugTheMessageNamesTheTitle(): void {
		$message = $this->refusal($this->schema(authorization: ['escalate' => ['leads']], slug: null));

		$this->assertNotNull($message);
		$this->assertStringContainsString('The schema "Meldingen titel"', $message);
	}//end testWithoutASlugTheMessageNamesTheTitle()

	/**
	 * The same verb passes once the schema declares it as an action.
	 *
	 * @return void
	 */
	public function testAVerbTheSchemaDeclaresAsAnActionPasses(): void {
		$schema = $this->schema(
			authorization: ['escalate' => ['leads'], 'read' => ['public']],
			configuration: ['x-openregister-action' => self::DECLARED]
		);

		$this->assertNull($this->refusal($schema));
	}//end testAVerbTheSchemaDeclaresAsAnActionPasses()

	/**
	 * A declared action inside deny is exempt too; an undeclared one in deny is not.
	 *
	 * @return void
	 */
	public function testDenyIsCheckedWithTheDeclaredActionsTakenOut(): void {
		$configuration = ['x-openregister-action' => self::DECLARED];

		$this->assertNull(
			$this->refusal($this->schema(authorization: ['deny' => ['escalate' => ['interns']]], configuration: $configuration))
		);

		$message = $this->refusal(
			$this->schema(authorization: ['deny' => ['escalate' => ['interns'], 'reopen' => ['interns']]], configuration: $configuration)
		);
		$this->assertNotNull($message);
		$this->assertStringContainsString('"reopen"', $message);
		$this->assertStringNotContainsString('"escalate"', $message);
	}//end testDenyIsCheckedWithTheDeclaredActionsTakenOut()

	/**
	 * An entry without a description is no declaration, so the verb stays refused.
	 *
	 * @return void
	 */
	public function testAnIncompleteDeclarationDoesNotExemptTheVerb(): void {
		$schema = $this->schema(
			authorization: ['escalate' => ['leads']],
			configuration: ['x-openregister-action' => ['escalate' => ['name' => 'Escalate']]]
		);

		$this->assertNotNull($this->refusal($schema));
	}//end testAnIncompleteDeclarationDoesNotExemptTheVerb()

	/**
	 * Granting and denying a declared action to the same group is still refused:
	 * the deny check sees the whole block, declared actions included.
	 *
	 * @return void
	 */
	public function testAGrantAndDenyCollisionOnADeclaredActionIsRefused(): void {
		$schema = $this->schema(
			authorization: ['escalate' => ['leads'], 'deny' => ['escalate' => ['leads']]],
			configuration: ['x-openregister-action' => self::DECLARED]
		);

		$message = $this->refusal($schema);

		$this->assertNotNull($message);
		$this->assertStringContainsString('leads', $message);
	}//end testAGrantAndDenyCollisionOnADeclaredActionIsRefused()
}//end class
