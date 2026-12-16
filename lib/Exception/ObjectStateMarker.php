<?php

/**
 * OpenRegister ObjectStateMarker
 *
 * Reads an archive or freeze marker and words the refusal it causes.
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

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

/**
 * One stored state marker (`by`, `at`, `reason`, and for a freeze `state`).
 *
 * A value that is not a non-empty string reads as absent, so a half-written
 * marker still produces a readable sentence instead of a type error.
 */
final class ObjectStateMarker {

	/**
	 * The archived refusal, with the user and the date as `%s` (a TEMPLATE of ErrorMessageTranslationMiddleware).
	 */
	public const ARCHIVED_TEMPLATE = 'Cannot write to this object: it was archived by %s on %s. Restore it from the archive before changing it.';

	/**
	 * The frozen refusal naming the state it froze on (a TEMPLATE of ErrorMessageTranslationMiddleware).
	 */
	public const FROZEN_ON_STATE_TEMPLATE = 'Cannot write to this object: it was frozen by %s on %s on entering the state "%s".'
		.' Unfreeze it before changing it.';

	/**
	 * The frozen refusal without a state (a TEMPLATE of ErrorMessageTranslationMiddleware).
	 */
	public const FROZEN_TEMPLATE = 'Cannot write to this object: it was frozen by %s on %s. Unfreeze it before changing it.';

	/**
	 * The stored marker.
	 *
	 * @var array<string, mixed>
	 */
	private array $marker;

	/**
	 * Wrap one stored marker.
	 *
	 * @param array<string, mixed> $marker The marker as stored on the object.
	 */
	public function __construct(array $marker) {
		$this->marker = $marker;
	}//end __construct()

	/**
	 * One marker field, or null when it is missing, empty or not a string.
	 *
	 * @param string $key The field name.
	 *
	 * @return string|null The field's value.
	 */
	public function field(string $key): ?string {
		$value = ($this->marker[$key] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end field()

	/**
	 * The refusal sentence of an archived object.
	 *
	 * The sentence is one of the middleware's TEMPLATES, so it is translated with its values in place.
	 *
	 * @return string The sentence.
	 */
	public function archivedMessage(): string {
		return sprintf(self::ARCHIVED_TEMPLATE, $this->by(), $this->at());
	}//end archivedMessage()

	/**
	 * The refusal sentence of a frozen object, naming the state it froze on.
	 *
	 * @return string The sentence.
	 */
	public function frozenMessage(): string {
		$entered = $this->field(key: 'state');
		if ($entered !== null) {
			return sprintf(self::FROZEN_ON_STATE_TEMPLATE, $this->by(), $this->at(), $entered);
		}

		return sprintf(self::FROZEN_TEMPLATE, $this->by(), $this->at());
	}//end frozenMessage()

	/**
	 * Who set the marker, or the stand-in when it was not recorded.
	 *
	 * @return string The user.
	 */
	private function by(): string {
		return ($this->field(key: 'by') ?? 'an unknown user');
	}//end by()

	/**
	 * When the marker was set, or the stand-in when it was not recorded.
	 *
	 * @return string The date.
	 */
	private function at(): string {
		return ($this->field(key: 'at') ?? 'an unrecorded date');
	}//end at()

	/**
	 * The sentence a preserved object's content-write refusal carries.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 */
	public function preservedMessage(): string {
		return 'Cannot write to this object\'s content: it is in the preservation (statisch) regime. '
			. 'Its references still resolve and it stays readable; change the retention regime before editing it.';
	}//end preservedMessage()
}//end class
