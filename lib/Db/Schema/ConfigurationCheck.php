<?php

/**
 * ConfigurationCheck: validates the configuration a schema write carries.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

use Exception;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ObjectSourceQueryRefusedException;
use OCA\OpenRegister\Kernel\Contracts\Core\CalendarDateDeclarationCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ShaclShapesBodyCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaConfigurationCheckInterface;

/**
 * Settles a schema's unchecked configuration through the configuration validator.
 *
 * The schema entity (Kernel) only stores what `setConfiguration()` and `hydrate()`
 * are given; the validation is Core's work and runs here, in the write path
 * (SchemaMapper), against the properties the write leaves. The outcomes are the
 * ones the entity's setter and `hydrate()` gave when they validated themselves:
 *
 * - the kept keys are stored, null when none is kept, and the dropped annotation
 *   keys are recorded for SchemaMapper's warning, also when the check refuses;
 * - a refused object-source query is thrown, and the configuration from before
 *   the write stays;
 * - any other refusal of a directly set configuration is thrown, and the earlier
 *   configuration stays; a refusal of a hydrated one makes the configuration null.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
final class ConfigurationCheck implements SchemaConfigurationCheckInterface {

	/**
	 * Constructor.
	 *
	 * @param CalendarDateDeclarationCheckInterface|null $calendarDates The check of a calendar-provider block's declared
	 *                                                                  dates, contributed by Processes (bound in its
	 *                                                                  registrar); null checks only the block's
	 *                                                                  required fields.
	 * @param ShaclShapesBodyCheckInterface|null         $shapesBodies  The check that a shacl slice body parses (the
	 *                                                                  schema import's RDF parser); null checks the
	 *                                                                  slices' shape only.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function __construct(
		private readonly ?CalendarDateDeclarationCheckInterface $calendarDates = null,
		private readonly ?ShaclShapesBodyCheckInterface $shapesBodies = null
	) {
	}//end __construct()

	/**
	 * The configuration a schema write would store: the kept keys, null when none is kept.
	 *
	 * @param array<string, mixed>      $configuration The configuration as declared.
	 * @param array<string, mixed>|null $properties    The schema's properties.
	 *
	 * @throws Exception When the write would refuse the configuration.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	#[\Override]
	public function checked(array $configuration, ?array $properties): ?array {
		if ($configuration === []) {
			return null;
		}

		$validator = new ConfigurationValidator(properties: $properties, checks: $this->checks());
		$validated = $validator->validate(configuration: $configuration);

		return self::nullWhenEmpty(validated: $validated);
	}//end checked()

	/**
	 * Validate the schema's unchecked configuration, if it has one.
	 *
	 * @param Schema $schema The schema about to be written.
	 *
	 * @throws ObjectSourceQueryRefusedException When the object source's query is not a single read.
	 * @throws Exception When a directly set configuration is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function settle(Schema $schema): void {
		$this->settleConfiguration(schema: $schema);
		$this->settleAuthorization(schema: $schema);
	}//end settle()

	/**
	 * Validate a hydrated authorization block against the actions the settled configuration declares.
	 *
	 * @param Schema $schema The schema about to be written.
	 *
	 * @throws \InvalidArgumentException When the block cannot hold.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	private function settleAuthorization(Schema $schema): void {
		if ($schema->getAuthorizationCheck()->isPending() === false) {
			return;
		}

		(new AuthorizationRulesValidator(declaredActions: (new DeclaredActions())->names(configuration: $schema->getConfiguration())))->validate(
			authorization: $schema->getAuthorization(),
			properties: $schema->getProperties()
		);
		$schema->getAuthorizationCheck()->accept();
	}//end settleAuthorization()

	/**
	 * Validate the schema's unchecked configuration, if it has one.
	 *
	 * @param Schema $schema The schema about to be written.
	 *
	 * @throws ObjectSourceQueryRefusedException When the object source's query is not a single read.
	 * @throws Exception When a directly set configuration is refused.
	 *
	 * @return void
	 */
	private function settleConfiguration(Schema $schema): void {
		$unchecked = $schema->uncheckedConfiguration();
		if ($unchecked === null) {
			return;
		}

		if ($unchecked['configuration'] === null) {
			$schema->acceptCheckedConfiguration(configuration: null, droppedKeys: []);
			return;
		}

		$this->settleValidated(schema: $schema, unchecked: $unchecked);
	}//end settleConfiguration()

	/**
	 * Validate the unchecked configuration and hand the outcome to the schema.
	 *
	 * @param Schema               $schema    The schema about to be written.
	 * @param array<string, mixed> $unchecked The schema's unchecked configuration, its previous value and its check mode.
	 *
	 * @throws ObjectSourceQueryRefusedException When the object source's query is not a single read.
	 * @throws Exception When a directly set configuration is refused.
	 *
	 * @return void
	 */
	private function settleValidated(Schema $schema, array $unchecked): void {
		$validator = new ConfigurationValidator(
			properties: $schema->getProperties(),
			checks: $this->checks()
		);
		try {
			$validated = $validator->validate(configuration: $unchecked['configuration']);
		} catch (ObjectSourceQueryRefusedException|Exception $refusal) {
			$this->settleRefusal(schema: $schema, unchecked: $unchecked, refusal: ['validator' => $validator, 'error' => $refusal]);
			return;
		}

		$schema->acceptCheckedConfiguration(configuration: self::nullWhenEmpty(validated: $validated), droppedKeys: $validator->droppedKeys());
	}//end settleValidated()

	/**
	 * Settle a refused configuration: dropped when the check is lenient, else restored and rethrown.
	 *
	 * @param Schema               $schema    The schema about to be written.
	 * @param array<string, mixed> $unchecked The schema's unchecked configuration, its previous value and its check mode.
	 * @param array<string, mixed> $refusal   The `validator` that refused and the `error` it threw.
	 *
	 * @throws ObjectSourceQueryRefusedException When the object source's query is not a single read.
	 * @throws Exception When a directly set configuration is refused.
	 *
	 * @return void
	 */
	private function settleRefusal(Schema $schema, array $unchecked, array $refusal): void {
		$error   = $refusal['error'];
		$dropped = $refusal['validator']->droppedKeys();
		// A refused shacl block is thrown on a hydrated configuration too: nulled, the schema would
		// lose its whole configuration and its shapes with a 200 (shacl-validation design 3.3).
		$thrown = ($error instanceof ObjectSourceQueryRefusedException) || ($error instanceof ShaclConfigurationException);
		if ($thrown === false && $unchecked['check'] === Schema::CONFIGURATION_CHECK_LENIENT) {
			$schema->acceptCheckedConfiguration(configuration: null, droppedKeys: $dropped);
			return;
		}

		$schema->acceptCheckedConfiguration(configuration: $unchecked['before'], droppedKeys: $dropped);
		throw $error;
	}//end settleRefusal()

	/**
	 * A validated configuration, null when nothing in it was kept.
	 *
	 * @param array<string, mixed> $validated The kept keys.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function nullWhenEmpty(array $validated): ?array {
		if ($validated === []) {
			return null;
		}

		return $validated;
	}//end nullWhenEmpty()

	/**
	 * The calendar date and shacl slice body checks this check was given, as one bundle.
	 *
	 * @return DeclarationChecks The checks.
	 */
	private function checks(): DeclarationChecks {
		return new DeclarationChecks(calendarDates: $this->calendarDates, shapesBodies: $this->shapesBodies);
	}//end checks()
}//end class
