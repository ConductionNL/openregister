#!/usr/bin/env bash
#
# Seed the accounts the CI Playwright subset needs.
#
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
#
# WHY THIS IS A SCRIPT AND NOT AN INLINE COMMAND.
#
# The shared quality workflow runs the seed through
# `eval ${{ inputs.playwright-seed-command }}` — UNQUOTED. The substitution is
# textual, so the OUTER bash parses whatever the value expands to, and any shell
# metacharacter in it is parsed at the wrong level:
#
#   `( … ) && ( … )`  -> syntax error near unexpected token `OC_PASS=…`,
#                        and the seed silently never ran at all.
#   `sh -c '… ; …'`   -> no error, but the `;` still split at the OUTER level, so
#                        half the command ran inside `sh -c` and half did not.
#
# A single `bash <path>` word has no metacharacters, so eval cannot mis-parse it,
# and every shell operator lives here where it is parsed exactly once.
#
# Invoked from `server/`, which is why the occ path is relative to that.

set -euo pipefail

PASSWORD='E2e-Share-Pass-123'

# A malware scanner first: without one every upload is refused (upload-malware-scan).
bash "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/../../integration/ci/files-antivirus.sh"

# Two accounts, and both non-admin. Sharing an object to yourself proves nothing,
# and task 4.0 of object-level-sharing-and-private-scope is specifically that an
# OWNER who is not an administrator can set their own object's scope.
for uid in e2e-owner e2e-other; do
	# Idempotent: the accounts persist across re-runs on the same instance, so an
	# "already exists" is success, not failure. The specs assert each account can
	# actually authenticate rather than trusting this, so a seed that genuinely
	# failed still fails the run — loudly, and naming the account.
	if OC_PASS="$PASSWORD" php occ user:add --password-from-env "$uid"; then
		echo "seeded $uid"
	else
		echo "$uid already present (or could not be created) — the specs will verify"
	fi
done

# A group with a member, for the GROUP grant path.
#
# Not decoration: a group grant is the case that was silently broken. The tab
# posted `shareType: 0|1`, a key ObjectSharingController::createShare() does not
# read, so it fell through to the 'user' default and picking "Group" created a
# USER grant to a uid spelled like the group. A user grant worked by coincidence,
# which is why nothing caught it (nextcloud-vue#591).
#
# The membership is what makes the assertion meaningful: access is checked as
# e2e-other, who gains it only through the group.
GROUP='e2e-grantees'

if php occ group:add "$GROUP"; then
	echo "seeded group $GROUP"
else
	echo "group $GROUP already present (or could not be created) — the specs will verify"
fi

if php occ group:adduser "$GROUP" e2e-other; then
	echo "added e2e-other to $GROUP"
else
	echo "e2e-other already in $GROUP (or could not be added) — the specs will verify"
fi

# NEXTCLOUD'S OWN FIRST-RUN WIZARD BLOCKS THE ACCOUNTS THIS SCRIPT JUST MADE.
#
# `firstrunwizard` opens a modal on a new account's first page load -- the
# "A collaboration platform that puts you in control" panel. Its mask sits over
# the app, so every click the specs make is swallowed. It is not the app's own
# setup wizard, and the specs' Escape-based dismissal does not close it:
# object-shares-tab reported `a modal is still covering the page after three
# Escapes`, and flow-controls reported the connection never reaching the canvas
# -- two unrelated-looking failures with one cause.
#
# The accounts above are created fresh every time, so they always meet it. The
# app is disabled instance-wide rather than per-user because there is no
# per-user "mark seen" that occ exposes, and a test instance has no use for it.
if php occ app:disable firstrunwizard; then
	echo 'disabled firstrunwizard'
else
	echo 'firstrunwizard already disabled (or not installed)'
fi

# Measured figures for the regex backend over the shipped corpus, so the file
# configuration page has an evaluation of the current detector version to show
# (anonymisation-discloses-itself, anonymisation-disclosure.spec.ts). Tolerant:
# the spec checks backend-state itself and names this command when it is missing.
if php occ openregister:anonymisation:evaluate --method regex; then
	echo 'measured the regex backend'
else
	echo 'the regex backend could not be measured; anonymisation-disclosure.spec.ts will say so'
