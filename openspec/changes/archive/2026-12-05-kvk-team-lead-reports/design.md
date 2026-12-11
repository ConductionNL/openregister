# Design: kvk-team-lead-reports

Data only. The gid is the literal `controllers` because dossiq's reporting audience reads that gid; a `kvk-` prefixed
group would not pass. The installer creates the group when the instance lacks it and records it, or keeps an existing one
without recording it (`ExampleSetPeople::installGroups`), so the Zuiddrecht set on the same instance is not affected.
