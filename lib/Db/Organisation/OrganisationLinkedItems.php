<?php

/**
 * OpenRegister OrganisationLinkedItems
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Organisation;

/**
 * The linked Nextcloud app data of an organisation: mail, contacts, notes, todos,
 * calendar, talk and deck.
 *
 * Organisation uses this trait, so Nextcloud's Entity sees these as the entity's own
 * properties and their getters and setters work as before.
 *
 * @spec exclude organisation plumbing moved out of the entity, not a capability of its own
 */
trait OrganisationLinkedItems {

	/**
	 * Linked mail app data.
	 *
	 * @var array|null
	 */
	protected ?array $mail = null;

	/**
	 * Linked contacts app data.
	 *
	 * @var array|null
	 */
	protected ?array $contacts = null;

	/**
	 * Linked notes app data.
	 *
	 * @var array|null
	 */
	protected ?array $notes = null;

	/**
	 * Linked todos app data.
	 *
	 * @var array|null
	 */
	protected ?array $todos = null;

	/**
	 * Linked calendar app data.
	 *
	 * @var array|null
	 */
	protected ?array $calendar = null;

	/**
	 * Linked talk app data.
	 *
	 * @var array|null
	 */
	protected ?array $talk = null;

	/**
	 * Linked deck app data.
	 *
	 * @var array|null
	 */
	protected ?array $deck = null;
}//end trait
