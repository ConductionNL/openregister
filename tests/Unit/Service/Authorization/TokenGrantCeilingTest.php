<?php

/**
 * Direct tests of TokenGrantCeiling::refusal(): a token grant may not give rights its issuer does not hold.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Authorization
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\GrantExceedsGranterException;
use OCA\OpenRegister\Service\Authorization\GrantCeiling;
use OCA\OpenRegister\Service\Authorization\GrantedRight;
use OCA\OpenRegister\Service\Authorization\TokenGrantCeiling;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Authorization\TokenGrantCeiling::class)]
#[UsesClass(\OCA\OpenRegister\Exception\GrantExceedsGranterException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Authorization\GrantedRight::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class TokenGrantCeilingTest extends TestCase {

	/**
	 * The rights each assertWithin() call was asked about: [schema slug, action].
	 *
	 * @var array<int, array<int, array{0: string, 1: string}>>
	 */
	private array $asked = [];

	/**
	 * A ceiling that refuses when the issuer is asked about `delete`.
	 *
	 * @return TokenGrantCeiling
	 */
	private function ceiling(): TokenGrantCeiling {
		$ceiling = $this->createMock(GrantCeiling::class);
		$ceiling->method('assertWithin')->willReturnCallback(
			function (IUser $granter, array $grants): void {
				$this->asked[] = array_map(static fn (GrantedRight $right): array => [(string)$right->schema->getSlug(), $right->action], $grants);
				foreach ($grants as $right) {
					if ($right->action === 'delete') {
						throw new GrantExceedsGranterException(excess: [['register' => null, 'schema' => $right->schema->getSlug(), 'action' => 'delete']]);
					}
				}
			}
		);

		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturnCallback(
			static function (int|string $id, ...$rest): Schema {
				if ($id === 'gone') {
					throw new DoesNotExistException('gone');
				}

				$schema = new Schema();
				$schema->setSlug((string)$id);
				return $schema;
			}
		);

		return new TokenGrantCeiling(ceiling: $ceiling, schemas: $schemas);
	}

	/**
	 * A grant within the issuer's rights is not refused; every schema and verb pair is checked, verbs once each.
	 *
	 * @return void
	 */
	public function testAGrantWithinTheIssuersRightsPasses(): void {
		$refusal = $this->ceiling()->refusal(
			issuer: $this->createMock(IUser::class),
			grant: ['schemas' => ['zaak', 7, 'besluit'], 'verbs' => ['read', 'update', 'read', null]]
		);

		$this->assertNull($refusal);
		$this->assertSame([[['zaak', 'read'], ['zaak', 'update'], ['besluit', 'read'], ['besluit', 'update']]], $this->asked);
	}

	/**
	 * A grant beyond the issuer's rights answers the ceiling's refusal body.
	 *
	 * @return void
	 */
	public function testAGrantBeyondTheIssuersRightsIsRefused(): void {
		$refusal = $this->ceiling()->refusal(issuer: $this->createMock(IUser::class), grant: ['schemas' => ['zaak'], 'verbs' => ['read', 'delete']]);

		$this->assertSame(
			['error' => GrantExceedsGranterException::CODE, 'excess' => [['register' => null, 'schema' => 'zaak', 'action' => 'delete']]],
			$refusal
		);
	}

	/**
	 * A schema that does not exist gives no right and is left out of the check.
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaIsLeftOut(): void {
		$this->assertNull($this->ceiling()->refusal(issuer: $this->createMock(IUser::class), grant: ['schemas' => ['gone', 'zaak'], 'verbs' => ['read']]));
		$this->assertSame([[['zaak', 'read']]], $this->asked);
	}

	/**
	 * A grant naming no schema or no verb gives nothing and is not checked.
	 *
	 * @return void
	 */
	public function testAnEmptyGrantIsNotChecked(): void {
		$ceiling = $this->ceiling();

		$this->assertNull($ceiling->refusal(issuer: null, grant: []));
		$this->assertNull($ceiling->refusal(issuer: null, grant: ['schemas' => ['zaak'], 'verbs' => []]));
		$this->assertNull($ceiling->refusal(issuer: null, grant: ['schemas' => [1, 2], 'verbs' => ['read']]));
		$this->assertSame([], $this->asked);
	}

	/**
	 * Without an issuer, or without a ceiling to check against, every verb is refused: the check fails closed.
	 *
	 * @return void
	 */
	public function testWithoutIssuerOrCeilingEveryVerbIsRefused(): void {
		$excess = [
			['register' => null, 'schema' => null, 'action' => 'read'],
			['register' => null, 'schema' => null, 'action' => 'update'],
		];
		$grant = ['schemas' => ['zaak'], 'verbs' => ['read', 'update', 'read']];

		$this->assertSame(['error' => GrantExceedsGranterException::CODE, 'excess' => $excess], $this->ceiling()->refusal(issuer: null, grant: $grant));
		$this->assertSame(['error' => GrantExceedsGranterException::CODE, 'excess' => $excess], (new TokenGrantCeiling())->refusal(issuer: $this->createMock(IUser::class), grant: $grant));
		$this->assertSame(
			['error' => GrantExceedsGranterException::CODE, 'excess' => $excess],
			(new TokenGrantCeiling(ceiling: $this->createMock(GrantCeiling::class)))->refusal(issuer: $this->createMock(IUser::class), grant: $grant)
		);
	}
}
