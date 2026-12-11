---
title: Acces Control
sidebar_position: 7
description: An overview of how core concepts in Open Register interact with each other.
keywords:
  - Open Register
  - Core Concepts
  - Relationships
---

# Access Control

Access Control provides enterprise-grade permissions management through integration with Nextcloud RBAC (Role-Based Access Control) and Keycloak.

## Overview

The access control system integrates with:
- ADFS (Active Directory Federation Services) for user and group management via Keycloak
- Nextcloud RBAC for role-based permissions
- FCS (Federal Cloud Services) compliance requirements
- Verwerkingen registers for process tracking

## Permission Levels

Access can be controlled at multiple levels:
- Register level - Control access to entire registers
- Schema level - Manage permissions for specific register/schema combinations
- Object level - Set permissions on individual objects, make one object `private`,
  and invite a principal to it (see [Object Sharing](./object-sharing.md))
- Property level - Fine-grained, conditional control over specific object properties (see [Property Authorization](./property-authorization.md))

## Permission Types

Permissions are granted through:
1. **User Rights**
   - CRUD (Create, Read, Update, Delete) operations
   - Inherited from ADFS groups via Keycloak
   - Role-based access control through Nextcloud

2. **Contract Rights** 
   - Application-level permissions
   - Process-specific authorizations
   - Compliance with FCS requirements
   - Integration with verwerkingen registers

## Implementation

Access control is implemented through:

1. **User Authentication**
   - Direct integration with Keycloak for identity management
   - ADFS synchronization for user and group information
   - Single Sign-On (SSO) capabilities

2. **Permission Management**
   - CRUD-level permissions for all system entities
   - Hierarchical permission inheritance
   - Fine-grained access control at multiple levels

3. **Process Integration**
   - Compliance with FCS guidelines
   - Integration with verwerkingen registers for process tracking
   - Application-specific permission contracts

## Technical Implementation

### Architecture Overview

```mermaid
graph TB
    subgraph "Authentication Layer"
        KC[Keycloak/ADFS]
        NC[Nextcloud User Session]
        UM[User Manager]
        GM[Group Manager]
    end
    
    subgraph "Authorization Layer"
        RBAC[RBAC Handler]
        AUTH[Authorization Config]
        EXCEPT[Authorization Exceptions]
    end
    
    subgraph "Data Access Layer"
        OBJ[Object Mapper]
        SCHEMA[Schema Mapper]
        REG[Register Mapper]
        MAGIC[MagicMapper]
    end
    
    subgraph "Search Layer"
        SOLR[Solr Service]
        FACET[Facet Service]
    end
    
    KC --> NC
    NC --> UM
    NC --> GM
    
    UM --> RBAC
    GM --> RBAC
    AUTH --> RBAC
    EXCEPT --> RBAC
    
    RBAC --> OBJ
    RBAC --> MAGIC
    RBAC --> SOLR
    
    SCHEMA --> OBJ
    SCHEMA --> MAGIC
    REG --> OBJ
    
    OBJ --> FACET
    SOLR --> FACET
    
    style RBAC fill:#4A90E2
    style AUTH fill:#50E3C2
    style EXCEPT fill:#F5A623
```

### Authorization Flow

```mermaid
sequenceDiagram
    participant User
    participant API
    participant RBAC
    participant UM as User Manager
    participant GM as Group Manager
    participant Schema
    participant AuthExcept as Authorization Exceptions
    participant DB as Database
    
    User->>API: Request Object
    API->>RBAC: Check Permissions
    RBAC->>UM: Get User ID
    UM-->>RBAC: User ID
    
    RBAC->>GM: Get User Groups
    GM-->>RBAC: [group1, group2, ...]
    
    RBAC->>Schema: Get Authorization Config
    Schema-->>RBAC: Authorization Rules
    
    RBAC->>AuthExcept: Check Exceptions
    AuthExcept-->>RBAC: Inclusions/Exclusions
    
    RBAC->>RBAC: Apply Permission Rules
    
    alt Admin Override Enabled && User is Admin
        RBAC-->>API: Full Access Granted
    else User is Owner
        RBAC-->>API: Access Granted
    else User's Group in Read Permissions
        RBAC-->>API: Access Granted
    else Public Access Configured
        RBAC-->>API: Access Granted
    else No Access
        RBAC-->>API: Access Denied
    end
    
    alt Access Granted
        API->>DB: Fetch Object
        DB-->>API: Object Data
        API-->>User: Return Object
    else Access Denied
        API-->>User: 403 Forbidden
    end
```

### Schema Authorization Configuration

```mermaid
graph TB
    subgraph "Schema Authorization Object"
        CONFIG[Authorization Config]
        CREATE[Create Permissions]
        READ[Read Permissions]
        UPDATE[Update Permissions]
        DELETE[Delete Permissions]
    end
    
    subgraph "Permission Targets"
        USERS[User IDs]
        GROUPS[Group IDs]
        PUBLIC[Public Access]
    end
    
    subgraph "Access Control Evaluation"
        OWNER[Owner Check]
        GROUP[Group Membership]
        EXCEPTION[Exception Override]
        ADMIN[Admin Override]
    end
    
    CONFIG --> CREATE
    CONFIG --> READ
    CONFIG --> UPDATE
    CONFIG --> DELETE
    
    CREATE --> USERS
    CREATE --> GROUPS
    CREATE --> PUBLIC
    
    READ --> USERS
    READ --> GROUPS
    READ --> PUBLIC
    
    UPDATE --> USERS
    UPDATE --> GROUPS
    UPDATE --> PUBLIC
    
    DELETE --> USERS
    DELETE --> GROUPS
    DELETE --> PUBLIC
    
    USERS --> OWNER
    GROUPS --> GROUP
    OWNER --> EXCEPTION
    GROUP --> EXCEPTION
    EXCEPTION --> ADMIN
    
    style CONFIG fill:#4A90E2
    style EXCEPTION fill:#F5A623
    style ADMIN fill:#E74C3C
```

### A schema with no authorization block is readable by every account that can log in

Read this before you decide your schema does not need a block.

**An absent `authorization` block does not mean "no access". It means open.**
A schema that declares nothing answers `GET /api/objects/{register}/{schema}`
with every non-private row, to every caller the login accepted. There is no
group check, because there is no rule to check against.

This surprises people, so here is the shape of it:

| The schema declares | A list read returns |
|---|---|
| No `authorization` at all | Every non-private row, to anyone authenticated |
| `"read": ["some-group"]` | Rows only to members of that group |
| `"read": []` | Nothing. An empty list means "grant to nobody" |
| A block with no `read` key | Nothing, beyond the caller's own rows |

The last two rows are the fail-closed half. Once your block is non-empty,
OpenRegister denies any action you did not name. So `{"read": ["admins"]}` on
its own does not leave `create`, `update` and `delete` as they were. It closes
them to owners and admins. **Name all four actions, or accept that you changed
the write posture too.**

#### Why the anonymous check reassures you and should not

Point an anonymous request at an unprotected schema and you get an empty list.
That looks like a working boundary. It is not one. Anonymous callers are empty
for a different reason: they own no rows and belong to no organisation. Log in
as any account, including one in no groups at all, and the same endpoint
returns everything.

Measured on a fleet app in September 2026: an account created with
`occ user:add` and given no group membership read ten rows of admin-only
integration status. A wrong password returned 401 and anonymous returned an
empty list, so the instance looked correctly locked from both ends anyone had
checked. Access control held at the login line and nowhere past it.