fi

# integriq, which holds the rows of the Connections page (connections-page.spec.ts,
# app-connections) and the sources the external-register leaf reads. Its
# repository still carries the old name; the same install as the Newman seed
# (tests/integration/ci/seed.sh). Skipped when a re-run finds it in place.
if [ ! -d apps/integriq ]; then
	git clone --quiet --depth 1 --branch main https://github.com/ConductionNL/openconnector.git apps/integriq
	composer install --working-dir=apps/integriq --no-dev --no-progress --prefer-dist --no-scripts \
		--ignore-platform-req=ext-soap --ignore-platform-req=ext-xsl
fi
php occ app:enable integriq
# The external-register spec answers from a plain-http stub on 127.0.0.1;
# integriq calls only https unless the host is on this list.
php occ config:app:set integriq egress_allowed_hosts --value='127.0.0.1,localhost'
echo 'enabled integriq'

# The Calendar app, which the Meetings integration needs (integration-calendar,
# integration-calendar-meetings.spec.ts) and platform-caldav.spec.ts opens. It
# is not in the server tarball; the app store's release for Nextcloud 34,
# pinned. Skipped when a re-run finds it in place.
if [ ! -d apps/calendar ]; then
	curl -sSfL --max-time 300 https://github.com/nextcloud-releases/calendar/releases/download/v6.7.1/calendar-v6.7.1.tar.gz | tar xz -C apps
fi
php occ app:enable calendar
echo 'enabled calendar'

# The Contacts app, the contacts integration's required app (integration-contacts,
# integration-contacts-roles.spec.ts): without it the provider is not enabled
# and a record has no Contacts tab. Pinned the same way as Calendar.
if [ ! -d apps/contacts ]; then
	curl -sSfL --max-time 300 https://github.com/nextcloud-releases/contacts/releases/download/v8.10.1/contacts-v8.10.1.tar.gz | tar xz -C apps
fi
php occ app:enable contacts
echo 'enabled contacts'

# The Deck app, the deck integration's required app (integration-deck,
# integration-deck-link-card.spec.ts): without it a record has no Deck tab and
# the picker has no boards to walk. Pinned the same way as Calendar, per
# server major: Deck and Talk each ship one release line per Nextcloud major
# (deck v1.18.x is 34 only, v1.19.x is 35 only), so a fixed pin fails
# `app:enable` with "not compatible with this version of the server" as soon
# as the e2e cell moves to the next major (it runs stable35 since info.xml
# declares max-version 35).
NC_MAJOR=$(php -r 'require "version.php"; echo $OC_Version[0];')
case "$NC_MAJOR" in
	34) DECK_VERSION=1.18.7; SPREED_VERSION=24.0.9 ;;
	*) DECK_VERSION=1.19.3; SPREED_VERSION=25.0.9 ;;
esac
if [ ! -d apps/deck ]; then
	curl -sSfL --max-time 300 "https://github.com/nextcloud-releases/deck/releases/download/v${DECK_VERSION}/deck-v${DECK_VERSION}.tar.gz" | tar xz -C apps
fi
php occ app:enable deck
echo 'enabled deck'

# Talk (spreed), the talk integration's required app (integration-talk,
# integration-talk-tab.spec.ts): without it a record has no Chat tab and there
# are no rooms to link. The app store's release for the server major, chosen
# with Deck above (v24.x is Nextcloud 34, v25.x is 35).
if [ ! -d apps/spreed ]; then
	curl -sSfL --max-time 300 "https://github.com/nextcloud-releases/spreed/releases/download/v${SPREED_VERSION}/spreed-v${SPREED_VERSION}.tar.gz" | tar xz -C apps
fi
php occ app:enable spreed
echo 'enabled spreed'

# Collectives, the collectives integration's required app (integration-collectives,
# integration-collectives-tab.spec.ts): without it a record has no Knowledge tab
# and the picker has no pages. Needs Teams (circles), which Nextcloud ships
# enabled. The app store's release for Nextcloud 34, pinned the same way.
if [ ! -d apps/collectives ]; then
	curl -sSfL --max-time 300 https://github.com/nextcloud/collectives/releases/download/v4.8.0/collectives-4.8.0.tar.gz | tar xz -C apps
