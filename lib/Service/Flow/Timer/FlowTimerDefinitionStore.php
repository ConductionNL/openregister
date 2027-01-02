<?php

/**
 * Reads the seeded `working-calendar` and `escalation-ladder` objects.
 *
 * Both are DATA in the `flow-timers` register (ADR-001, ADR-031): an
 * administrator edits a ladder or adds an organisation's calendar as an
 * object, and this store reads them back by slug. When the register has not
 * been seeded yet (a fresh install between migration and repair step) the
 * shipped descriptor is read from disk for the SAME definitions, so the
 * defaults resolve identically either way. There is no third source and no
 * hard-coded fallback: an unknown slug is unknown.
 *
 * Loaded once per instance and memoised; the sweep resets it per pass.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowTimerRegisterPathInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Slug-keyed access to the seeded calendar and ladder definitions.
 */
class FlowTimerDefinitionStore {

	/**
	 * The register the definitions live in.
	 *
	 * @var string
	 */
	public const REGISTER = 'flow-timers';

	/**
	 * The two schemas.
	 */
	public const SCHEMA_CALENDAR = 'working-calendar';

	public const SCHEMA_LADDER = 'escalation-ladder';

	/**
	 * Definitions per schema, keyed by slug; null until loaded.
	 *
	 * @var array<string, array<string, array<string, mixed>>|null>
	 */
	private array $cache = [
		self::SCHEMA_CALENDAR => null,
		self::SCHEMA_LADDER => null,
	];

	/**
	 * Constructor.
	 *
	 * The object operations are looked up on first read: ObjectService's own
	 * graph reaches this store (save -> property rules -> named conditions ->
	 * relative time -> working calendars; move -> timers; facets -> week
	 * numbering -> working calendars), so taking ObjectOperationsInterface in
	 * the constructor closed a DI loop and the app could not be enabled.
	 *
	 * @param ContainerInterface $container  Supplies ObjectOperationsInterface, which reads the seeded objects.
	 * @param IAppManager        $appManager Locates the shipped descriptor.
	 * @param LoggerInterface    $logger     Diagnostics.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The object operations that read the seeded objects.
	 *
	 * @return ObjectOperationsInterface The operations.
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * Every working-calendar definition, keyed by slug.
	 *
	 * @return array<string, array<string, mixed>> The definitions.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function calendars(): array {
		return $this->definitions(schema: self::SCHEMA_CALENDAR);
	}//end calendars()

	/**
	 * Every escalation-ladder definition, keyed by slug.
	 *
	 * @return array<string, array<string, mixed>> The definitions.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-each-escalation-rung-fires-exactly-once
	 */
	public function ladders(): array {
		return $this->definitions(schema: self::SCHEMA_LADDER);
	}//end ladders()

	/**
	 * Forget the memoised definitions (called once per sweep pass).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function reset(): void {
		$this->cache = [
			self::SCHEMA_CALENDAR => null,
			self::SCHEMA_LADDER => null,
		];
	}//end reset()

	/**
	 * Load one schema's definitions: the register's objects, else the shipped descriptor.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, array<string, mixed>> Definitions keyed by slug.
	 */
	private function definitions(string $schema): array {
		if ($this->cache[$schema] !== null) {
			return $this->cache[$schema];
		}

		$loaded = $this->fromRegister(schema: $schema);
		if ($loaded === []) {
			$loaded = $this->fromDescriptor(schema: $schema);
		}

		$this->cache[$schema] = $loaded;

		return $loaded;
	}//end definitions()

	/**
	 * The seeded objects of a schema, as stored.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, array<string, mixed>> Definitions keyed by slug; empty when the register is absent.
	 */
	private function fromRegister(string $schema): array {
		try {
			$result = $this->seeded(schema: $schema);
		} catch (Throwable $failure) {
			$this->logger->debug(
				'[FlowTimerDefinitionStore] Register read failed, falling back to the shipped descriptor: ' . $failure->getMessage(),
				['schema' => $schema]
			);

			return [];
		}

		if (is_array($result) === false) {
			return [];
		}

		return self::bySlug(entities: $result);
	}//end fromRegister()

	/**
	 * Read the seeded objects of a schema from the register, without RBAC or multitenancy.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return mixed The search result: a list of entities when the register is present.
	 */
	private function seeded(string $schema): mixed {
		return $this->objects()->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: $schema),
			filters: [],
			_rbac: false,
			_multitenancy: false
		);
	}//end seeded()

	/**
	 * Key the entities' data by their slug; an entity without a slug is left out.
	 *
	 * @param array<int|string, mixed> $entities The stored objects.
	 *
	 * @return array<string, array<string, mixed>> Definitions keyed by slug.
	 */
	private static function bySlug(array $entities): array {
		$definitions = [];
		foreach ($entities as $entity) {
			$data = $entity->getObject();
			$slug = trim((string)($data['slug'] ?? ''));
			if ($slug !== '') {
				$definitions[$slug] = $data;
			}
		}

		return $definitions;
	}//end bySlug()

	/**
	 * The shipped defaults, read from the descriptor the repair step imports.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, array<string, mixed>> Definitions keyed by slug.
	 */
	private function fromDescriptor(string $schema): array {
		$data = $this->descriptor();
		if ($data === false) {
			return [];
		}

		return $this->definitionsOf(objects: ($data['components']['objects'] ?? []), schema: $schema);
	}//end fromDescriptor()

	/**
	 * The descriptor's objects of one schema, keyed by slug and without their `@self` block.
	 *
	 * @param array<mixed, array<string, mixed>>    $objects The descriptor's objects.
	 * @param string                                $schema  The schema slug to filter on.
	 *
	 * @return array<string, array<string, mixed>> Definitions keyed by slug.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-each-escalation-rung-fires-exactly-once
	 */
	private function definitionsOf(array $objects, string $schema): array {
		$definitions = [];
		foreach ($objects as $object) {
			$slug = $this->slugOf(object: $object, schema: $schema);
			if ($slug === '') {
				continue;
			}

			unset($object['@self']);
			$definitions[$slug] = $object;
		}

		return $definitions;
	}//end definitionsOf()

	/**
	 * The decoded descriptor, or false when it is absent or unreadable.
	 *
	 * @return mixed The decoded JSON (null when it is not JSON), or false.
	 */
	private function descriptor(): mixed {
		try {
			$path = $this->appManager->getAppPath('openregister') . FlowTimerRegisterPathInterface::REGISTER_PATH;
			if (is_file($path) === false) {
				$this->logger->warning('[FlowTimerDefinitionStore] Descriptor absent: ' . $path);

				return false;
			}

			return json_decode((string)file_get_contents($path), true);
		} catch (Throwable $failure) {
			$this->logger->warning('[FlowTimerDefinitionStore] Descriptor unreadable: ' . $failure->getMessage());

			return false;
		}
	}//end descriptor()

	/**
	 * The trimmed slug of a descriptor object of the asked schema, or ''.
	 *
	 * @param mixed  $object The descriptor entry.
	 * @param string $schema The schema slug.
	 *
	 * @return string The slug, '' when the entry is not a definition of that schema.
	 */
	private function slugOf(mixed $object, string $schema): string {
		if (is_array($object) === false || (string)($object['@self']['schema'] ?? '') !== $schema) {
			return '';
		}

		return trim((string)($object['slug'] ?? ''));
	}//end slugOf()
}//end class