**Test the boundary with an authenticated account that should not pass it.** An
anonymous probe cannot tell an enforced schema from an open one.

#### `"rbac": true` in the response is not evidence of filtering

The `@self.rbac` field echoes what was asked for, not what happened. It reads
`true` whenever the caller is not an admin. A schema with no block returns
`"rbac": true` alongside every row it holds.

To find out whether a schema is actually protected, read the schema itself.
The schemas API returns the stored block, and `null` there is the open case:

```bash
curl -s -u admin:… -H 'OCS-APIRequest: true' \
  'https://your-instance/index.php/apps/openregister/api/schemas?_limit=500' \
  | jq '.results[] | select(.slug=="yourSchema") | {slug, authorization}'
```

See [Check Authorization Config](#check-authorization-config) for the same
lookup through `SchemaMapper` when you are already inside the container.

#### A guard on the page does not guard the data

Leaf apps put admin-only configuration in a register and then hide the page
behind a route guard or a `permission: "admin"` manifest entry. Both stop the
page from rendering. Neither narrows a list read, because the rows come from
OpenRegister and a client cannot restrict a server. If the page is admin-only,
the schema behind it needs `read` restricted too.

#### The list path evaluates `read`, never `list`

`list` is a real action in the vocabulary, but `GET /api/objects/{register}/{schema}`
does not use it. It filters on `read`. A block that grants `{"list": [...]}`
and omits `read` falls into the fail-closed branch and returns the caller's own
rows only.

A denial on a list is `HTTP 200` with an empty `results` array, not a `403`.
OpenRegister narrows a list in SQL rather than refusing it, so that enumerating
a schema cannot tell you what you were not allowed to see.

#### This default is scheduled to change

The `rbac-default-authenticated` change proposes flipping the absent-block
default, and `rbac-unmarked-schema-audit.md` tracks which schemas still declare
nothing. Do not wait for it. A schema that names its groups today keeps the
same behaviour after the flip; one that says nothing gets whatever the flip
decides.

#### Closing writes on unmarked schemas today: `enforce_default_closed`

An operator does not have to wait for the flip to close the write half. The
app setting `enforce_default_closed` makes `create`, `update` and `delete`
(`destroy` included) on a
schema with no `authorization` block deny every caller except an administrator
and the object's owner. It is off by default, so nothing changes until you
turn it on:

```bash
occ config:app:set openregister enforce_default_closed --value=true --type=boolean
```

What it changes, and what it leaves alone:

| Schema declares | Flag off (default) | Flag on |
|---|---|---|
| No `authorization` block, write | Any signed-in account may create, update, delete | Administrators and the object's owner only |
| No `authorization` block, read | Every non-private row, to anyone authenticated | Unchanged: reads stay open |
| `"public": true` | Open, as declared | Unchanged: the opt-in keeps the schema open |
| A non-empty block | Its own rules | Unchanged: its own rules |

Reads stay open on purpose. The flag closes the case where any account could
write into a schema nobody secured (an integration's configuration, a leaf
app's settings register). It does not decide who may read; give those schemas
a `read` rule.

While the flag is off, OpenRegister logs a deprecation warning the first time a
write of each kind is let through on an unmarked schema
in a request, so the log shows that such writes are happening before you switch
it on. The warning does not name the schema; `rbac-unmarked-schema-audit.md`
tracks which schemas are unmarked. `GET /api/capabilities` reports the
current value as `enforceDefaultClosed`.

To turn it off again:

```bash
occ config:app:set openregister enforce_default_closed --value=false --type=boolean
```

Next: pick the groups your schema should answer to, then write the block using
the samples under [Code Examples](#code-examples) below.

### An outside system calls the API with its consumer credential

An administrator gives an outside system its own credential under **API consumers** (`/api/consumers`): a JWT issuer (`authorizationType: jwt`) or an API key (`authorizationType: apiKey`), mapped to a Nextcloud account and optionally limited by a stored grant. The outside system presents it on every call:

| Credential | Header |
|---|---|
| JWT | `Authorization: Bearer <jwt>` (three dot-separated parts, signed with the consumer's configured key) |
| API key | `X-Api-Key: <key>` |

On an `/api/` call that has no Nextcloud user yet, OpenRegister checks the credential, binds the consumer's grant as the ceiling of the request and only then acts as the consumer's account. The consumer can therefore never do more than that account, and less when its grant says so. Things to know:

- A refused credential (unknown issuer, bad signature, expired or replayed token, unknown key, disabled account) is answered `401 {"error": "Unauthorized"}` with `WWW-Authenticate: Bearer`, the same for every reason. Refusals are counted per address in Nextcloud's brute-force throttle; an address that keeps guessing is answered `429`.
- A consumer over its grant's rate limit is answered `429` with `Retry-After`.
- A call Nextcloud already authenticated (browser session, app password, Basic) keeps its user; the consumer headers are then ignored.
- Nextcloud checks logins before any app runs, so a consumer credential works on the API routes that accept calls without a login, such as the objects API. A route that requires a Nextcloud login still requires one.
- A Bearer value that is not a JWT (a Nextcloud app token, an OAuth token) is left to Nextcloud.

### Objects without an organisation

A stored object without an organisation is readable by an administrator only.
One exception remains in the code: a grant that reaches a schema through its
register's cascade also admits such objects, because shared reference data was
stored that way.

The command `occ openregister:adopt-organisationless-rows` closes that gap in
the data. It gives every object without an organisation the organisation of its
register, else of its schema, else the instance's default organisation. It only
writes with `--apply`; without it, it reports per table how many objects lack an
organisation and which organisation they would get. On upgrade the repair step
`AdoptOrganisationlessRows` only reports the same counts and writes nothing.

Writing the organisation changes who may read those objects:

- members of the organisation an object gets can now read it under the usual
  organisation rules, where before only an administrator (or a register
  cascade grant) could;
- reads that admit objects without an organisation only, such as anonymous
  reads that follow an inverse relation, no longer return them.

A table for which none of the three is set keeps its objects as they are, and
the command names that table.

```bash
occ openregister:adopt-organisationless-rows
occ openregister:adopt-organisationless-rows --apply
occ openregister:adopt-organisationless-rows --apply --register <slug> --schema <slug>
```

The command only fills an empty organisation, so running it twice changes
nothing the second time.

### The action vocabulary: closed by default, extensible by declaration

An `authorization` block may name `create`, `read`, `update` or `delete`, plus
any action the schema **declares** for itself:

```json
"x-openregister-action": {
  "sendMail": {
    "name": "Send mail",
    "description": "Send a message as the acting user."
  }
}
```

With that declaration in the schema's `configuration`, `"sendMail": ["staff"]`
is a legal authorization rule. Without it, the import **fails**, naming the
offending action and listing what is allowed.

That refusal is the point, not a safety rail bolted onto it. An open vocabulary
would let a typo — `raed` for `read` — save cleanly as a permission that is
never granted and never errors: a rule that appears to protect something and
protects nothing. A schema that declares a permission nobody can satisfy is the
bug being prevented.

Declaring an action **grants and enforces nothing**. It defines a *name* that an
authorization block, an event listener and the grantable-rights index can all
refer to; the app still enforces its own operation. A declaration with no
`description` is ignored, because an action that reaches a permission matrix
without telling the person granting it what they are agreeing to is worse than
no entry at all.

### The `mcp` scope: what may be OFFERED, never what is HELD

`mcp` sits beside `public`, `authenticated` and `admin`, and means: *this action,
on this schema, may be offered to an agent.*

It does **not** mean an agent has it. RBAC resolves through Nextcloud groups,
which are per **user** — two agents owned by one person are indistinguishable to
it. Whether a specific agent holds a right stays resolved in Hermiq against that
agent's own grants, where the request-and-approve flow already lives. The
relationship is: **`mcp` bounds the menu, Hermiq picks from it.**

**It never grants.** An administrator can create a real Nextcloud group called
`mcp`; without a guard, its members would inherit every action any schema ever
documented as an agent surface. The evaluator refuses the match outright, in both
the bare-string and `{"group": "mcp"}` rule forms, in both rule interpreters.

⚠️ **Writing `mcp` into `authorization` DOES opt the schema into authorization.**
A block is fail-closed once non-empty, so `{"read": ["mcp"]}` denies every action
it does not list — including `read` itself, since the scope satisfies nobody. If
you want to record an agent surface *without* changing enforcement, use the
`x-openregister-mcp` dialect instead. That is where the surface belongs, and
where every live declaration on this instance already is.

That rule was chosen after the alternative was measured and rejected. Treating an
offers-only block as *absent* — so the annotation changed nothing — sounds like
the right reading of a descriptive token, but "absent" means **default-open**: the
schema became readable by every authenticated user and by anonymous callers. An
author documenting an agent surface would have published the schema instead of
restricting it. Between a fail-safe and a fail-open reading of an ambiguous block,
the block gets the fail-safe one: a denial is loud and quickly fixed, a silent
grant to anonymous is a breach.

An **explicitly empty** rule list (`"read": []"`) means *grant this action to
nobody* and is preserved for the same reason — it is the strictest rule the
grammar can express, and reading it as "no rule" would flip it to default-open.

### Authorization Exception System

```mermaid
graph TB
    subgraph "Exception Types"
        INCL[Inclusion Exception]
        EXCL[Exclusion Exception]
    end
    
    subgraph "Subject Types"
        UEXC[User Exception]
        GEXC[Group Exception]
    end
    
    subgraph "Scope"
        GLOBAL[Global Scope]
        ORG[Organisation Scope]
        REG[Register Scope]
        SCHEMA[Schema Scope]
    end
    
    subgraph "Actions"
        ACREATE[Create]
        AREAD[Read]
        AUPDATE[Update]
        ADELETE[Delete]
    end
    
    subgraph "Resolution"
        PRIORITY[Priority Sorting]
        MATCH[Match Criteria]
        ACTIVE[Active Status Check]
        APPLY[Apply Exception]
    end
    
    INCL --> UEXC
    INCL --> GEXC
    EXCL --> UEXC
    EXCL --> GEXC
    
    UEXC --> GLOBAL
    UEXC --> ORG
    UEXC --> REG
    UEXC --> SCHEMA
    
    GEXC --> GLOBAL
    GEXC --> ORG
    GEXC --> REG
    GEXC --> SCHEMA
    
    GLOBAL --> ACREATE
    GLOBAL --> AREAD
    GLOBAL --> AUPDATE
    GLOBAL --> ADELETE
    
    ACREATE --> PRIORITY
    AREAD --> PRIORITY
    AUPDATE --> PRIORITY
    ADELETE --> PRIORITY
    
    PRIORITY --> MATCH
    MATCH --> ACTIVE
    ACTIVE --> APPLY
    
    style INCL fill:#50E3C2
    style EXCL fill:#E74C3C
    style PRIORITY fill:#F5A623
```

### RBAC Query Filtering Process

```mermaid
sequenceDiagram
    participant QB as Query Builder
    participant RBAC as RBAC Handler
    participant US as User Session
    participant GM as Group Manager
    participant Schema
    participant AuthExcept as Authorization Exceptions
    
    QB->>RBAC: applyRbacFilters()
    
    alt RBAC Disabled
        RBAC-->>QB: No Filtering
    end
    
    RBAC->>US: Get Current User
    
    alt User Not Authenticated
        RBAC->>Schema: Get Authorization Config
        Schema-->>RBAC: Config
        RBAC->>RBAC: Check Public Access
        alt Public Access Granted
            RBAC-->>QB: No Filtering
        else Public Access Denied
            RBAC-->>QB: Restrict to Published Objects
        end
    end
    
    US-->>RBAC: User ID
    RBAC->>GM: Get User Groups
    GM-->>RBAC: [admin, group1, group2]
    
    alt Admin Override Enabled && User in Admin Group
        RBAC-->>QB: No Filtering (Full Access)
    end
    
    RBAC->>Schema: Get Authorization Config
    Schema-->>RBAC: Authorization Rules
    
    alt No Authorization Config
        RBAC-->>QB: No Filtering (Open Access)
    end
    
    RBAC->>RBAC: Build Read Conditions
    
    Note over RBAC: Condition 1: User is Owner
    Note over RBAC: Condition 2: User's Group in Read Perms
    Note over RBAC: Condition 3: Public Read Access
    
    RBAC->>AuthExcept: Check Exceptions
    AuthExcept-->>RBAC: Apply Inclusions/Exclusions
    
    RBAC-->>QB: Apply WHERE Conditions
```

### Database Schema

**Authorization Exception Table: `oc_openregister_authorization_exceptions`**

| Column | Type | Description |
|--------|------|-------------|
| `id` | INTEGER | Primary key |
| `uuid` | VARCHAR(36) | Unique identifier |
| `type` | VARCHAR(20) | Exception type: `inclusion` or `exclusion` |
| `subject_type` | VARCHAR(20) | Subject type: `user` or `group` |
| `subject_id` | VARCHAR(255) | User ID or Group ID |
| `schema_uuid` | VARCHAR(36) | Schema UUID (nullable for global) |
| `register_uuid` | VARCHAR(36) | Register UUID (nullable) |
| `organization_uuid` | VARCHAR(36) | Organisation UUID (nullable) |
| `action` | VARCHAR(20) | CRUD action: `create`, `read`, `update`, `delete` |
| `priority` | INTEGER | Priority for resolution (higher = more important) |
| `active` | BOOLEAN | Whether exception is active |
| `description` | TEXT | Human-readable description |
| `created_by` | VARCHAR(255) | User who created the exception |
| `created_at` | DATETIME | Creation timestamp |
| `updated_at` | DATETIME | Last update timestamp |

**Schema Authorization Field:**
- Stored in `oc_openregister_schemas.authorization` (JSON)
- Format:
```json
{
  "create": ["admin", "editors"],
  "read": ["admin", "editors", "viewers", "public"],
  "update": ["admin", "editors"],
  "delete": ["admin"],
  "inheritFromPublic": true
}
```

The optional `inheritFromPublic` boolean controls whether authenticated users
qualify for `public` rules on this schema. It defaults to `true` (the
pre-change behaviour). See [Disabling public-group inheritance for
authenticated users](#disabling-public-group-inheritance-for-authenticated-users-inheritfrompublic)
below.

**Object Authorization Field:**
- Stored in `oc_openregister_objects.authorization` (JSON)
- Inherits from schema but can be overridden per-object
- Same format as schema authorization

### Permission Resolution Algorithm

```mermaid
graph TB
    START[Permission Check Request]
    
    START --> RBAC_ENABLED{RBAC Enabled?}
    RBAC_ENABLED -->|No| ALLOW[Allow Access]
    RBAC_ENABLED -->|Yes| USER_AUTH{User Authenticated?}
    
    USER_AUTH -->|No| PUBLIC_CHECK{Public Access?}
    PUBLIC_CHECK -->|Yes| ALLOW
    PUBLIC_CHECK -->|No| DENY[Deny Access]
    
    USER_AUTH -->|Yes| GET_USER[Get User & Groups]
    GET_USER --> ADMIN_CHECK{Admin Override && Is Admin?}
    ADMIN_CHECK -->|Yes| ALLOW
    ADMIN_CHECK -->|No| AUTH_CONFIG{Authorization Config Exists?}
    
    AUTH_CONFIG -->|No| ALLOW
    AUTH_CONFIG -->|Yes| OWNER_CHECK{User is Owner?}
    OWNER_CHECK -->|Yes| EXCEPTION_CHECK
    OWNER_CHECK -->|No| GROUP_CHECK{User's Group in Permissions?}
    
    GROUP_CHECK -->|Yes| EXCEPTION_CHECK
    GROUP_CHECK -->|No| PUBLIC_PERM{Public in Permissions?}
    PUBLIC_PERM -->|Yes| EXCEPTION_CHECK
    PUBLIC_PERM -->|No| DENY
    
    EXCEPTION_CHECK[Check Authorization Exceptions]
    EXCEPTION_CHECK --> EXCLUSION{Exclusion Match?}
    EXCLUSION -->|Yes| DENY
    EXCLUSION -->|No| INCLUSION{Inclusion Match?}
    INCLUSION -->|Yes| ALLOW
    INCLUSION -->|No| BASE_PERM{Base Permission Granted?}
    
    BASE_PERM -->|Yes| ALLOW
    BASE_PERM -->|No| DENY
    
    style ALLOW fill:#50E3C2
    style DENY fill:#E74C3C
    style EXCEPTION_CHECK fill:#F5A623
```

### Code Examples

#### Schema Authorization Configuration

```php
// Setting authorization on a schema
$schema->setAuthorization([
    'create' => ['admin', 'editors'],
    'read' => ['admin', 'editors', 'viewers', 'public'],
    'update' => ['admin', 'editors'],
    'delete' => ['admin']
]);

// Checking if a user has permission
$hasPermission = $schema->hasPermission('read', $userGroups);
```

#### Creating Authorization Exceptions

```php
use OCA\OpenRegister\Db\AuthorizationException;

// Create an inclusion exception (grant extra permission)
$inclusion = new AuthorizationException();
$inclusion->setType(AuthorizationException::TYPE_INCLUSION);
$inclusion->setSubjectType(AuthorizationException::SUBJECT_TYPE_USER);
$inclusion->setSubjectId('user123');
$inclusion->setSchemaUuid($schemaUuid);
$inclusion->setAction(AuthorizationException::ACTION_UPDATE);
$inclusion->setPriority(10);
$inclusion->setActive(true);
$inclusion->setDescription('Allow user123 to update objects in this schema');

// Create an exclusion exception (deny permission)
$exclusion = new AuthorizationException();
$exclusion->setType(AuthorizationException::TYPE_EXCLUSION);
$exclusion->setSubjectType(AuthorizationException::SUBJECT_TYPE_GROUP);
$exclusion->setSubjectId('restricted_group');
$exclusion->setRegisterUuid($registerUuid);
$exclusion->setAction(AuthorizationException::ACTION_DELETE);
$exclusion->setPriority(20);
$exclusion->setActive(true);
$exclusion->setDescription('Prevent restricted_group from deleting objects in this register');

// Check if an exception matches criteria
$matches = $exception->matches(
    subjectType: 'user',
    subjectId: 'user123',
    action: 'update',
    schemaUuid: $schemaUuid
);
```

#### RBAC Query Filtering (MagicMapper)

```php
use OCA\OpenRegister\Service\MagicMapperHandlers\MagicRbacHandler;

// Apply RBAC filters to a dynamic table query
$rbacHandler->applyRbacFilters(
    qb: $queryBuilder,
    register: $register,
    schema: $schema,
    tableAlias: 't',
    userId: $currentUserId,
    rbac: true
);

// Check if current user is admin
$isAdmin = $rbacHandler->isCurrentUserAdmin();

// Get current user's groups
$userGroups = $rbacHandler->getCurrentUserGroups();
```

#### Object-Level Authorization

```php
// Get object authorization (inherits from schema if not set)
$objectAuth = $object->getAuthorization();

// Override schema authorization for specific object
$object->setAuthorization([
    'read' => ['admin', 'special_viewers'],
    'update' => ['admin']
]);
```

### Conditional rules work identically at every level

Schema-level, object-level, and property-level `authorization` blocks all accept the **same** conditional rule grammar. A rule of the form `{ "group": "...", "match": { ... } }` evaluates the same way whether it sits on a schema, an object, or a single property, and whether it is enforced at list time (SQL `WHERE` via `MagicRbacHandler`), at single-object fetch time (`PermissionHandler::hasPermission`), or during property filtering (`PropertyRbacHandler`).

All three enforcement points route conditional match evaluation through the shared `ConditionMatcher` service. The operator set and dynamic-variable set listed below therefore apply uniformly:

- **Operators**: `$eq`, `$ne`, `$gt`, `$gte`, `$lt`, `$lte`, `$in`, `$nin`, `$contains`, `$exists`, `$memberOf`.
- **Dynamic variables** resolved at evaluation time: `$organisation` / `$activeOrganisation`, `$userId` / `$user`, `$user.groups`, `$now`.

A schema authored with `{ "read": [{ "group": "public", "match": { "publishDate": { "$lte": "$now" } } }] }` returns the same object set from `GET /api/objects/{register}/{schema}` (list) and `GET /api/objects/{register}/{schema}/{id}` (find). List-vs-find drift caused by differing grammar is no longer possible.

#### Access that follows membership records (`$memberOf`)

Some apps scope their data by something that is not a Nextcloud organisation: an administration, a case team, a school, a project. Who belongs to it is a record in another schema. `$memberOf` admits an object when the value of one of its fields is in the set of values that the caller's rows in that membership schema hold.

```json
"authorization": {
  "read": [
    {
      "group": "shillinq_bookkeeper",
      "match": {
        "administrationId": {
          "$memberOf": {
            "schema": "administration-membership",
            "register": "shillinq",
            "property": "administrationId",
            "match": "userId",
            "where": { "role": { "$in": ["boekhouder", "controller"] } },
            "current": { "from": "validFrom", "until": "validUntil" }
          }
        }
      }
    }
  ]
}
```

| key | required | meaning |
|---|---|---|
| `schema` | yes | slug or id of the membership schema |
| `register` | no | slug or id of its register; default: the first register that holds the schema |
| `property` | yes | membership field whose values form the set; a list contributes each value |
| `match` | no, default `userId` | membership field that holds the caller's Nextcloud uid |
| `where` | no | literal filters on membership fields: a value (strict equality) or an operator object. No dynamic variables |
| `current` | no | `{ "from": <field>, "until": <field> }`; a row counts when `from` is empty or on or before today and `until` is empty or on or after today |

How it behaves:

- The set is resolved by `ConditionMatcher` into `$in`, so the list, its count and pages, the single-object check, property-level rules and deny rules all use the same set. The list predicate is in the SQL `WHERE`, so counts are exact.
- The membership rows are read without the membership schema's own RBAC and multitenancy, once per request for each caller and operand, capped at 500 rows.
- Everything that goes wrong denies: nobody signed in, a malformed operand (logged as a warning), a membership schema that cannot be found or read, a caller with no rows.
- Like every conditional rule on a field other than `_organisation`, a caller it admits is no longer held to the organisation filter on that schema. To keep both, add `"_organisation": "$organisation"` to the same `match`.
- Admins bypass RBAC and see every row, as with every other rule.

#### Access that follows a party relationship (`x-openregister-relationship-grants`)

A gemachtigde, a guardian or a parent company may see a record because of the relationship, not because somebody granted it per record. The schema whose records are party relationships declares which relationship types grant which verbs on the other party's records:

```json
"x-openregister-relationship-grants": {
  "types": {"gemachtigde": ["read"], "guardian": ["read", "update"]},
  "actsAs": ["self"],
  "recordRoles": ["aanvrager"],
  "fields": {"from": "fromContact", "to": "toContact", "type": "type", "start": "startDate", "end": "endDate"}
}
```

- The relationship record's `from` party receives the access; its `to` party owns the records. `fields` defaults to the property names of pipelinq's `relationship` schema.
- A record is the `to` party's when that party holds a current party link on it in one of `recordRoles`. Without `recordRoles`, only the party the record is filed against (the primary party) counts.
- A Nextcloud user acts for the `from` party when they hold a current user link on that party's own record in one of the `actsAs` roles. `actsAs` is required.
- The grant holds only inside the relationship's period, both days included. An ended or future-dated relationship grants nothing, and so does an unreadable date.
- It is resolved at every check and never written onto the records. It is asked after the rules and the role slot, so a deny still wins and a `private` object stays closed. `manage` cannot be granted.
- The scopes read names it: `source: relationship`, with the relationship record, its type, its ends and its period.
- Scope: a single record. List visibility does not follow a relationship yet.

### Own records and condition scopes (`@creator`, `conditions`)

A schema designer such as buildiq's access editor writes two shapes that are not native rules. OpenRegister reads both into native rules when it resolves a block (`AuthorizationBlock::normalise()`, called from `PermissionHandler::resolveAuthorization()`), so list queries, single reads and writes treat them alike. The stored block is never rewritten: the designer reads back what it saved.

- **`@creator` in an action's list** means "the object's owner". It is not a group and admits no group. The owner is admitted by the owner rule that applies to every object, so `"read": ["@creator"]` lets each user list and read only the records they created. `["@creator", "redactie"]` admits the owner and the group `redactie`.
- **`conditions.<action>`** holds `{ "field": "...", "operator": "equals", "value": ... }`, or a list of them. Each becomes `{ "group": "authenticated", "match": { "<field>": <value> } }` on that action, so every signed-in user may act on rows whose field equals the value. The value `@user.uid` means the caller's user id (`$userId`).

```json
{
  "read": ["@creator"],
  "conditions": {
    "read": { "field": "behandelaar", "operator": "equals", "value": "@user.uid" }
  }
}
```

With this block each user sees the records they created and the records whose `behandelaar` is them.

Only `equals` is read. A condition with another operator, without a field, with a value that is not a scalar, or with a literal that starts with `$` (which would be read as a native variable) is left out, so it admits nobody rather than everybody. A condition on a field the schema does not declare is kept, and the match emitter refuses it as it refuses any undeclared field.

`openregister.authorization.scopes` in the Nextcloud capabilities document (`GET /ocs/v2.php/cloud/capabilities`) lists `group`, `creator` and `condition`, so a client can tell this build enforces both shapes.

### An app declares object access; it does not guard it

When an app needs "only the people on this record may read it", it writes that rule into the schema's `authorization` block. It does not write a guard class that reads the object and decides in PHP. OpenRegister then enforces the rule on every path that reaches the data: the list (as SQL), the single-object read, the API, search, exports and MCP. An app-side guard only protects the screens that call it.

The declaration is the conditional rule grammar from the section above, keyed on the action:

- **Principals.** A rule names who it is for. That can be a Nextcloud group id, `authenticated` (anyone who is logged in), `public` (anyone, including anonymous callers) or a single account as `user:<uid>`. A plain string in the list grants that principal the action with no condition. Members of Nextcloud's `admin` group pass every rule.
- **`match`.** An object field and the value it must have for the rule to admit the caller. Every key in one `match` must hold. Two rules in the same list are alternatives.
- **Variables**, resolved for the caller at evaluation time:
  - `$userId` (or `$user`): the caller's Nextcloud uid.
  - `$user.groups`: the caller's group ids. Use `$in` when the field holds one group id, and `$contains` when the field holds a list of group ids (the rule admits the caller when the list and the caller's groups share at least one id). `$in` against a list field admits nobody.
  - `$organisation`: the caller's active organisation.
  - `$now`: the current time, for date windows.
- **`$contains`**: a list field holds the value, for example a list of assignees.

Example: a record that its assignee may read and update, and that anyone in its `assignees` list may read.

```json
{
  "authorization": {
    "read": [
      { "group": "authenticated", "match": { "assignee": "$userId" } },
      { "group": "authenticated", "match": { "assignees": { "$contains": "$userId" } } }
    ],
    "update": [
      { "group": "authenticated", "match": { "assignee": "$userId" } }
    ]
  }
}
```

A caller who matches neither rule gets nothing back from the list, and a 404 from the single-object read. To the app, that is an ordinary empty read. The administrator bypass is the `admin` group's, enforced by OpenRegister, not app code.

Example: a record that carries its own reader groups, so each row has its own group list (#1472).

```json
{
  "authorization": {
    "read": [
      { "group": "authenticated", "match": { "viewers": { "$contains": "$user.groups" } } }
    ]
  }
}
```

A member of a group in the record's `viewers` list reads it; a caller in none of those groups gets it neither from the list nor from the single-object read. Several list fields (owners, editors, viewers) are several rules.

The lists may also sit inside one object property. A dotted key reaches into it, for a record that keeps `permissions: { owners, editors, viewers }`:

```json
{
  "authorization": {
    "read": [
      { "group": "authenticated", "match": { "permissions.owners": { "$contains": "$user.groups" } } },
      { "group": "authenticated", "match": { "permissions.editors": { "$contains": "$user.groups" } } },
      { "group": "authenticated", "match": { "permissions.viewers": { "$contains": "$user.groups" } } }
    ]
  }
}
```

A dotted key works on a property of type `object` that is not a reference (`$ref`), up to eight segments deep, each made of letters, digits, `_` and `-`. The keys inside the object are written as stored (`permissions.viewerGroups`). Only these conditions are supported on a dotted key: a string or `null`, `$eq`, `$ne`, `$in` and `$nin` over strings, `$contains` and `$exists`. Values compare as JSON strings, so the number `5` does not equal `"5"`. A malformed path, or a path into a property that is not a plain object, is refused when the schema is saved. Any other condition on a dotted key matches no row, on the list and on the single-object read alike.

Example: a field's value decides who may read the row, for instance a note with confidentiality tiers (#2714). A mentor reads the two shared tiers, the author reads every tier of their own notes, and nobody else reads any.

```json
{
  "authorization": {
    "read": [
      { "group": "mentor", "match": { "confidentiality": { "$in": ["team-visible", "care-team-only"] } } },
      { "group": "authenticated", "match": { "authorId": "$userId" } }
    ]
  }
}
```

Every key in one rule's `match` must hold and the rule's group must hold, so one rule is the combination of a group and a field condition; the rules of one action are alternatives.

#### When the question cannot be decided (`onUndecidable`)

Sometimes OpenRegister cannot answer an access question at all. The usual cause is a schema with no rules of its own whose register cannot be read, so the rules it would inherit are unknown. The schema says what that means with `onUndecidable`:

- `closed` (the default when the key is absent): the question is refused, on the single-object read and on the list alike.
- `open`: the question is granted, and a warning is logged with the schema, the action, the caller, the object and what could not be resolved.

```json
{
  "authorization": {
    "onUndecidable": "closed"
  }
}
```

The key is a setting, not a rule. A block that holds nothing but `onUndecidable` still takes its rules from the register, exactly as an empty block does. Any value other than `closed` or `open` is refused when the schema is saved. `open` never widens a question that can be decided: once the rules resolve, they alone decide.

#### When an app still needs a guard of its own

Sometimes a rule genuinely can't be expressed in this grammar. In that case the app-side guard **must** carry a comment that names the declaration it tried and says why it could not work, for example which operator or variable was missing. Without that comment, the next reader can't tell a necessary guard from a duplicate of a rule the schema could have held, and a duplicate drifts out of step with the schema the moment either one changes. A guard with such a comment is a request for a platform feature. Raise it against OpenRegister so the guard can be removed once the feature lands.

#### A verb of your own that the block decides

An app may need a verb beside the canonical ones, for example dossiq's `handle` ("act on this case as its handler"), narrower than `update`. A schema can only name a verb some app declares in the permission catalogue (`PermissionsDeclaringEvent`). A declared verb is normally the app's to decide: it votes on it through `CustomScopeEvaluatingEvent`, and a declared verb nobody votes on is refused.

When the rule is expressible in the block, declare the verb with `rulesDecide` and write the rule in the block instead of a listener:

```php
$event->addVerb(declaration: new PermissionVerb(verb: 'handle', app: 'dossiq', description: 'Act on a case as its handler.', rulesDecide: true));
```

```json
"authorization": { "handle": [ { "group": "authenticated", "match": { "assignee": "$userId" } } ] }
```

OpenRegister then answers `handle` from the block exactly as it answers `update`: administrators pass, the `match` decides, and `onUndecidable` applies. A listener vote, if one comes, still wins.

### Disabling public-group inheritance for authenticated users (`inheritFromPublic`)

By default, authenticated users qualify for any rule that targets the `public`
group — they inherit at least the rights of an anonymous visitor. This is
convenient for most schemas, but it gets in the way of two patterns:

1. **Privacy-strict schemas** where authentication is meant to be a strict
   gate, not a superset of public access. For example: a schema where the
   public group can only see redacted/anonymised rows via a conditional
   rule, but logged-in users should be channelled through a different
   curated view rather than seeing the same redacted set.
2. **Tiered visibility flows** where a public catalogue uses a date-windowed
   `match` (e.g. `publishedAt $lte $now`) and a separate authenticated
   curated view uses its own group rule. With public inheritance on, the
   authenticated view leaks the public catalogue rows.

The optional `inheritFromPublic` boolean on the authorization block of a
schema or register lets a tenant opt out of the inherit-from-public
behaviour. When `false`, authenticated users no longer qualify for `public`
rules on that schema/register; they must qualify via their own group
memberships. Anonymous users are unaffected — the flag does not change
what an unauthenticated visitor sees.

#### Cascade

The effective value is resolved per schema, walking the cascade until the
first explicitly-set value is found:

1. The schema's own `authorization.inheritFromPublic`.
2. The parent register's `authorization.inheritFromPublic`.
3. The tenant-wide IAppConfig key `openregister.rbac.inherit_from_public_default`
   (read via `IAppConfig::getValueBool`, which accepts `true`/`false`/`"true"`/
   `"false"`/`"1"`/`"0"`/`1`/`0` at the storage layer).
4. Hard-coded `true` (preserves pre-change behaviour).

**Strict-boolean check at schema and register levels.** Steps 1 and 2 require
the stored value to be a literal `true` or `false` — anything else (string
forms, integers, mistyped JSON) is rejected as "unset" and the cascade
falls through, with a warning logged. This closes a foot-gun where a seed
write or migration that bypasses the schema validator could store the
string `"false"` and silently invert the gate (`(bool) "false"` is `true`).
Always store real JSON booleans on schema/register `authorization` blocks.
The IAppConfig layer keeps its broader tolerance because the `occ` /
operator surface intentionally accepts those forms.

`null` at any level is treated as "unset" — the cascade falls through to
the next level. The first explicit boolean wins; a schema that sets the
flag overrides its register and the tenant default.

The tenant default can be flipped from the OpenRegister settings UI under
**RBAC Configuration → Authenticated users inherit `public` group rights
(default)**, or via `occ config:app:set openregister rbac.inherit_from_public_default --value=false --type=boolean`.

#### Four-state matrix

For a schema with `read: [{ "group": "public", "match": <m> }]`:

| User              | `inheritFromPublic` | Result                                                                |
|-------------------|---------------------|-----------------------------------------------------------------------|
| anonymous         | `true` (default)    | granted when `<m>` matches (pre-change behaviour)                      |
| anonymous         | `false`             | granted when `<m>` matches — anonymous users are unaffected            |
| authenticated     | `true` (default)    | granted when `<m>` matches (authenticated user inherits public)        |
| authenticated     | `false`             | denied unless the user qualifies via another rule (own group / owner / admin) |

Owner-shortcut and admin-bypass paths are unaffected by the flag — an
object's owner and any user in the `admin` group always have access
regardless of `inheritFromPublic`.

The PHP-side per-object check (`PermissionHandler::hasPermission`) and the
SQL-side listing filter (`MagicRbacHandler::applyRbacFilters` /
`buildRbacConditionsSql`) both honour the flag identically; per-object
checks and listing membership cannot drift.

#### Worked example: a publication-style schema with a curated authenticated view

A `publication` schema needs to be visible to anonymous visitors only after
its `publishedAt` timestamp, but logged-in editors should see the curated
in-progress queue (which is a different rule) instead of the public-time
window. Authenticated users without `editors` membership should see
**nothing** — they should not inherit the public window.

```json
{
  "authorization": {
    "inheritFromPublic": false,
    "read": [
      { "group": "public",  "match": { "publishedAt": { "$lte": "$now" } } },
      { "group": "editors", "match": { "status":      { "$in": ["draft", "review"] } } }
    ]
  }
}
```

Behaviour:

- An anonymous visitor sees rows where `publishedAt <= now` (public match
  applies; the flag does not affect anonymous users).
- An `editors` member sees rows where `status` is `draft` or `review` (their
  group rule applies). They do NOT inherit the public time-window because
  `inheritFromPublic` is `false`.
- A logged-in user who is not in `editors` sees nothing on this schema.
  They have no qualifying rule, and the flag prevents them from falling
  back to the public match.
- An owner of a row sees it via the owner shortcut, regardless of the flag.

If the same schema were authored with `inheritFromPublic: true` (or the
field omitted), the third case would change: the non-`editors` logged-in
user would inherit the public window and see the same rows the anonymous
visitor sees.

#### When to reach for `'authenticated'` instead of `'public'`

`inheritFromPublic` governs the `public` group only. The simple-string
rule `'authenticated'` is a separate construct — it grants access to any
logged-in user, independent of the flag. If you want "any logged-in user,
no group filtering, regardless of `inheritFromPublic`", use
`{ "read": ["authenticated"] }` rather than relying on public-inheritance.

`authenticated` keeps the organisation filter on. A non-admin reading a schema
whose own rule is `{ "read": ["authenticated"] }` sees the rows of their active
organisation only, and never rows that have no organisation: those are visible to
admins alone. If such rows should be visible to members, give them an
organisation (rows written by seeders, repair steps or example loaders often lack
one); do not widen the rule.

### Property-Level Authorization

In addition to the schema- and object-level rules above, individual properties can carry their own `authorization` block with conditional rules. This is covered in depth in [Property Authorization](./property-authorization.md); this section is a short map into that feature.

Property-level rules support the same grammar as schema-level (listed above):

- **Group checks** — the same groups used at schema level (including `"public"`).
- **`match` conditions** on the object, with the operators listed above.
- **Dynamic variables** — the same set listed above.

Example — a `publishedAt` field that is only visible after its own timestamp:

```json
{
  "publishedAt": {
    "type": "string",
    "format": "date-time",
    "authorization": {
      "read": [
        { "group": "public", "match": { "publishedAt": { "$lte": "$now" } } }
      ]
    }
  }
}
```

Example — internal notes scoped to the owning organisation:

```json
{
  "interneAantekening": {
    "type": "string",
    "authorization": {
      "read":   [{ "group": "public",  "match": { "_organisation": "$organisation" } }],
      "update": [{ "group": "editors", "match": { "_organisation": "$organisation" } }]
    }
  }
}
```

Reads that fail property authorization strip the field from the response; writes that fail produce a validation error rather than a silent drop. Schemas with no `authorization` blocks on any property skip property-RBAC evaluation entirely.

See [Property Authorization](./property-authorization.md) for the full operator catalogue, variable reference, edge cases, and more examples.

### RBAC Configuration

RBAC can be configured in Nextcloud app settings:

```json
{
  "enabled": true,
  "adminOverride": true,
  "inheritFromPublicDefault": true
}
```

- **`enabled`**: Master switch for RBAC system
- **`adminOverride`**: Allow users in 'admin' group to bypass all RBAC checks
- **`inheritFromPublicDefault`**: Tenant-wide default for the schema-level
  `inheritFromPublic` flag. When `true` (default), authenticated users
  qualify for `public` rules on any schema that does not explicitly set
  the flag. When `false`, authenticated users must qualify via their own
  group memberships unless a schema or register opts back in. Persisted
  to the IAppConfig key `openregister.rbac.inherit_from_public_default`.
  See
  [Disabling public-group inheritance for authenticated users](#disabling-public-group-inheritance-for-authenticated-users-inheritfrompublic).

### Performance Optimizations

1. **Lazy Group Loading**
   - User groups are only fetched when RBAC is enabled
   - Results are cached within the request lifecycle

2. **Admin Fast Path**
   - Admin users bypass permission checks entirely when override is enabled
   - Reduces database queries for administrative operations

3. **Query-Level Filtering**
   - RBAC filters are applied at the database query level
   - Prevents loading unauthorized objects into memory

4. **Authorization Config Caching**
   - Schema authorization configs are cached with schema entities
   - Reduces redundant JSON parsing

5. **Exception Priority Indexing**
   - Database index on `priority` field for fast exception sorting
   - Composite index on `(subject_type, subject_id, action, active)` for fast matching

### Integration Points

#### 1. ObjectEntityMapper
- Applies RBAC filters to all object queries via `findAll()`, `find()`, `count()`
- Respects `rbac` parameter (default: true)

#### 2. MagicMapper (Dynamic Tables)
- Uses `MagicRbacHandler` for schema-specific table filtering
- Consistent security across schema-generated tables

#### 3. Solr Search
- RBAC filtering applied via `applyAdditionalFilters()` in `GuzzleSolrService`
- Currently logs RBAC application but full implementation pending

#### 4. API Controllers
- RBAC checks in `ObjectsController`, `RegistersController`, `SchemasController`
- Validates permissions before CRUD operations

### Best Practices

1. **Use Schema-Level Authorization**
   - Define authorization at the schema level for consistency
   - Only override at object level when necessary

2. **Leverage Group-Based Permissions**
   - Use Nextcloud groups for role management
   - Avoid user-specific permissions unless absolutely required

3. **Authorization Exceptions as Last Resort**
   - Use exceptions sparingly for edge cases
   - Document the reason for each exception
   - Set appropriate priorities to avoid conflicts

4. **Test Permission Scenarios**
   - Test unauthenticated access
   - Test group membership changes
   - Test admin override behavior
   - Test exception priority resolution

5. **Monitor Authorization Exceptions**
   - Regularly audit active exceptions
   - Deactivate or delete obsolete exceptions
   - Review exception conflicts (overlapping priorities)

### Debugging & Monitoring

#### Enable Debug Logging

```php
// In GuzzleSolrService
$this->logger->debug('[SOLR] RBAC filtering applied');

// In MagicRbacHandler
$this->logger->debug('Applying RBAC filters', [
    'user_id' => $userId,
    'user_groups' => $userGroups,
    'schema_uuid' => $schema->getUuid()
]);
```

#### Check Authorization Config

```bash
# Query schema authorization
docker exec -u 33 master-nextcloud-1 php -r "
\$schema = \OC::$server->get(\OCA\OpenRegister\Db\SchemaMapper::class)->find(1);
var_dump(\$schema->getAuthorization());
"
```

#### Query Authorization Exceptions

```bash
# List active exceptions
docker exec -it master-database-mysql-1 mysql -u nextcloud -pnextcloud nextcloud -e "
SELECT type, subject_type, subject_id, action, priority, description 
FROM oc_openregister_authorization_exceptions 
WHERE active = 1 
ORDER BY priority DESC;
"
```

### Security Considerations

1. **Default Deny**
   - When authorization is configured, default behavior is to deny access
   - Explicitly configure 'public' in read permissions for public access

2. **Admin Override**
   - Admin override can be disabled for high-security environments
   - When disabled, even admins must have explicit permissions

3. **Authorization Inheritance**
   - Objects inherit authorization from schemas
   - Object-level overrides take precedence

4. **Exception Priority**
   - Exclusions should have higher priority than inclusions to ensure security
   - Use priority > 50 for security-critical exclusions

5. **Unauthenticated Access**
   - Unauthenticated users only see objects with 'public' in read permissions
   - Fallback to published object filtering can be enabled (currently disabled)

## Restricting OpenRegister to a user group

Nextcloud administrators can limit OpenRegister to specific groups via **Apps → OpenRegister → Limit to groups** (or `occ app:enable openregister --groups <group>`). Because Nextcloud gates app routes by `IAppManager::isEnabledForUser()`, this blocks **every non-public route** for any user outside those groups — including admins who are not members, and other apps calling OpenRegister on a user's behalf. Only routes marked `#[PublicPage]` bypass the restriction.

OpenRegister is a data platform whose register, schema, and object **read** endpoints are consumed by other apps for all users. To keep those reachable while limiting **management** to the restriction group, the read surface is public-by-route and write/management endpoints are not:

| Operation | Route visibility | Behaviour under app-group restriction |
|-----------|------------------|----------------------------------------|
| Read registers / schemas / objects (`index`, `show`) | `#[PublicPage]` | Reachable by all users (and consuming apps), in or out of the group |
| Create / update / delete registers & schemas | not public | Blocked for users outside the group (and additionally gated to admin / manage-permission) |

**Anonymous access to the public read endpoints is limited to *published* resources.** A register or schema is only returned to an unauthenticated caller when its `published` field is set and it has not been depublished; an anonymous request for an unpublished register/schema returns `401`. Authenticated users are unaffected and continue to receive results scoped by the RBAC rules described above. Object reads remain governed by `ObjectService` / `PermissionHandler` regardless of the resolved identity.

Net effect: group-restricting OpenRegister hides the management UI and write operations from non-group users while leaving the consumed read APIs (and published catalogue data) available. See also the register/schema write-authorization rules below and in `RegistersController` / `SchemasController`.

## Authorization Exceptions

The Authorization Exception System provides a flexible way to override the standard Role-Based Access Control (RBAC) system. It allows for fine-grained control over permissions by defining specific inclusions and exclusions that take precedence over normal authorization rules.

### Exception Types

1. **Inclusions**: Grant additional permissions to users or groups that they wouldn't normally have
2. **Exclusions**: Deny permissions to users or groups even if they would normally have access through RBAC

### Subject Types

- **User**: Exceptions that apply to specific individual users
- **Group**: Exceptions that apply to all members of a specific group

### Priority System

Authorization exceptions use a priority system to resolve conflicts:

1. **Exclusions** (highest priority) - Always deny access if applicable
2. **Inclusions** (medium priority) - Grant access if no exclusions apply  
3. **Normal RBAC** (lowest priority) - Default system behavior

Within each type, exceptions with higher numerical priority values take precedence.

### Database Schema

The `oc_openregister_authorization_exceptions` table stores authorization exceptions with the following key fields:

- `type`: 'inclusion' or 'exclusion'
- `subject_type`: 'user' or 'group'  
- `subject_id`: The actual user ID or group ID
- `action`: CRUD operation ('create', 'read', 'update', 'delete')
- `schema_uuid`: Optional - limits exception to specific schema
- `register_uuid`: Optional - limits exception to specific register
- `organization_uuid`: Optional - limits exception to specific organization
- `priority`: Integer priority for conflict resolution
- `active`: Boolean to enable/disable exceptions
- `description`: Human-readable description

### Usage Examples

#### Example 1: Group Cross-Organization Access

Allow users in the 'ambtenaar' group to read 'gebruik' objects from all organizations:

```php
$exception = new AuthorizationException();
$exception->setType(AuthorizationException::TYPE_INCLUSION);
$exception->setSubjectType(AuthorizationException::SUBJECT_TYPE_GROUP);
$exception->setSubjectId('ambtenaar');
$exception->setAction(AuthorizationException::ACTION_READ);
$exception->setSchemaUuid('gebruik-schema-uuid');
$exception->setPriority(20); // High priority to override multi-tenancy
$exception->setDescription('Allow ambtenaar group to read gebruik objects from all organizations');

$authService->createException(/* parameters */);
```

#### Example 2: User Exclusion

Deny a specific user update access despite group membership:

```php
$exception = new AuthorizationException();
$exception->setType(AuthorizationException::TYPE_EXCLUSION);
$exception->setSubjectType(AuthorizationException::SUBJECT_TYPE_USER);
$exception->setSubjectId('problematic-user');
$exception->setAction(AuthorizationException::ACTION_UPDATE);
$exception->setSchemaUuid('sensitive-schema-uuid');
$exception->setPriority(15);
$exception->setDescription('Deny user update access due to security concerns');
```

### API Usage

#### Creating Exceptions

```bash
# Create user inclusion
curl -X POST http://localhost/index.php/apps/openregister/api/authorization-exceptions \
  -u 'admin:admin' \
  -H 'Content-Type: application/json' \
  -H 'OCS-APIREQUEST: true' \
  -d '{
    "type": "inclusion",
    "subject_type": "user",
    "subject_id": "special-user",
    "action": "read",
    "schema_uuid": "confidential-schema-uuid",
    "priority": 10,
    "description": "Allow special user to read confidential data"
  }'
```

#### Listing Exceptions

```bash
# List all exceptions
curl http://localhost/index.php/apps/openregister/api/authorization-exceptions \
  -u 'admin:admin' \
  -H 'OCS-APIREQUEST: true'

# Filter by criteria
curl 'http://localhost/index.php/apps/openregister/api/authorization-exceptions?type=inclusion&active=true' \
  -u 'admin:admin' \
  -H 'OCS-APIREQUEST: true'
```

### Integration with RBAC

The authorization exception system integrates seamlessly with the existing RBAC system:

1. **Query Level**: The `ObjectEntityMapper::applyRbacFilters()` method checks for exceptions before applying normal RBAC rules
2. **Object Level**: The `ObjectEntityMapper::checkObjectPermission()` method evaluates exceptions first, then falls back to standard permission checks
3. **Evaluation Order**: Exclusions → Inclusions → Normal RBAC → Object ownership → Publication status

### Best Practices

#### 1. Use Specific Scope

Always limit exceptions to the most specific scope possible:

```php
// Good - specific to schema and organization
$exception->setSchemaUuid('specific-schema');
$exception->setOrganizationUuid('specific-org');

// Avoid - too broad, affects everything
// (leaving schema_uuid and organization_uuid as null)
```

#### 2. Set Appropriate Priorities

Use priority levels consistently:

- **1-10**: Low priority inclusions
- **11-20**: Medium priority inclusions  
- **21-30**: High priority inclusions
- **31-40**: Low priority exclusions
- **41-50**: Medium priority exclusions
- **51+**: High priority exclusions

#### 3. Document Exceptions

Always provide clear descriptions explaining why the exception exists:

```php
$exception->setDescription('Allow support team to read customer data for troubleshooting purposes - ticket #12345');
```

#### 4. Regular Audits

Regularly review authorization exceptions to ensure they're still needed:

```php
// Find old exceptions
$oldExceptions = $mapper->findByCriteria([
    'created_at' => '<' . (new DateTime('-6 months'))->format('Y-m-d'),
    'active' => true
]);
```

### Troubleshooting

#### Exception Not Working

1. Check if exception is active:
   ```php
   $exception = $mapper->findByUuid($uuid);
   var_dump($exception->getActive());
   ```

2. Verify priority is high enough:
   ```php
   $exceptions = $service->getUserExceptions($userId);
   usort($exceptions, fn($a, $b) => $b->getPriority() <=> $a->getPriority());
   ```

3. Check scope matching:
   ```php
   $result = $exception->matches($subjectType, $subjectId, $action, $schemaUuid);
   ```

### Security Considerations

1. **Audit Trail**: All exception creation/modification is logged with user information
2. **Admin Only**: Only administrators should create/modify authorization exceptions
3. **Regular Review**: Exceptions should be reviewed quarterly to ensure they're still appropriate
4. **Principle of Least Privilege**: Use the most restrictive scope possible for each exception

### Future Enhancements

1. **Audit Logging**
   - Log all authorization decisions
   - Track permission changes over time

2. **Permission Testing Tool**
   - UI for testing user permissions
   - Visualize effective permissions for users/groups

3. **RBAC Analytics**
   - Permission usage statistics
   - Identify over-privileged users
   - Suggest permission optimizations

