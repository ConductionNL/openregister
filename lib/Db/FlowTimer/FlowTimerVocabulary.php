<?php

/**
 * OpenRegister FlowTimerVocabulary
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowTimer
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

namespace OCA\OpenRegister\Db\FlowTimer;

/**
 * The states, purposes, legal effects, subject types and reserved outcomes of a flow timer.
 *
 * FlowTimer implements this interface, so every constant stays reachable as FlowTimer::NAME.
 *
 * @spec exclude flow timer plumbing moved out of the entity, not a capability of its own
 */
interface FlowTimerVocabulary {

	/**
	 * Lifecycle states. Nothing else is persistable; there is NO overdue state.
	 */
	public const STATE_ARMED = 'armed';

	public const STATE_SUSPENDED = 'suspended';

	public const STATE_FIRED = 'fired';

	public const STATE_CANCELLED = 'cancelled';

	public const STATE_SUPERSEDED = 'superseded';

	/**
	 * Every persistable state.
	 *
	 * @var array<int, string>
	 */
	public const STATES = [
		self::STATE_ARMED,
		self::STATE_SUSPENDED,
		self::STATE_FIRED,
		self::STATE_CANCELLED,
		self::STATE_SUPERSEDED,
	];

	/**
	 * States from which a timer never moves again.
	 *
	 * @var array<int, string>
	 */
	public const TERMINAL_STATES = [
		self::STATE_FIRED,
		self::STATE_CANCELLED,
		self::STATE_SUPERSEDED,
	];

	/**
	 * Purposes: `due` advises, `expiry` enforces.
	 */
	public const PURPOSE_DUE = 'due';

	public const PURPOSE_EXPIRY = 'expiry';

	/**
	 * The two purposes.
	 *
	 * @var array<int, string>
	 */
	public const PURPOSES = [self::PURPOSE_DUE, self::PURPOSE_EXPIRY];

	/**
	 * Legal effect. Only `wettelijk` may carry an enforcing outcome.
	 */
	public const LEGAL_NONE = 'none';

	public const LEGAL_SERVICENORM = 'servicenorm';

	public const LEGAL_WETTELIJK = 'wettelijk';

	/**
	 * The legal-effect vocabulary.
	 *
	 * @var array<int, string>
	 */
	public const LEGAL_EFFECTS = [self::LEGAL_NONE, self::LEGAL_SERVICENORM, self::LEGAL_WETTELIJK];

	/**
	 * Subject types a timer can be bound to.
	 *
	 * @var array<int, string>
	 */
	public const SUBJECT_TYPES = ['task', 'object', 'run', 'case-item'];

	/**
	 * The three reserved enforcing outcomes; `transition:<action>` is the fourth shape.
	 *
	 * @var array<int, string>
	 */
	public const RESERVED_OUTCOMES = ['skip', 'error', 'dead_letter'];
}//end interface
