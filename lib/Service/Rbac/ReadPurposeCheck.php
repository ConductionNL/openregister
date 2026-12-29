<?php
/**
 * ReadPurposeCheck: the Kernel read purpose check over the purpose guard.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadPurposeGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;

/**
 * Hands a Kernel register and schema to the purpose guard; anything but stored ones is refused.
 */
final class ReadPurposeCheck implements ReadPurposeCheckInterface {

	/**
	 * Constructor.
	 *
	 * @param ReadPurposeGuardInterface $guard The doelbinding guard.
	 */
	public function __construct(
		private readonly ReadPurposeGuardInterface $guard,
	) {
	}//end __construct()

	/**
	 * Enforce the purpose binding of a read.
	 *
	 * @param RegisterInterface|null $register The register read.
	 * @param SchemaInterface|null   $schema   The schema read.
	 *
	 * @return string|null The accepted purpose code, or null when none was needed.
	 *
	 * @throws NotAuthorizedException When the register or schema is not a stored one.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function enforce(?RegisterInterface $register, ?SchemaInterface $schema): ?string {
		$stored = self::stored(register: $register, schema: $schema);
		if ($stored === null) {
			throw new NotAuthorizedException(message: 'Only a stored register and schema can be read for a purpose.');
		}

		return $this->guard->enforce(register: $stored[0], schema: $stored[1]);
	}//end enforce()

	/**
	 * Whether the read is allowed, without throwing.
	 *
	 * @param RegisterInterface|null $register The register read.
	 * @param SchemaInterface|null   $schema   The schema read.
	 *
	 * @return bool False for a register or schema that is not a stored one.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function allows(?RegisterInterface $register, ?SchemaInterface $schema): bool {
		$stored = self::stored(register: $register, schema: $schema);
		if ($stored === null) {
			return false;
		}

		return $this->guard->allows(register: $stored[0], schema: $stored[1]);
	}//end allows()

	/**
	 * The stored register and schema behind the given ones (null stays null); null when either is not stored.
	 *
	 * @param RegisterInterface|null $register The register.
	 * @param SchemaInterface|null   $schema   The schema.
	 *
	 * @return array{0: Register|null, 1: Schema|null}|null
	 */
	private static function stored(RegisterInterface|null $register, SchemaInterface|null $schema): array|null {
		if (self::isForeign(value: $register, class: Register::class) === true
			|| self::isForeign(value: $schema, class: Schema::class) === true
		) {
			return null;
		}

		return [$register, $schema];
	}//end stored()

	/**
	 * Whether a value is set but not the stored entity class: another implementation of the interface.
	 *
	 * @param object|null     $value The register or schema, or null.
	 * @param class-string<T> $class The stored entity class.
	 *
	 * @return boolean
	 *
	 * @template T of object
	 *
	 * @phpstan-assert-if-false T|null $value
	 */
	private static function isForeign(?object $value, string $class): bool {
		return $value !== null && $value instanceof $class === false;
	}//end isForeign()
}//end class
