<?php

/**
 * The configuration checks of a code step: program, limits and egress hosts.
 *
 * Split out of CodeNode, which keeps the step itself (palette, run, rights);
 * this class only refuses a configuration that cannot run as written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\CodeRunnerClientInterface;
use OCP\IL10N;
use UnexpectedValueException;

/**
 * Refuses a code step configuration that cannot run as written.
 */
class CodeStepConfigChecks {

	/**
	 * Host name suffixes that name this network rather than a public host.
	 */
	private const PRIVATE_SUFFIXES = ['.local', '.localhost', '.internal', '.lan', '.home.arpa'];

	/**
	 * The limit a step gets when it names none, per limit key.
	 */
	private const DEFAULT_LIMITS = ['timeoutMs' => CodeNode::DEFAULT_TIMEOUT_MS, 'memoryMb' => CodeNode::DEFAULT_MEMORY_MB];

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n   Translations for the refusals.
	 * @param array $config The step configuration under check.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly array $config,
	) {
	}//end __construct()

	/**
	 * Refuse a step whose program cannot run: another language than JavaScript, or no source.
	 *
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the language or source is unusable.
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	public function program(): void {
		$language = ($this->config['language'] ?? CodeNode::LANGUAGE);
		if ($language !== CodeNode::LANGUAGE) {
			throw new UnexpectedValueException(
				$this->l10n->t('A code step runs JavaScript; "{language}" is not supported.', ['language' => (string)json_encode($language)])
			);
		}

		$source = ($this->config['source'] ?? '');
		if (is_string($source) === false || trim($source) === '') {
			throw new UnexpectedValueException($this->l10n->t('A code step needs source code.'));
		}

	}//end program()

	/**
	 * Refuse a mode other than per item or on all items.
	 *
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the mode is unknown.
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	public function mode(): void {
		if (in_array(($this->config['mode'] ?? 'perItem'), CodeNode::MODES, true) === false) {
			throw new UnexpectedValueException($this->l10n->t('A code step runs per item or on all items; mode must be perItem or allItems.'));
		}

	}//end mode()

	/**
	 * Refuse a code step while the runner ExApp is absent.
	 *
	 * @param bool $available Whether the runner answers.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it does not.
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	public function runnerAnswers(bool $available): void {
		if ($available === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('A code step needs the {app} ExApp, which is not installed or not answering.', ['app' => CodeRunnerClientInterface::APP_ID])
			);
		}

	}//end runnerAnswers()

	/**
	 * Refuse a limit that is not a positive whole number or exceeds the instance ceiling.
	 *
	 * @param string $key     `timeoutMs` or `memoryMb`; a step naming none gets the default.
	 * @param int    $ceiling The instance ceiling.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the limit is unusable.
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	public function limit(string $key, int $ceiling): void {
		$value = ($this->config[$key] ?? self::DEFAULT_LIMITS[$key] ?? 0);
		if (is_int($value) === false || $value < 1) {
			throw new UnexpectedValueException($this->l10n->t('{key} must be a whole number above zero.', ['key' => $key]));
		}

		if ($value > $ceiling) {
			throw new UnexpectedValueException(
				$this->l10n->t('{key} of {value} is above this instance\'s ceiling of {ceiling}.', ['key' => $key, 'value' => $value, 'ceiling' => $ceiling])
			);
		}

	}//end limit()

	/**
	 * Refuse an egress list that is not a list of public host names.
	 *
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When an entry is not a public host name.
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	public function egress(): void {
		$egress = ($this->config['egress'] ?? []);
		if (is_array($egress) === false || array_is_list($egress) === false) {
			throw new UnexpectedValueException($this->l10n->t('egress must be a list of host names.'));
		}

		foreach ($egress as $host) {
			$this->publicHost(host: $host);
		}

	}//end egress()

	/**
	 * Refuse an egress entry that is not a public host name.
	 *
	 * @param mixed $host The entry.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When it is not a public host name.
	 */
	private function publicHost(mixed $host): void {
		if (is_string($host) === false || $this->isPublicHostName(host: $host) === false) {
			throw new UnexpectedValueException(
				$this->l10n->t('"{host}" is not a public host name the code may call.', ['host' => (string)json_encode($host)])
			);
		}

	}//end publicHost()

	/**
	 * Whether a value is a public DNS host name: no scheme, port, path or IP literal, and not a local name.
	 *
	 * @param string $host The entry.
	 *
	 * @return bool Whether the code may be allowed to call it.
	 */
	private function isPublicHostName(string $host): bool {
		$host = strtolower($host);
		if (preg_match('/^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D', $host) !== 1) {
			return false;
		}

		foreach (self::PRIVATE_SUFFIXES as $suffix) {
			if (str_ends_with($host, $suffix) === true) {
				return false;
			}
		}

		return true;

	}//end isPublicHostName()
}//end class
