<?php

/**
 * ContactsInput
 *
 * What the contacts endpoints read: request parameters, a link payload and the
 * schema id of the object a link is stored against. Split out of
 * ContactsController so the controller keeps the routes and the responses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ContactDetails;
use OCP\IRequest;

/**
 * Reads the contacts endpoints' input.
 *
 * @spec openspec/specs/contacts-actions/spec.md
 */
class ContactsInput {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Whether a payload names a person to link: a user, or a contact in an address book.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return bool True when it names one.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function namesPerson(array $data): bool {
		if (empty($data['userId']) === false) {
			return true;
		}

		return (empty($data['addressbookId']) === false && empty($data['contactUri']) === false);
	}//end namesPerson()

	/**
	 * Whether a payload names a contact to create.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return bool True when it carries a name.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function namesNewContact(array $data): bool {
		return (empty($data['fullName']) === false || empty($data['displayName']) === false);
	}//end namesNewContact()

	/**
	 * A non-empty string request parameter, or null.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function optionalParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end optionalParam()

	/**
	 * Resolve the object's schema id as an int (or null).
	 *
	 * `ObjectEntity::getSchema()` returns the schema id as a string;
	 * the link table accepts a nullable int.
	 *
	 * @param ObjectEntity $object The object entity.
	 *
	 * @return int|null
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function schemaIdOf(ObjectEntity $object): ?int {
		$schema = $object->getSchema();
		if ($schema === null || $schema === '') {
			return null;
		}

		// Non-numeric schema slugs map to null here — the link row keeps
		// the register id only, and the consumer side falls back to
		// resolving the schema from the URL.
		if (is_numeric($schema) === false) {
			return null;
		}

		return (int)$schema;
	}//end schemaIdOf()

	/**
	 * The contact the request asks to match; null when it names neither an email nor a name.
	 *
	 * @return ContactDetails|null
	 *
	 * @spec openspec/specs/contacts-actions/spec.md
	 */
	public function matchContact(): ?ContactDetails {
		$email = $this->request->getParam('email', '');
		$name = $this->request->getParam('name', '');
		if (empty($email) === true && empty($name) === true) {
			return null;
		}

		return new ContactDetails(
			email: (string)$email,
			name: $this->textOrNull(value: $name),
			organization: $this->textOrNull(value: $this->request->getParam('organization', ''))
		);
	}//end matchContact()

	/**
	 * A request value as text, or null when it is empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function textOrNull(mixed $value): ?string {
		if (empty($value) === true) {
			return null;
		}

		return (string)$value;
	}//end textOrNull()
}//end class
