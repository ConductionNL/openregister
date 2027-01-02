# Report series: a relation-dated series sums a field per bucket, split by a column

A `series` section whose `dateField` or filter reads a relation path only counted per bucket. It now takes a `metric` (`sum`, `avg`, `min`, `max`) with a plain `field`, and a `columnBy` that splits every bucket by a column value (a plain field or a relation path). A count series without `columnBy` is unchanged. The engine stays generic: no app or domain names.

Story: ConductionNL/openregister#22781.
