<?php

/**
 * The register and schema an object-read step reads from.
 *
 * Split out of ObjectReadNode, whose class complexity sat over the configured
 * threshold. Behaviour and messages are unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use Throwable;
use UnexpectedValueException;

/**
 * Resolves an object-read step's configured register and schema.
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
class ObjectReadTarget {

	/**
	 * Constructor.
	 *
	 * @param ObjectNodeSources    $sources      The register and schema mappers.
	 * @param FlowNodePresentation $presentation Translations.
	 */
	public function __construct(
		private readonly ObjectNodeSources $sources,
		private readonly FlowNodePresentation $presentation,
	) {
	}//end __construct()

	/**
	 * Resolve the configured register from a slug, uuid or id.
	 *
	 * @param array $config The step configuration.
	 *
	 * @return Register The resolved register.
	 *
	 * @throws UnexpectedValueException When it does not resolve.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function register(array $config): Register {
		$identifier = trim((string)($config['register'] ?? ''));

		try {
			return $this->sources->registers->find(id: $identifier, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			throw new UnexpectedValueException(
				$this->presentation->l10n->t('The register "%s" could not be resolved.', [$identifier]),
				0,
				$e
			);
		}

	}//end register()

	/**
	 * Resolve the configured schema, preferring the register's own schemas.
	 *
	 * A bare slug is only unique WITHIN a register. Resolving it globally lets
	 * a generic slug (`order`, `task`, `lock`) land on another app's schema
	 * that happens to share it — the same reasoning as `ObjectWriteNode`.
	 *
	 * @param array $config The step configuration.
	 * @param Register $register The already-resolved register.
	 *
	 * @return Schema The resolved schema.
	 *
	 * @throws UnexpectedValueException When it does not resolve.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function schema(array $config, Register $register): Schema {
		$identifier = trim((string)($config['schema'] ?? ''));

		// Refusing beats resolving globally on the READ side too, and for a reason
		// that is easy to miss: a global match here does not usually return foreign
		// data, it returns NOTHING — the wrongly-resolved schema has no table under
		// this register. An empty result set is indistinguishable from "this
		// register holds no objects", so the flow would report success over a
		// silently unreachable dataset.
		if (is_numeric($identifier) === false) {
			return $this->schemaInRegister(identifier: $identifier, register: $register);
		}

		return $this->schemaById(identifier: $identifier);

	}//end schema()

	/**
	 * Resolve a schema slug among the register's own schemas only.
	 *
	 * @param string   $identifier The schema slug.
	 * @param Register $register   The resolved register.
	 *
	 * @return Schema
	 *
	 * @throws SchemaNotInRegisterException When the register holds no schema with that slug.
	 */
	private function schemaInRegister(string $identifier, Register $register): Schema {
		$registerSchemaIds = (array)($register->getSchemas());
		$scoped            = $this->sources->schemas->findBySlugInIds(slug: $identifier, schemaIds: $registerSchemaIds);
		if ($scoped !== null) {
			return $scoped;
		}

		throw new SchemaNotInRegisterException(
			schemaSlug: $identifier,
			registerId: $register->getId(),
			registerSlug: $register->getSlug(),
			candidatesElsewhere: $this->sources->schemas->countBySlug(slug: $identifier),
			registerSchemaCount: count($registerSchemaIds)
		);
	}//end schemaInRegister()

	/**
	 * Resolve a schema by its numeric id.
	 *
	 * @param string $identifier The schema id.
	 *
	 * @return Schema
	 *
	 * @throws UnexpectedValueException When it does not resolve.
	 */
	private function schemaById(string $identifier): Schema {
		try {
			return $this->sources->schemas->find(id: $identifier, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			throw new UnexpectedValueException(
				$this->presentation->l10n->t('The schema "%s" could not be resolved.', [$identifier]),
				0,
				$e
			);
		}

	}//end schemaById()
}//end class