fi
# Teams (circles) ships in the release tarballs, not in the server's git tree
# that this cell checks out, so `app:enable circles` asks the app store, whose
# newest circles release does not declare the server major and is refused
# ("not compatible with this version of the server", main run 50175989270).
# Take the circles branch that belongs to this server major instead. It has no
# runtime composer packages; the server autoloads its lib/ itself.
if [ ! -d apps/circles ]; then
	CIRCLES_REF="stable${NC_MAJOR}"
	if ! git ls-remote --exit-code --heads https://github.com/nextcloud/circles.git "$CIRCLES_REF" >/dev/null; then
		CIRCLES_REF=master
	fi
	git clone --quiet --depth 1 --branch "$CIRCLES_REF" https://github.com/nextcloud/circles.git apps/circles
fi
php occ app:enable circles
php occ app:enable collectives
echo 'enabled collectives'

# An app that ships a credential-provider declaration (fixtures/e2ecredentials:
# an info.xml and lib/Settings/credential-providers.json, no code). Copied in
# and left DISABLED: only declared-credential-providers.spec.ts enables it, for
# its own tests, so no other spec sees its declarations.
if [ ! -d apps/e2ecredentials ]; then
	cp -r "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/fixtures/e2ecredentials" apps/e2ecredentials
fi
echo 'placed the e2ecredentials stand-in (disabled)'

# An app that declares one of its own events for the webhooks
# (fixtures/e2ewebhookevents: boot() calls AppWebhookEvents::declare() and one
# admin route dispatches the event). Copied in and left DISABLED: only
# app-declared-webhook-events.spec.ts enables it, for its own tests.
if [ ! -d apps/e2ewebhookevents ]; then
	cp -r "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/fixtures/e2ewebhookevents" apps/e2ewebhookevents
fi
echo 'placed the e2ewebhookevents stand-in (disabled)'

# A stand-in for the OpenAnonymiser light ExApp (fixtures/openanonymiser_light:
# an info.xml, no code). OpenRegister detects the ExApp by asking the app
# manager whether that app id is enabled. Copied in and left DISABLED: only
# anonymiser-backend-detection.spec.ts enables it, for its own test, and
# disables it again, so every other spec sees an instance without the ExApp.
if [ ! -d apps/openanonymiser_light ]; then
	cp -r "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/fixtures/openanonymiser_light" apps/openanonymiser_light
fi
echo 'placed the openanonymiser_light stand-in (disabled)'

echo 'e2e seed complete'

# ── Settle the demo-data decision ────────────────────────────────────────────
# 🔴 OR THE SETUP WIZARD MASKS EVERY CLICK. ADR-111 added an OPTIONAL
# `demo-data` step, and CnAppRoot opens the non-gating wizard as a full modal
# mask while ANY optional step that is not info/summary is reported not-done —
# in every fresh browser context, so once per spec.
#
# Measured on this app's development at the ADR-111 merge: clicks failed with
# "locator resolved to <button ...> - attempting click action", the call log
# naming <ol class="cn-wizard-dialog__progress"> as the interceptor. The element
# was found; the click never landed.
#
# SKIPPED, not installed: recording the decision is what closes the wizard.
# Installing would push the app's whole demo dataset into every list the suite
# asserts on. `demo-data-setup-step.spec.ts` exercises the install deliberately.
#
# Uses the workflow's own exported credentials rather than this script's, so it
# does not depend on where in the file it sits.
#
# Tolerant on purpose: an app whose wizard has no demo-data step answers 400
# here, and that is not a seeding failure.
DEMO_BASE="${BASE_URL:-${NEXTCLOUD_URL:-http://localhost:8080}}"
DEMO_CODE="$(curl -sS -o /dev/null -w '%{http_code}' --max-time 300 \
	-u "${ADMIN_USER:-admin}:${ADMIN_PASSWORD:-admin}" -X POST \
	-H 'Content-Type: application/json' -H 'OCS-APIRequest: true' --data '{}' \
	"${DEMO_BASE}/index.php/apps/openregister/api/setup/action/skip-demo-data" || echo 000)"
echo "[ci-seed] POST setup/action/skip-demo-data -> HTTP ${DEMO_CODE}"
