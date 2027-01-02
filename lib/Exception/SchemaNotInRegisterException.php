<?php

/**
 * OpenRegister SchemaNotInRegisterException
 *
 * This file contains the exception thrown when a schema slug does not resolve
 * within the register the caller named.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Exception;

use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Thrown when a schema slug does not resolve inside the register that was named.
 *
 * Extends {@see DoesNotExistException} so Nextcloud's dispatcher keeps mapping it
 * to a 404 — no controller or API contract changes. The distinct type exists so a
 * caller (and a test) can tell "this register does not carry that slug" apart from
 * "no such register" and from "no such schema anywhere".
 *
 * The message deliberately carries the candidate count and the repair command.
 * Measured on the development instance 2026-08-16: register `document` (id 6) had
 * an empty `schemas` list while nine `docudesk`-owned schemas shared the slug
 * `anonymizationLink`. A bare "schema not found" reads as "your slug is wrong",
 * which is the one conclusion that is certainly false when nine copies exist. The
 * count is what turns a dead end into a diagnosis.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
 */
class SchemaNotInRegisterException extends DoesNotExistException {

	/**
	 * Same-slug schemas elsewhere and the register's schema count.
	 *
	 * @var SchemaSlugCounts
	 */
	private readonly SchemaSlugCounts $counts;

	/**
	 * Constructor.
	 *
	 * `$counts->registerSchemaCount` is a COUNT and not a "list is empty" boolean on
	 * purpose. A flag argument only tells the message which sentence to print;
	 * the number also tells the operator how far off the register is — "carries
	 * no schemas at all" and "carries 14 schemas, none of them this slug" are
	 * different diagnoses with different repairs, and the second is not
	 * expressible with a boolean.
	 *
	 * @param string      $schemaSlug          The slug that did not resolve.
	 * @param int|null    $registerId          The named register's id, when known.
	 * @param string|null $registerSlug        The named register's slug, when known.
	 * @param SchemaSlugCounts|null $counts   Same-slug schemas elsewhere and the register's schema count; none when omitted.
	 *
	 * @return void
	 *
	 * NOTE. `development` carried a `@SuppressWarnings(PHPMD.BooleanArgumentFlag)`
	 * here (#2533), arguing the flag was needed to pick between two
	 * operator-facing sentences. It is removed rather than kept, because the
	 * third option its reasoning did not consider is strictly better than both
	 * alternatives it rejected: the caller already knows the COUNT, and passing
	 * the count satisfies the rule instead of silencing it while making the
	 * message more useful.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function __construct(
		private readonly string $schemaSlug,
		private readonly ?int $registerId=null,
		private readonly ?string $registerSlug=null,
		?SchemaSlugCounts $counts=null,
	) {
		$this->counts = ($counts ?? new SchemaSlugCounts());
		parent::__construct(msg: $this->composeMessage());
	}//end __construct()

	/**
	 * Build the operator-facing message.
	 *
	 * Every branch names the repair command. A register whose schemas list is empty
	 * gets a different sentence from one that simply lacks this slug, because the
	 * two have different remedies and conflating them is what hid the defect.
	 *
	 * @return string The composed message.
	 */
	private function composeMessage(): string {
		$register = $this->describeRegister();

		if ($this->counts->registerSchemaCount === 0) {
			return $this->emptyRegisterMessage(register: $register);
		}

		return $this->missingSlugMessage(register: $register);
	}//end composeMessage()

	/**
	 * The register as the message names it: by slug and id when the id is known.
	 *
	 * @return string The register description.
	 */
	private function describeRegister(): string {
		if ($this->registerId === null) {
			return 'the named register';
		}

		return sprintf(
			'register "%s" (id %d)',
			($this->registerSlug ?? '?'),
			$this->registerId
		);
	}//end describeRegister()

	/**
	 * The message for a register whose schemas list is empty.
	 *
	 * @param string $register The register description.
	 *
	 * @return string The message.
	 */
	private function emptyRegisterMessage(string $register): string {
		return sprintf(
			'Schema slug "%s" cannot resolve because %s carries no schemas at all. '
			. '%d schema(s) elsewhere on this instance carry this slug, and resolving to one of '
			. 'them would bind data to a register its owner did not choose. '
			. 'Run `occ openregister:registers:relink-schemas` to inspect and repair the linkage.',
			$this->schemaSlug,
			$register,
			$this->counts->candidatesElsewhere
		);
	}//end emptyRegisterMessage()

	/**
	 * The message for a register that carries schemas, but not this slug.
	 *
	 * @param string $register The register description.
	 *
	 * @return string The message.
	 */
	private function missingSlugMessage(string $register): string {
		return sprintf(
			'Schema slug "%s" is not carried by %s, which carries %d schema(s). %d schema(s) elsewhere '
			. 'on this instance carry this slug; none of them is served here, because naming a register '
			. 'makes it a boundary. If the linkage was lost, run '
			. '`occ openregister:registers:relink-schemas` to inspect and repair it.',
			$this->schemaSlug,
			$register,
			$this->counts->registerSchemaCount,
			$this->counts->candidatesElsewhere
		);
	}//end missingSlugMessage()

	/**
	 * Get the named register's id.
	 *
	 * @return int|null The register id, or null when it was not known.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function getRegisterId(): ?int {
		return $this->registerId;
	}//end getRegisterId()

	/**
	 * Get the named register's slug.
	 *
	 * @return string|null The register slug, or null when it was not known.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function getRegisterSlug(): ?string {
		return $this->registerSlug;
	}//end getRegisterSlug()

	/**
	 * Get the schema slug that failed to resolve.
	 *
	 * @return string The schema slug.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function getSchemaSlug(): string {
		return $this->schemaSlug;
	}//end getSchemaSlug()

	/**
	 * Get the count of same-slug schemas outside the register.
	 *
	 * @return int The candidate count.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function getCandidatesElsewhere(): int {
		return $this->counts->candidatesElsewhere;
	}//end getCandidatesElsewhere()

	/**
	 * Get how many schemas the named register carries.
	 *
	 * Zero means the register's linkage list is empty — the shape
	 * `occ openregister:registers:relink-schemas` exists to repair.
	 *
	 * @return int The register's schema count.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	public function getRegisterSchemaCount(): int {
		return $this->counts->registerSchemaCount;
	}//end getRegisterSchemaCount()
}//end class
