
WITH RECURSIVE org_hierarchy AS (
    -- Base case: direct children
    SELECT uuid, parent, 0 as level
    FROM {table}
    WHERE parent = :org_uuid

    UNION ALL

    -- Recursive case: children of children
    SELECT o.uuid, o.parent, oh.level + 1
    FROM {table} o
    INNER JOIN org_hierarchy oh ON o.parent = oh.uuid
    WHERE oh.level < 10  -- Prevent infinite loops, max 10 levels
)
SELECT uuid
FROM org_hierarchy
ORDER BY level ASC
