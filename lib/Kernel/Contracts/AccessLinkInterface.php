<?php

/**
 * AccessLinkInterface: what the access-link reader needs from a link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The subject an access link opens.
 */
interface AccessLinkInterface {

	/**
	 * A link over one object.
	 *
	 * @var string
	 */
	public const SUBJECT_OBJECT = 'object';

	/**
	 * A link over one saved view.
	 *
	 * @var string
	 */
	public const SUBJECT_VIEW = 'view';

	/**
	 * A link over one file the object carries.
	 *
	 * @var string
	 */
	public const SUBJECT_FILE = 'file';

	/**
	 * A read-only preview link over one draft of an object; its subject id is the draft's uuid.
	 *
	 * @var string
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	public const SUBJECT_OBJECT_DRAFT = 'object-draft';

	/**
	 * Read the subject.
	 *
	 * @var string
	 */
	public const CAP_READ = 'read';

	/**
	 * Leave a comment on the subject.
	 *
	 * @var string
	 */
	public const CAP_COMMENT = 'comment';

	/**
	 * Add a file to the subject.
	 *
	 * @var string
	 */
	public const CAP_UPLOAD = 'upload';

	/**
	 * Change the subject object through one journey whose mode is `update`.
	 *
	 * Only ever declared together with that journey's id: a link that carries
	 * no journey does not declare it, whatever its stored set says.
	 *
	 * @var string
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-form-link-may-open-an-existing-record-for-change-req-fjr-008
	 */
	public const CAP_EDIT = 'edit';

	/**
	 * Every capability a link may declare.
	 *
	 * A capability this list does not name cannot be declared, and a capability
	 * a link did not declare is refused. Adding a member here therefore widens
	 * nothing that already exists: an old link keeps the set it was minted with.
	 *
	 * @var array<int, string>
	 */
	public const CAPABILITIES = [self::CAP_READ, self::CAP_COMMENT, self::CAP_UPLOAD, self::CAP_EDIT];

	/**
	 * The kind of subject the link opens.
	 *
	 * @return string|null The subject type.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function getSubjectType(): ?string;

	/**
	 * The identifier of the subject the link opens.
	 *
	 * @return string|null The subject id.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function getSubjectId(): ?string;

	/**
	 * The account that minted the link: a view link reads as that account.
	 *
	 * @return string|null The user id, or null when unknown.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function getCreatedBy(): ?string;
}//end interface
