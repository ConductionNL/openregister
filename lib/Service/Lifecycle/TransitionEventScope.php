<?php

/**
 * OpenRegister TransitionEventScope
 *
 * The register and schema a transitioned event advertises.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The register and schema a transitioned event advertises: ids, or slugs on an opted-in instance.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class TransitionEventScope {
	/**
	 * App-config key opting an instance into the documented slug contract (see of()).
	 *
	 * @var string
	 */
	public const SLUG_CONTRACT_FLAG = 'transition_event_slug_contract';

	/**
	 * The flag's value when an instance never set it: the documented contract (Ruben, 8 Dec 2026, #4075).
	 *
	 * An instance opts out with `no`; {@see \OCA\OpenRegister\Repair\AdoptTransitionEventSlugContract}
	 * writes the value down on upgrade so the choice is visible.
	 *
	 * @var string
	 */
	public const SLUG_CONTRACT_DEFAULT = 'yes';

	/**
	 * Constructor.
	 *
	 * @param RegisterMapperInterface $registerMapper Resolves the register's slug.
	 * @param SchemaMapperInterface   $schemaMapper   Resolves the schema's slug.
	 * @param IAppConfig              $appConfig      The slug-contract opt-in.
	 * @param LoggerInterface         $logger         Notes a slug that did not resolve.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The register/schema pair to advertise on the event.
	 *
	 * The event documents both as SLUGS, but the engine has always passed the
	 * numeric ids, and honouring the slug contract wakes listeners that never
	 * ran. Since 8 Dec 2026 (#4075) the slug contract is the default and an
	 * instance opts out with `no`; see `docs/transition-event-slug-contract.md`. A slug that does not resolve
	 * falls back to the id: a move must not fail because a lookup missed.
	 *
	 * @param ObjectEntity $object The moved object.
	 *
	 * @return RegisterSchemaRef
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function of(ObjectEntity $object): RegisterSchemaRef {
		$registerRef = (string)$object->getRegister();
		$schemaRef = (string)$object->getSchema();

		if ($this->appConfig->getValueString('openregister', self::SLUG_CONTRACT_FLAG, self::SLUG_CONTRACT_DEFAULT) !== 'yes') {
			return new RegisterSchemaRef(register: $registerRef, schema: $schemaRef);
		}

		return new RegisterSchemaRef(
			register: $this->slugOrId(kind: 'Register', ref: $registerRef),
			schema: $this->slugOrId(kind: 'Schema', ref: $schemaRef)
		);
	}//end of()

	/**
	 * A register's or schema's slug, or the id it was given when the slug does not resolve.
	 *
	 * @param string $kind 'Register' or 'Schema': which mapper reads the slug, and the debug line's key.
	 * @param string $ref  The id.
	 *
	 * @return string The slug, or the id.
	 */
	private function slugOrId(string $kind, string $ref): string {
		try {
			$slug = $this->slugOf(kind: $kind, ref: $ref);
		} catch (Throwable $e) {
			$this->logUnresolved(kind: $kind, unresolved: ['ref' => $ref, 'reason' => $e->getMessage()]);
			return $ref;
		}

		if ($slug !== null && $slug !== '') {
			return $slug;
		}

		return $ref;
	}//end slugOrId()

	/**
	 * Say, at debug level, that a slug did not resolve and the id is kept.
	 *
	 * @param string                              $kind       'Register' or 'Schema'.
	 * @param array{ref: string, reason: string} $unresolved The id, and the lookup's failure message.
	 *
	 * @return void
	 */
	private function logUnresolved(string $kind, array $unresolved): void {
		$this->logger->debug(
			message: sprintf('[TransitionEngine] %s slug not resolved, keeping the id', $kind),
			context: [strtolower($kind) => $unresolved['ref'], 'exception' => $unresolved['reason']]
		);
	}//end logUnresolved()

	/**
	 * The slug of the register or schema with this id, read without multitenancy for a schema.
	 *
	 * @param string $kind 'Register' or 'Schema'.
	 * @param string $ref  The id.
	 *
	 * @return string|null The slug; null or empty when it has none.
	 *
	 * @throws Throwable When the lookup fails.
	 */
	private function slugOf(string $kind, string $ref): ?string {
		if ($kind === 'Register') {
			return $this->registerMapper->find($ref)->getSlug();
		}

		return $this->schemaMapper->find($ref, _multitenancy: false)->getSlug();
	}//end slugOf()
}//end class
