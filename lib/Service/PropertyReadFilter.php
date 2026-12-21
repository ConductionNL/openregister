<?php

/**
 * PropertyReadFilter: strips what the caller may not see from an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker;
use Psr\Log\LoggerInterface;

/**
 * Strips an object's write-only properties, the properties its lifecycle state hides and the properties the caller may not read.
 *
 * Split out of PropertyRbacHandler, which answers filterReadableProperties() with it.
 */
class PropertyReadFilter {

	/**
	 * Constructor.
	 *
	 * @param PropertyRuleCheck         $ruleCheck       Whether the caller may read a property.
	 * @param WriteOnlyPathWalker       $paths           Walks one declared write-only dot-path through a body.
	 * @param PropertyRevealRecorder    $revealRecorder  Records the reveals of audited properties.
	 * @param RevealCollector|null      $reveals         Counts the reveals an administrator bypasses, when present.
	 * @param FieldRulesSourceInterface $stateFieldRules The lifecycle state's field rules.
	 * @param LoggerInterface           $logger          Logs each stripped property.
	 */
	public function __construct(
		private readonly PropertyRuleCheck $ruleCheck,
		private readonly WriteOnlyPathWalker $paths,
		private readonly PropertyRevealRecorder $revealRecorder,
		private readonly ?RevealCollector $reveals,
		private readonly FieldRulesSourceInterface $stateFieldRules,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The object without its write-only properties and paths.
	 *
	 * @param Schema               $schema The schema declaring them.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed> The object without them.
	 */
	public function stripWriteOnlyProperties(Schema $schema, array $object): array {
		$hasProperties = $schema->hasWriteOnlyProperties();
		$paths = $schema->getWriteOnlyPaths();

		if ($hasProperties === false && empty($paths) === true) {
			return $object;
		}

		if ($hasProperties === true) {
			$object = $this->stripWriteOnlyTopLevel(schema: $schema, object: $object);
		}

		foreach ($paths as $path) {
			$object = $this->paths->strip(path: $path, object: $object);
		}

		return $this->paths->withoutFlatPathsUnder(object: $object, roots: array_merge($schema->getWriteOnlyProperties(), $paths));
	}//end stripWriteOnlyProperties()

	/**
	 * Remove the top-level `writeOnly: true` properties from outgoing object data.
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array  $object Object data to filter
	 *
	 * @return array Object data without its write-only properties
	 */
	private function stripWriteOnlyTopLevel(Schema $schema, array $object): array {
		foreach ($schema->getWriteOnlyProperties() as $propertyName) {
			if (array_key_exists($propertyName, $object) === true) {
				unset($object[$propertyName]);
				$this->logger->debug(
					message: '[PropertyRbacHandler] Stripped write-only property',
					context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $propertyName]
				);
			}
		}

		return $object;
	}//end stripWriteOnlyTopLevel()

	/**
	 * Remove the properties the object's lifecycle state hides.
	 *
	 * The state is read off the object's own data, so one call answers for
	 * whichever state it is in. A schema with no `states` block resolves to
	 * nothing and the object is returned untouched, which is why this costs
	 * a map lookup on every render rather than a rule walk.
	 *
	 * @param Schema $schema Schema containing the lifecycle annotation
	 * @param array $object Object data to filter
	 *
	 * @return array Object data with state-hidden properties removed
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function stripStateHiddenProperties(Schema $schema, array $object): array {
		$rules = $this->stateFieldRules->resolve(schema: $schema, data: $object);
		foreach ($rules->getHidden() as $property) {
			if (array_key_exists($property, $object) === false) {
				continue;
			}

			unset($object[$property]);
			$this->logger->debug(
				message: '[PropertyRbacHandler] Filtered property hidden by lifecycle state',
				context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $property, 'state' => $rules->getState()]
			);
		}

		return $object;
	}//end stripStateHiddenProperties()

	/**
	 * Drop every property with a read rule the caller does not pass.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $object The object being returned.
	 *
	 * @return array<string, mixed> The object without the unreadable properties.
	 */
	public function filterProtectedProperties(Schema $schema, array $object): array {
		// Returns associative array: propertyName => authorizationConfig.
		foreach ((new PropertyAuthorization())->all(properties: $schema->getProperties()) as $propertyName => $authorization) {
			// Only filter if the property exists in the object.
			if (array_key_exists($propertyName, $object) === true) {
				$read = new ProtectedPropertyRead(schema: $schema, property: $propertyName, authorization: $authorization, object: $object);
				$object = $this->keepIfReadable(read: $read);
			}
		}

		return $object;
	}//end filterProtectedProperties()

	/**
	 * Count, for an internal run in progress, the audited values an administrator's read passes unfiltered.
	 *
	 * The filtered path counts through recordReveal(); this covers the bypass, so
	 * an export or job run by an administrator is recorded too.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $object The object as returned.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs/row-field-level-security/spec.md
	 */
	public function countBypassedReveals(Schema $schema, array $object): void {
		if ($this->reveals?->inProcess() !== true) {
			return;
		}

		$revealed = 0;
		foreach ((new PropertyAuthorization())->all(properties: $schema->getProperties()) as $propertyName => $authorization) {
			if (array_key_exists($propertyName, $object) === true && $this->revealRecorder->isAudited(authorization: $authorization) === true) {
				$revealed++;
			}
		}

		$this->reveals->countProcessReveals(revealed: $revealed);
	}//end countBypassedReveals()

	/**
	 * Drop one property the user cannot read; record the reveal of one they can.
	 *
	 * @param ProtectedPropertyRead $read The schema, property, its authorization block and the object.
	 *
	 * @return array<string, mixed> The object, without the property when it is unreadable.
	 */
	private function keepIfReadable(ProtectedPropertyRead $read): array {
		if ($this->ruleCheck->mayRead(
			property: new SchemaProperty(schema: $read->schema, name: $read->property),
			request: new PropertyAccessRequest(object: $read->object)
		) === false) {
			return $this->withoutUnreadable(object: $read->object, property: $read->property);
		}

		// 🔴 THE REVEAL IS RECORDED HERE, WHERE THE VALUE SURVIVES THE
		// FILTER, and not where the check runs (ledger row 5.6, D-1). Those
		// are the same line today and will not always be, and only one of
		// them is the fact being recorded: a denial is already logged, and
		// what a data protection officer asks is who SAW the BSN.
		//
		// A stripped property reaches the `continue` above and writes
		// nothing, which is the spec's third scenario and the one an
		// implementation that recorded before the check would get backwards.
		$this->revealRecorder->record(read: $read);

		return $read->object;
	}//end keepIfReadable()

	/**
	 * The object without a property the caller may not read, logged at debug level.
	 *
	 * @param array<string, mixed> $object   The object being returned.
	 * @param string               $property The unreadable property.
	 *
	 * @return array<string, mixed> The object without that property.
	 */
	private function withoutUnreadable(array $object, string $property): array {
		unset($object[$property]);
		$this->logger->debug(
			message: '[PropertyRbacHandler] Filtered unreadable property',
			context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $property]
		);

		return $object;
	}//end withoutUnreadable()
}//end class
