
WITH RECURSIVE org_hierarchy AS (
    -- Base case: the organisation itself
    SELECT uuid, parent, 0 as level
    FROM {table}
    WHERE uuid = :org_uuid

    UNION ALL

    -- Recursive case: get parent organisations
    SELECT o.uuid, o.parent, oh.level + 1
    FROM {table} o
    INNER JOIN org_hierarchy oh ON o.uuid = oh.parent
    WHERE oh.level < 10  -- Prevent infinite loops, max 10 levels
)
SELECT uuid
FROM org_hierarchy
WHERE level > 0
ORDER BY level ASC
