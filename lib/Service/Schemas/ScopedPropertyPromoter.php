<?php

/**
 * Promote a scoped property to an ordinary schema property, and the record it leaves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use DateTimeImmutable;
use OCA\OpenRegister\Db\Schema;
use OCP\IUserSession;

/**
 * Promotion of a scoped property, split from {@see ScopedPropertyGovernance}.
 *
 * Governance decides who may add a scoped property and how many; promotion is
 * the way out of governance, and has its own refusals and its own audit record.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class ScopedPropertyPromoter {

	/**
	 * The refusal for promoting an unscoped property: property.
	 */
	private const MSG_NOT_SCOPED = '\'%s\' is not a scoped property, so there is nothing to promote it from. '
		. 'Promoting it anyway would report an act that did not happen.';

	/**
	 * The collaborators.
	 *
	 * @param IUserSession $userSession The caller, named in the record.
	 */
	public function __construct(
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Promote a scoped property to an ordinary schema property.
	 *
	 * 🔴 PROMOTION DROPS THE SCOPE AND TOUCHES NOTHING ELSE, WHICH IS WHAT
	 * KEEPS THE VALUES. The values live on the objects, keyed by the property
	 * NAME; they are not copied here and must not be. Renaming the property, or
	 * rebuilding it from a template, would leave forty objects holding a key
	 * nothing reads any more, and the loss would be silent because the objects
	 * would still save.
	 *
	 * So the only change is that the property stops being governed. It returns
	 * the new properties rather than mutating the schema, so the caller decides
	 * when the change is saved and can put the audit entry on the same act.
	 *
	 * @param Schema $schema   The schema.
	 * @param string $property The property to promote.
	 *
	 * @return array<string, mixed> The schema's properties, with that one promoted.
	 *
	 * @throws ScopedPropertyException When the property is not scoped.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function promote(Schema $schema, string $property): array {
		$properties = $schema->getProperties();
		$config     = ($properties[$property] ?? null);

		if (is_array($config) === false) {
			throw new ScopedPropertyException(sprintf('There is no property \'%s\' to promote.', $property));
		}

		$scope = ScopedPropertyDeclaration::declaredScope(property: $config);
		if ($scope === null || $scope === '') {
			throw new ScopedPropertyException(sprintf(self::MSG_NOT_SCOPED, $property));
		}

		unset($config[ScopedPropertyDeclaration::ANNOTATION]);
		$properties[$property] = $config;

		return $properties;
	}//end promote()

	/**
	 * The audit entry a promotion leaves.
	 *
	 * Separate from {@see promote()} so the caller cannot perform the act
	 * without having the record in hand, and so a test can assert the record
	 * without saving a schema.
	 *
	 * @param ScopedPropertyPromotion $promotion The schema, the promoted property and the scope it left.
	 * @param DateTimeImmutable       $stampedAt When.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function promotionRecord(ScopedPropertyPromotion $promotion, DateTimeImmutable $stampedAt): array {
		return [
			'action'    => 'scoped_property_promoted',
			'schema'    => $promotion->schema->getId(),
			'property'  => $promotion->field->property,
			'fromScope' => $promotion->field->scope,
			// The actor is named rather than left to the log's own context,
			// because "who promoted this" is the question anyone reading the
			// trail later is actually asking.
			'actor'     => $this->userSession->getUser()?->getUID(),
			'at'        => $stampedAt->format('c'),
		];
	}//end promotionRecord()
}//end class
