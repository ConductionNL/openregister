<?php

/**
 * Whether a summary over a property may be shown to this caller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Service\PropertyAccessRequest;
use OCA\OpenRegister\Service\SchemaProperty;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;

/**
 * One answer, asked in more places.
 *
 * 🔴 AN AGGREGATE IS A READ OF THE COLUMN FOR EVERYBODY IT IS SHOWN TO. A facet
 * returns the distinct values with counts; a sum over a salary nobody may read
 * IS the salary total; a kanban column heading is a value. openregister#3934
 * found the first of these and this class exists so the rest ask the same
 * question.
 *
 * 🔑 IT HOLDS NO RULE OF ITS OWN, ON PURPOSE. `PropertyRbacHandler` already
 * decides whether a caller may read a property, and the render, export and OAS
 * paths consult it. The moment this class decided anything itself there would be
 * two answers to one question, they would drift, and the wider one would be the
 * one that discloses.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure and stateless.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class AggregateVisibility implements AggregateVisibilityInterface {

	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * The collaborators.
	 *
	 * @param PropertyRbacHandlerInterface|null $rbac   The one thing that decides property reads.
	 * @param LoggerInterface|null     $logger The logger.
	 * @param ExplicitRevealInterface|null $reveal The request's trusted-code state; without it only a system operation is trusted.
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 */
	public function __construct(
		private readonly ?PropertyRbacHandlerInterface $rbac = null,
		private readonly ?LoggerInterface $logger = null,
		private readonly ?ExplicitRevealInterface $reveal = null,
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;

	}//end __construct()

	/**
	 * Whether a summary over this property may be shown.
	 *
	 * 🔑 THE CHECK PASSES AN EMPTY OBJECT, WHICH IS NOT AN OVERSIGHT. An
	 * aggregate is not about one record: it asks whether this property is
	 * readable AT ALL for this caller, not whether it is readable on some
	 * particular row. So a CONDITIONAL rule, one that depends on a record's
	 * contents, does not admit the aggregate.
	 *
	 * That is a real restriction and it is the safe direction: a property
	 * readable only on rows the caller owns is not summarisable by them,
	 * because a summary spans rows they do not own.
	 *
	 * FAILS CLOSED. With no way to ask, the summary is withheld, because the
	 * alternative is showing one whose access nobody checked.
	 *
	 * @param Schema|null $schema   The schema the property belongs to.
	 * @param string      $property The property name.
	 *
	 * @return bool Whether the summary may be shown.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function maySummarise(?Schema $schema, string $property): bool {
		if ($schema === null) {
			// No schema means no property-level rule to apply. A metadata
			// aggregate (@self.created and friends) reaches here, and those are
			// governed by row access alone.
			return true;
		}

		if (self::isUngoverned(schema: $schema, property: $property) === true) {
			return true;
		}

		return $this->readRuleAdmits(property: new SchemaProperty(schema: $schema, name: $property));
	}//end maySummarise()

	/**
	 * Whether the property carries no read rule of its own, so there is nothing to ask.
	 *
	 * @param Schema $schema   The schema the property belongs to.
	 * @param string $property The property name.
	 *
	 * @return bool True when the property is not governed at property level.
	 */
	private static function isUngoverned(Schema $schema, string $property): bool {
		if ((new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === false) {
			// Nothing on this schema is governed at property level, so there is
			// no question to ask and no handler to resolve. This short-circuit
			// is what keeps every ordinary aggregate on every ordinary schema
			// exactly as fast as it was.
			return true;
		}

		// 🔑 THE QUESTION IS PER PROPERTY, NOT PER SCHEMA, AND THAT MATTERS FOR
		// THE FAIL-CLOSED PATH BELOW. One governed property makes the whole
		// schema "governed", and asking the schema-level question alone meant
		// that when the rule could not be resolved, EVERY property vanished,
		// including ones nobody ever restricted. That protects nothing and
		// removes the document.
		//
		// An ungoverned property is readable by anyone who may read the object,
		// so `canReadProperty()` already returns true for it. Answering here
		// changes nothing when the rule is available and keeps the fallback
		// proportionate when it is not.
		return ((new PropertyAuthorization())->forProperty(properties: $schema->getProperties(), propertyName: $property) === null);
	}//end isUngoverned()

	/**
	 * Ask the property read rule; with no rule to ask, or one that fails, withhold the summary.
	 *
	 * @param SchemaProperty $property The schema and the property name.
	 *
	 * @return bool Whether the summary may be shown.
	 */
	private function readRuleAdmits(SchemaProperty $property): bool {
		if ($this->rbac === null) {
			$this->warn(property: $property->name, reason: 'no property read rule available to ask');
			return false;
		}

		try {
			return $this->rbac->canReadProperty(property: $property, request: new PropertyAccessRequest(object: []));
		} catch (Throwable $e) {
			$this->warn(property: $property->name, reason: $e->getMessage());
			return false;
		}
	}//end readRuleAdmits()

	/**
	 * Whether this caller could read this property on some row.
	 *
	 * An output field cannot come and go per row, so a generated type keeps a property
	 * a conditional rule may show this caller. Fails closed, as maySummarise() does.
	 *
	 * @param Schema $schema   The schema the property belongs to.
	 * @param string $property The property name.
	 *
	 * @return bool Whether some row could show it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function mayReadOnSomeRow(Schema $schema, string $property): bool {
		if ((new PropertyAuthorization())->forProperty(properties: $schema->getProperties(), propertyName: $property) === null) {
			return true;
		}

		try {
			return $this->rbac?->couldReadProperty(schema: $schema, property: $property) === true;
		} catch (Throwable $e) {
			$this->warn(property: $property, reason: $e->getMessage());
			return false;
		}
	}//end mayReadOnSomeRow()

	/**
	 * Whether this property is explicit-reveal and the caller is not trusted
	 * code: its values leave OpenRegister only as their mask.
	 *
	 * @param Schema|null $schema   The schema the property belongs to.
	 * @param string      $property The property name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function isMaskedExplicit(?Schema $schema, string $property): bool {
		if ($schema === null) {
			return false;
		}

		$definition = ($schema->getProperties()[$property] ?? null);
		if (ExplicitRevealRules::isExplicit(definition: $definition) === false) {
			return false;
		}

		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		$trusted = ($this->reveal?->isTrusted() ?? ($this->systemScope ?? new SystemOperationContext())->isActive());

		return $trusted === false;
	}//end isMaskedExplicit()

	/**
	 * Whether the VALUES of this property may be summarised: grouped on (a
	 * bucket key is a value), taken a min or max of, or drawn as a heading.
	 *
	 * 🔴 AN EXPLICIT-REVEAL PROPERTY IS WITHHELD FOR EVERY READER, administrators
	 * included, even when its read rule admits them. Its value is shown only
	 * through the single-object reveal, which is recorded; a bucket key would be
	 * the same value with no record. `maySummarise()` stays the read-rule answer
	 * because the OpenAPI and GraphQL descriptions ask it whether the property
	 * may be NAMED, and a masked property may be named.
	 *
	 * @param Schema|null $schema   The schema the property belongs to.
	 * @param string      $property The property name.
	 *
	 * @return bool Whether its values may be summarised.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function maySummariseValues(?Schema $schema, string $property): bool {
		if ($this->isMaskedExplicit(schema: $schema, property: $property) === true) {
			$this->warn(property: $property, reason: 'the property is shown only on an explicit reveal');
			return false;
		}

		return $this->maySummarise(schema: $schema, property: $property);
	}//end maySummariseValues()

	/**
	 * Split a set of fields into the ones that may be summarised and the rest.
	 *
	 * 🔴 THE WITHHELD NAMES COME BACK, AND THAT IS THE POINT OF RETURNING A
	 * PAIR. Dropping them silently leaves the caller unable to tell "this field
	 * has no values" from "this field is not yours", and the first is a claim
	 * about the data that the system has no business making on the second's
	 * behalf.
	 *
	 * @param Schema|null       $schema The schema.
	 * @param array<int, string> $fields The field names.
	 *
	 * @return array{allowed: array<int, string>, withheld: array<int, string>} The split.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function partition(?Schema $schema, array $fields): array {
		$allowed  = [];
		$withheld = [];

		foreach ($fields as $field) {
			if ($this->maySummariseValues(schema: $schema, property: (string)$field) === true) {
				$allowed[] = (string)$field;
				continue;
			}

			$withheld[] = (string)$field;
		}

		return [
			'allowed'  => $allowed,
			'withheld' => $withheld,
		];
	}//end partition()

	/**
	 * Say why a summary was withheld, once, at warning level.
	 *
	 * @param string $property The property.
	 * @param string $reason   Why.
	 *
	 * @return void
	 */
	private function warn(string $property, string $reason): void {
		$this->logger?->warning(
			message: '[AggregateVisibility] Withholding a summary: ' . $reason,
			context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $property]
		);
	}//end warn()
}//end class
