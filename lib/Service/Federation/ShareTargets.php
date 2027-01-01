<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Resolves what a federated share points at, the way serving the share resolves it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\FederatedShareInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolverInterface;
use Throwable;

/**
 * A register or schema is resolved whoever asks; who may share it is the manage gate's call. Only the object is read as the caller.
 *
 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
 */
class ShareTargets {

	/**
	 * Constructor.
	 *
	 * @param RegisterScopedSchemaResolverInterface $resolver      Resolves the share's register, and its schema inside that register.
	 * @param ObjectOperationsInterface                $objectService Reads the share's object as the caller.
	 */
	public function __construct(
		private readonly RegisterScopedSchemaResolverInterface $resolver,
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * The schema the share serves, or null when it names no register or schema, or they do not resolve.
	 *
	 * Resolved inside the share's register, as serving does: a slug is not unique across
	 * registers, so a global lookup could judge a different schema than the token reaches.
	 *
	 * @param FederatedShareInterface $share The share.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	public function schema(FederatedShareInterface $share): ?Schema {
		$register = (string)$share->getRegister();
		$schema   = (string)$share->getSchema();
		if ($register === '' || $schema === '') {
			return null;
		}

		try {
			return $this->resolver->resolvePair(registerRef: $register, schemaRef: $schema)['schema'];
		} catch (Throwable $e) {
			return null;
		}
	}//end schema()

	/**
	 * The register the share names, or null when it names none or it does not resolve.
	 *
	 * @param FederatedShareInterface $share The share.
	 *
	 * @return Register|null The register.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	public function register(FederatedShareInterface $share): ?Register {
		$named = (string)$share->getRegister();
		if ($named === '') {
			return null;
		}

		try {
			return $this->resolver->resolveRegister(registerRef: $named);
		} catch (Throwable $e) {
			return null;
		}
	}//end register()

	/**
	 * Every schema of the register a register share names, or null when the
	 * register or one of its schemas does not resolve.
	 *
	 * @param FederatedShareInterface $share The register share.
	 *
	 * @return array<int, Schema>|null The schemas.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 */
	public function registerSchemas(FederatedShareInterface $share): array|null {
		$register = $this->register(share: $share);
		if ($register === null) {
			return null;
		}

		$schemas = [];
		foreach ($register->getSchemas() as $schemaRef) {
			$schema = $this->schemaWithin(register: $register, schemaRef: $schemaRef);
			if ($schema === null) {
				return null;
			}

			$schemas[] = $schema;
		}

		return $schemas;
	}//end registerSchemas()

	/**
	 * One schema entry of a register, resolved within that register, or null when it is no reference or does not resolve.
	 *
	 * @param Register $register  The register.
	 * @param mixed    $schemaRef The register's schema entry.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 */
	private function schemaWithin(Register $register, mixed $schemaRef): ?Schema {
		if (self::isSchemaRef(value: $schemaRef) === false) {
			return null;
		}

		try {
			return $this->resolver->resolveSchemaWithin(register: $register, schemaRef: $schemaRef);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaWithin()

	/**
	 * Whether a register's schema entry is a reference: an id or a slug.
	 *
	 * @param mixed $value The entry.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true int|string $value
	 */
	private static function isSchemaRef(mixed $value): bool {
		return is_int($value) === true || is_string($value) === true;
	}//end isSchemaRef()

	/**
	 * Whether the caller's own read reaches the one object an object-scope share names.
	 *
	 * @param FederatedShareInterface $share The share.
	 *
	 * @return bool True when the caller reads that object in the share's register and schema.
	 *
	 * @spec openspec/specs/federation-scope-enforcement/spec.md#requirement-a-share-never-grants-more-than-its-creator-holds-req-fse-005
	 */
	public function callerReadsObject(FederatedShareInterface $share): bool {
		$parts = explode('/', rtrim((string)$share->getObjectUri(), '/'));
		$id    = (string)end($parts);
		if ($id === '') {
			return false;
		}

		return $this->readsAs(share: $share, id: $id);
	}//end callerReadsObject()

	/**
	 * Whether the caller's own read finds the object, a refused or failed read counting as no.
	 *
	 * @param FederatedShareInterface $share The share naming the register and schema.
	 * @param string                  $id    The object id.
	 *
	 * @return bool True when the object is found.
	 */
	private function readsAs(FederatedShareInterface $share, string $id): bool {
		try {
			$object = $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: $share->getRegister(), schema: $share->getSchema(), render: false, audit: false),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable $e) {
			return false;
		}

		return $object !== null;
	}//end readsAs()
}//end class
