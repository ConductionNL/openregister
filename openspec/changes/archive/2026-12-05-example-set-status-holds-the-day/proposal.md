---
kind: code
---

# Proposal: example-set-status-holds-the-day

## Summary

A cast person's `status` is written as their Nextcloud user status. Nextcloud takes an `online` status whose time
stamp is more than fifteen minutes old for presence that went stale, and shows (and the cleanup job stores) it as
`offline`, also when the user set it. An example set is installed long before anyone views it, so every cast person
declared `online` reads as offline in every people or presence widget: a team page shows "0 of 11 present" where the
set declares nine colleagues at work.

A cast status describes the person's day, not a live session. This change stamps it at the start of the day after
tomorrow (in the set's time zone), so it holds through the install day and the next; every install and every daily
refresh stamps it again. Statuses Nextcloud already keeps (away, busy, do not disturb, invisible) are unaffected in
behaviour; only their time stamp moves.

Generic: any example set with a cast status gains it; nothing is named after a set.
