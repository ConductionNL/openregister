<?php

/**
 * Renders a request to act on somebody's behalf.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notification
 * @package  OCA\OpenRegister\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Notification;

use DateTime;
use Exception;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Notification\INotification;

/**
 * The consent prompt of a delegation grant.
 *
 * 🔴 EVERY WORD HERE IS SERVER-AUTHORED. The only values interpolated are the
 * two uids, both read from the grant record. The requester's stated reason is
 * deliberately absent, see {@see \OCA\OpenRegister\Service\Delegation\DelegationNotifier}.
 * A requester that could write into this sentence would be authoring the
 * prompt that asks for its own privilege, and a person reading it would have
 * no way to tell which half the system was vouching for.
 *
 * The two ACTIONS are the decision. They are deliberately not "OK" and
 * "Cancel": a consent dialog whose buttons do not name the outcome is one
 * people dismiss, and dismissing is not deciding.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
class DelegationConsentRenderer extends SubjectRenderer {

	/**
	 * Constructor.
	 *
	 * @param IURLGenerator $urlGenerator URL generator for notification icons and actions
	 * @param DisplayNames $names Names the requester
	 */
	public function __construct(IURLGenerator $urlGenerator, private readonly DisplayNames $names) {
		parent::__construct(urlGenerator: $urlGenerator);
	}//end __construct()

	/**
	 * Render a request to act on somebody's behalf.
	 *
	 * @param INotification $notification The notification to prepare
	 * @param IL10N $l The localization instance
	 *
	 * @return INotification|null The prepared notification, or null for another subject
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	#[\Override]
	public function render(INotification $notification, IL10N $l): ?INotification {
		if ($notification->getSubject() !== 'delegation_consent_requested') {
			return null;
		}

		$parameters = $notification->getSubjectParameters();
		$draft = new ConsentPromptDraft(notification: $notification, l: $l);
		$requester = $this->requester(uid: (string)($parameters['principal'] ?? ''));

		$this->ask(draft: $draft, requester: $requester);
		$this->explain(draft: $draft, requester: $requester);
		$grantUuid = (string)($parameters['grantUuid'] ?? '');
		$this->addDecisions(draft: $draft, grantUuid: $grantUuid);
		$this->linkToScreen(draft: $draft, grantUuid: $grantUuid);

		return $this->withAppIcon(notification: $notification);
	}//end render()

	/**
	 * The requester as a rich object parameter.
	 *
	 * @param string $uid The uid of the requester.
	 *
	 * @return array<string, string> The parameter
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function requester(string $uid): array {
		return ['type' => 'user', 'id' => $uid, 'name' => $this->names->forUid(uid: $uid)];
	}//end requester()

	/**
	 * Write the question: rich first, parsed always, and neither is optional.
	 *
	 * `setRichSubject` with a `user` parameter is what lets a client render the
	 * requester as a real user reference: the display name a colleague recognises,
	 * with an avatar and semantic markup a screen reader can announce as a person
	 * rather than as a bare token. `setParsedSubject` is the plain-text fallback every
	 * other surface reads: the email digest, the OCS API, a client that does not do
	 * rich text. A notification with only one of the two is either unreadable somewhere
	 * or unrenderable somewhere, and NC's own `isValidParsed()` refuses the second case.
	 *
	 * The two say the SAME sentence. A rich subject that read differently from its
	 * fallback would mean two people looking at the same security decision on
	 * different clients were answering different questions.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 * @param array<string, string> $requester The requester as a rich object parameter
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function ask(ConsentPromptDraft $draft, array $requester): void {
		$draft->notification->setRichSubject(
			$draft->l->t('{requester} asks to act on your behalf'),
			['requester' => $requester]
		);
		$draft->notification->setParsedSubject(
			$draft->l->t('%s asks to act on your behalf', [$requester['name']])
		);
	}//end ask()

	/**
	 * Write what allowing means, before the buttons.
	 *
	 * A consent prompt whose consequence is not stated before the controls is one
	 * people answer by reflex, and a reader using a screen reader meets the buttons in
	 * reading order, so the sentence has to carry the whole decision on its own.
	 *
	 * Three facts, in the order a person needs them: what they gain, that it is
	 * recorded, and that it is reversible.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 * @param array<string, string> $requester The requester as a rich object parameter
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function explain(ConsentPromptDraft $draft, array $requester): void {
		$terms = $this->terms(draft: $draft);
		$draft->notification->setRichMessage(
			$this->richMessage(draft: $draft, terms: $terms),
			['requester' => $requester] + $this->termObjects(terms: $terms)
		);
		$draft->notification->setParsedMessage(
			$this->plainExplanation(draft: $draft, name: $requester['name']) . $this->plainTerms(draft: $draft, terms: $terms)
		);
	}//end explain()

	/**
	 * The rich-text message, with the covers and ends sentence when the prompt carries the terms.
	 *
	 * @param ConsentPromptDraft                        $draft The prompt being written
	 * @param array{scope: string, expiry: string}|null $terms The terms, null for a prompt sent before they existed
	 *
	 * @return string The message
	 */
	private function richMessage(ConsentPromptDraft $draft, ?array $terms): string {
		$message = $draft->l->t(
			'If you allow this, {requester} may perform work using your permissions until the grant '
			. 'expires or you withdraw it. Anything they do will be recorded as done on your behalf. '
			. 'You can withdraw the grant at any time.'
		);
		if ($terms === null) {
			return $message;
		}

		return $message . ' ' . $draft->l->t('Covers: {scope}. Ends: {expiry}.');
	}//end richMessage()

	/**
	 * The plain-text covers and ends sentence, led by a space; empty for a prompt without terms.
	 *
	 * @param ConsentPromptDraft                        $draft The prompt being written
	 * @param array{scope: string, expiry: string}|null $terms The terms, or null
	 *
	 * @return string The sentence
	 */
	private function plainTerms(ConsentPromptDraft $draft, ?array $terms): string {
		if ($terms === null) {
			return '';
		}

		return ' ' . $draft->l->t('Covers: %1$s. Ends: %2$s.', [$terms['scope'], $terms['expiry']]);
	}//end plainTerms()

	/**
	 * The scope and the expiry as rich-text highlights.
	 *
	 * @param array{scope: string, expiry: string}|null $terms The two texts, null for none
	 *
	 * @return array<string, array<string, string>> The rich object parameters
	 */
	private function termObjects(?array $terms): array {
		if ($terms === null) {
			return [];
		}

		return [
			'scope' => ['type' => 'highlight', 'id' => 'scope', 'name' => $terms['scope']],
			'expiry' => ['type' => 'highlight', 'id' => 'expiry', 'name' => $terms['expiry']],
		];
	}//end termObjects()

	/**
	 * What the grant covers and when it ends, as the person should read them.
	 *
	 * Both come from the notification parameters, which the notifier reads from the grant
	 * record. A missing value is said to be missing, not left out.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 *
	 * @return array{scope: string, expiry: string}|null The two texts, null when the prompt predates them
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function terms(ConsentPromptDraft $draft): ?array {
		$parameters = $draft->notification->getSubjectParameters();
		if (array_key_exists('scope', $parameters) === false && array_key_exists('expiresAt', $parameters) === false) {
			// A prompt sent before the terms existed: say nothing rather than "no limit".
			return null;
		}

		$scope = trim((string)($parameters['scope'] ?? ''));
		if ($scope === '') {
			$scope = $draft->l->t('no limit is recorded');
		}

		return ['scope' => $scope, 'expiry' => $this->expiryText(draft: $draft, expiry: trim((string)($parameters['expiresAt'] ?? '')))];
	}//end terms()

	/**
	 * The expiry date for the reader, or a statement that none is recorded.
	 *
	 * @param ConsentPromptDraft $draft  The prompt being written
	 * @param string             $expiry The stored ISO 8601 date, '' when none
	 *
	 * @return string The text
	 */
	private function expiryText(ConsentPromptDraft $draft, string $expiry): string {
		if ($expiry === '') {
			return $draft->l->t('no end date is recorded');
		}

		try {
			$text = $draft->l->l('datetime', new DateTime($expiry));
		} catch (Exception) {
			return $expiry;
		}

		// IL10N::l() answers false for a value it cannot format.
		if (is_string($text) === false || $text === '') {
			return $expiry;
		}

		return $text;
	}//end expiryText()

	/**
	 * The same sentence for a surface without rich text.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 * @param string $name The display name of the requester
	 *
	 * @return string The message
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function plainExplanation(ConsentPromptDraft $draft, string $name): string {
		return $draft->l->t(
			'If you allow this, %s may perform work using your permissions until the grant expires '
			. 'or you withdraw it. Anything they do will be recorded as done on your behalf. '
			. 'You can withdraw the grant at any time.',
			[$name]
		);
	}//end plainExplanation()

	/**
	 * Add the two answers.
	 *
	 * The labels NAME THE OUTCOME rather than acknowledging the dialog. "OK"/"Cancel"
	 * on a consent prompt is the shape people dismiss: neither word says what happens,
	 * so the decision is made by muscle memory. Out of context, which is how a screen
	 * reader reaches a button list, "OK" is meaningless and "Allow" is not.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 * @param string $grantUuid The grant the answer is for
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function addDecisions(ConsentPromptDraft $draft, string $grantUuid): void {
		$base = $this->urlGenerator->linkToRouteAbsolute('openregister.delegation.answer', ['uuid' => $grantUuid]);

		$this->addAllow(draft: $draft, base: $base);
		$this->addDeny(draft: $draft, base: $base);
	}//end addDecisions()

	/**
	 * Make a click on the notification open the delegations screen with this request.
	 *
	 * The buttons can be cut off by a client, and an answer through the API needs a
	 * raw call, so the notification itself leads to the screen where the request is
	 * answered.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 * @param string $grantUuid The grant the screen should show
	 *
	 * @return void
	 *
	 * @spec openspec/changes/delegations-screen/specs/delegations-screen/spec.md
	 */
	private function linkToScreen(ConsentPromptDraft $draft, string $grantUuid): void {
		$page = $this->urlGenerator->linkToRouteAbsolute('openregister.dashboard.page');
		$draft->notification->setLink($page . '#/delegations?request=' . rawurlencode($grantUuid));
	}//end linkToScreen()

	/**
	 * Add the primary answer.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 * @param string $base The route that takes the answer
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function addAllow(ConsentPromptDraft $draft, string $base): void {
		$action = $draft->notification->createAction()
			->setLabel('allow')
			->setParsedLabel($draft->l->t('Allow'))
			->setLink($base . '?allow=1', 'POST')
			->setPrimary(true);
		$draft->notification->addParsedAction($action);
	}//end addAllow()

	/**
	 * Add the other answer.
	 *
	 * @param ConsentPromptDraft $draft The prompt being written
	 * @param string $base The route that takes the answer
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	private function addDeny(ConsentPromptDraft $draft, string $base): void {
		$action = $draft->notification->createAction()
			->setLabel('deny')
			->setParsedLabel($draft->l->t('Deny'))
			->setLink($base . '?allow=0', 'POST')
			->setPrimary(false);
		$draft->notification->addParsedAction($action);
	}//end addDeny()
}//end class
