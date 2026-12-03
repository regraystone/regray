# Regray: Production ERD (PostgreSQL)

This replaces the first draft. The database today only holds authentication, sessions, roles and permissions (the migrations). Everything else is mock data under `resources/js/data`, so those diagrams are **planned** schema. The repo targets **PostgreSQL** (`DB_CONNECTION=pgsql`), so the design uses `timestamptz`, partial unique indexes and CHECK constraints.

| Diagram                    | Status                                                                                                                                                     |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1. Auth, access and audit  | **Implemented** (Fortify, Spatie permission) and left exactly as it is. Only two new tables connect to it: `audit_logs` and `user_profiles` (clients only) |
| 2. Stone catalog           | Planned                                                                                                                                                    |
| 3. Portfolio and services  | Planned                                                                                                                                                    |
| 4. Inquiries               | Planned                                                                                                                                                    |
| 5. Messaging and schedules | Planned                                                                                                                                                    |

Not modeled yet on purpose: invoices. Quotations, job orders and receipts are files on the inquiry (`inquiry_files.document_type`), the quoted total and revision are columns of `inquiries`, and payments are a ledger (`payment_transactions`) beside accounting's hand-set payment status.

Not stored in the database on purpose: the inquiry draft (browser localStorage). Framework tables with no relations: `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`, `notifications`.

---

## Conventions applied to every table

- **Reading the diagrams.** A column is `NOT NULL` unless its comment starts with `null`. Every `id` is a `bigint` identity. Every timestamp in a new table is `timestamptz`, stored in UTC. The existing tables (`users`, `sessions`, Spatie) keep the column types they already have. Mermaid only shows PK, FK and UK, so indexes and CHECK rules are listed under each diagram.
- **Status fields** are `varchar(20)` with a CHECK listing the allowed values, mapped to a PHP backed enum. This avoids Postgres enum types, which are painful to alter.
- **Soft deletes** (`deleted_at`) on catalogs, projects, services, messages and uploaded files, so history keeps pointing at rows that were retired. Uniqueness on soft-deletable tables uses a **partial unique index** `WHERE deleted_at IS NULL`. Records that are never deleted: inquiries, status history, audit logs.
- **Foreign keys** are always declared with an explicit action: `CASCADE` for children a parent owns, `RESTRICT` for anything history depends on, `SET NULL` for "who did it" columns.
- **Files** are stored as `disk` + `path` (never a full URL), with original name, MIME type and size.
- **Normal form.** No JSON in business tables. The only JSON is `audit_logs` (an immutable log) and Laravel's own `notifications`. One deliberate exception: `stones.origin` is a free text field, so a stone with two origins is written as "Brazil, India".
- **Naming.** Plural snake_case tables, `{entity}_id` foreign keys, pivot tables named by the two singulars in alphabetical order, `sort_order` for display order, `is_` for booleans.

---

## 1. Auth, access and audit (implemented, untouched)

Roles come from `App\Enums\Role` (client, admin, owner, marketing, sales, accounting, technical, logistics) and permissions from `App\Enums\Permission`. The `users`, `sessions` and Spatie tables stay exactly as they are today: no new columns, no new indexes, no changed foreign keys. New tables may point at `users`, but `users` is never altered. A client's contact details live in the new one-to-one `user_profiles` table, which exists **only for users with the `client` role**.

```mermaid
erDiagram
    users {
        bigint id PK
        varchar(255) name
        varchar(255) email UK
        timestamp email_verified_at "null"
        varchar(255) password
        varchar(100) remember_token "null"
        text two_factor_secret "null, encrypted cast"
        text two_factor_recovery_codes "null, encrypted cast"
        timestamp two_factor_confirmed_at "null"
        timestamp created_at "null"
        timestamp updated_at "null"
    }
    user_profiles {
        bigint user_id PK, FK "cascade, client only"
        varchar(30) phone
        varchar(150) company "null"
        varchar(255) address
        varchar(255) avatar_path "null"
        timestamptz created_at
        timestamptz updated_at
    }
    sessions {
        varchar(255) id PK
        bigint user_id "null, indexed, no foreign key"
        varchar(45) ip_address "null"
        text user_agent "null"
        text payload
        int last_activity
    }
    roles {
        bigint id PK
        varchar(255) name "unique with guard_name"
        varchar(255) guard_name
        timestamptz created_at
        timestamptz updated_at
    }
    permissions {
        bigint id PK
        varchar(255) name "unique with guard_name"
        varchar(255) guard_name
        timestamptz created_at
        timestamptz updated_at
    }
    model_has_roles {
        bigint role_id PK, FK
        varchar(255) model_type PK "App Models User"
        bigint model_id PK "points to users.id"
    }
    model_has_permissions {
        bigint permission_id PK, FK
        varchar(255) model_type PK "App Models User"
        bigint model_id PK "points to users.id"
    }
    role_has_permissions {
        bigint permission_id PK, FK
        bigint role_id PK, FK
    }
    clients {
        bigint id PK
        varchar(10) kind "platform, direct"
        bigint user_id FK "null, UK, restrict, set exactly for platform"
        varchar(150) full_name
        varchar(150) company "null"
        varchar(255) address "null"
        bigint created_by FK "null, set null, staff who took a direct client down"
        timestamptz created_at
        timestamptz updated_at
    }
    client_contacts {
        bigint id PK
        bigint client_id FK "cascade"
        varchar(10) kind "phone, viber, whatsapp, email"
        varchar(255) value "normalised"
        timestamptz created_at
    }
    audit_logs {
        bigint id PK
        bigint user_id FK "null, set null, the actor"
        varchar(50) event "created, updated, deleted, status_changed"
        varchar(100) auditable_type
        bigint auditable_id
        jsonb old_values "null"
        jsonb new_values "null"
        varchar(45) ip_address "null"
        varchar(255) user_agent "null"
        timestamptz created_at
    }

    users ||--o| user_profiles : "client has"
    users |o--o| clients : "is, as a platform client"
    clients ||--o{ client_contacts : "is reached at"
    users |o--o{ sessions : "has"
    users ||--o{ model_has_roles : "is assigned"
    roles ||--o{ model_has_roles : "given to"
    users ||--o{ model_has_permissions : "direct grants"
    permissions ||--o{ model_has_permissions : "given to"
    roles ||--o{ role_has_permissions : "holds"
    permissions ||--o{ role_has_permissions : "granted by"
    users |o--o{ audit_logs : "performs"
```

| Table             | Indexes and rules                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| ----------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `users`           | Unchanged. Not altered by this design. A client is simply a user with the `client` role.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| `user_profiles`   | Primary key and foreign key are the same column, so a user has at most one profile. FK `user_id` `CASCADE`. **Clients with an account only**: staff and admins never get a row, and neither does a direct (walk-in) client, who has no account (their details are on `clients` and `client_contacts`). A foreign key cannot say that, so the code that creates the profile (registration) checks the `client` role, the same way `inquiries.client_id` is validated. `phone` and `address` are required because every client has them; `company` is optional (a private client may have none).               |
| `clients`         | Every client the studio works for. CHECK `kind IN ('platform','direct')`: **`platform`** has a Regray account, **`direct`** has none and is shown as "Direct (walk-in)". `platform` if and only if `user_id` is set is the app's rule, not a CHECK. Unique `user_id` (`RESTRICT`): an account has one record at most, made the first time it is needed (`ClientService::findOrCreateForUser()`, when the client or staff open an inquiry for it). Index `kind`. Two records are never merged.                                                                                                                |
| `client_contacts` | A direct client's phone, Viber, WhatsApp and email, one row each; a platform client's are on their account. A direct client always has a phone number (the app requires one); the rest are optional. CHECK `kind IN ('phone','viber','whatsapp','email')`. `value` is stored normalised by the app (an email trimmed and lowercased, a number without spaces, dashes, dots or brackets). **Unique `(kind, value)`** (`idx_client_contacts_once`): a contact belongs to one client, and taking down a walk-in whose contact is already on file offers that client instead of a second one. Index `client_id`. |
| `sessions`        | Unchanged (existing indexes on `user_id` and `last_activity`, no foreign key).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| `audit_logs`      | Index `(auditable_type, auditable_id)`, index `(user_id, created_at)`, index `created_at`. Append only: no update or delete from the app.                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Spatie tables     | Unchanged, including their composite primary keys. Do not add columns.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |

---

## 2. Stone catalog

Every product belongs to exactly one brand: `stones.brand_id` and `furniture.brand_id` are required and `RESTRICT`, so a brand with products cannot be removed. Slugs stay globally unique; a product is scoped to its brand in the route lookup (`/brands/{brand}/stones/{stone}`, `/brands/{brand}/furniture/{furniture}`), not by its slug. `brands` is created before `stones` for this. `projects.brand_id` is separate and optional (section 3).

The catalogue has three levels: seven `stone_types` (Patagonia Quartzite, Quartzite, Marble, Onyx, Travertine, Granite and Monumental), individual named `stones`, and their `stone_images`. Description, origin, applications, care tips and finishes belong to the stone type and are shared by its stones. The stone type's thumbnail is retained; each individual stone has its own thumbnail and recommendation flag, and its own slabs: `stone_variants`, each a size at a thickness (Cosmic Black comes in 3.15 x 1.98 m at 20 mm and 30 mm, but in 60 x 120 cm only at 20 mm). Sizes and thicknesses are shared rows of `sizes` and `thicknesses`, each with its unit, so one 20 mm or 160 x 320 cm is one row however many stones come in it. A variant's size is NULL for a stone sold without set sizes (Monumental's crazy-cut irregular pieces), whose `stones.size_note` says how big the pieces run ("Diameter 15–40 cm"). `stone_variants` replaced the first `stone_thickness` and `size_stone` pivots, which could only say a stone came in a size and a thickness, not which together.

The 73 stone entries in `data/stones.php` seed the individual stones, with one gallery image each. Each stone type has a pool of sizes and thicknesses (`data/stones.php`); StoneSeeder gives each stone a deterministic share of both and pairs them partially, so some sizes come in every thickness the stone lists and others in only some, and every thickness is in some slab. Regray's measured slab sizes (`data/stone_specs.php`, height x length in metres) are added first, in every one of the stone's thicknesses; Monumental's crazy-cut stones (no set size, 2, 3 and 4 cm) and its Warm Beige Granite list fixed slabs instead. Recommendation flags initially inherit their category's former values. A duplicate name would be qualified with its type in brackets, and its slug with the type's slug, to preserve global name and slug uniqueness; the seed data has none.

```mermaid
erDiagram
    brands {
        bigint id PK
        varchar(100) slug UK
        varchar(150) name
        varchar(255) logo_path
        varchar(255) thumbnail_path "null"
        varchar(120) tagline "null"
        text description "null"
        varchar(255) website_url "null"
        boolean is_active
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
    }
    furniture {
        bigint id PK
        bigint brand_id FK "restrict"
        varchar(100) slug UK
        varchar(150) name
        text description "null"
        varchar(255) thumbnail_path "null"
        bigint furniture_type_id FK "restrict"
        boolean is_active
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
    }
    furniture_types {
        bigint id PK
        varchar(100) slug UK
        varchar(100) name UK
        smallint sort_order
        boolean is_active
        timestamptz created_at
        timestamptz updated_at
    }
    saved_furniture {
        bigint user_id PK, FK "cascade"
        bigint furniture_id PK, FK "cascade"
        timestamptz created_at
    }
    stone_types {
        bigint id PK
        varchar(100) slug UK "partial unique, not deleted"
        varchar(150) name UK "partial unique, not deleted"
        varchar(255) thumbnail_path
        text description
        boolean is_active
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
        timestamptz deleted_at "null"
    }
    stones {
        bigint id PK
        bigint brand_id FK "restrict"
        bigint stone_type_id FK "restrict"
        varchar(100) slug UK "partial unique, not deleted"
        varchar(150) name UK "partial unique, not deleted"
        varchar(255) thumbnail_path
        varchar(255) origin "for example Brazil, India"
        varchar(100) size_note "null, how big pieces run without set sizes"
        boolean recommended
        boolean is_active
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
        timestamptz deleted_at "null"
    }
    sizes {
        bigint id PK
        decimal(8_2) width "positive"
        decimal(8_2) length "positive"
        varchar(5) unit "cm, m, in or ft"
        smallint sort_order "by unit, metric first"
    }
    thicknesses {
        bigint id PK
        decimal(6_2) value "positive"
        varchar(5) unit "mm, cm or in"
        smallint sort_order "by unit, metric first"
    }
    stone_variants {
        bigint id PK
        bigint stone_id FK "cascade"
        bigint size_id FK "null without set sizes, restrict"
        bigint thickness_id FK "restrict"
        smallint sort_order
    }
    stone_images {
        bigint id PK
        bigint stone_id FK "cascade"
        varchar(255) path
        varchar(255) alt_text "null"
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
    }
    applications {
        bigint id PK
        varchar(150) name UK
        timestamptz created_at
        timestamptz updated_at
    }
    application_stone_type {
        bigint stone_type_id PK, FK "cascade"
        bigint application_id PK, FK "restrict"
        smallint sort_order
    }
    care_tips {
        bigint id PK
        varchar(255) tip UK
        timestamptz created_at
        timestamptz updated_at
    }
    care_tip_stone_type {
        bigint stone_type_id PK, FK "cascade"
        bigint care_tip_id PK, FK "restrict"
        smallint sort_order
    }
    finishes {
        bigint id PK
        varchar(50) name UK
        boolean is_advisory "the Advise me option"
        varchar(255) thumbnail_path "null, its picture card"
        boolean is_active
        smallint sort_order
    }
    finish_stone_type {
        bigint stone_type_id PK, FK "cascade"
        bigint finish_id PK, FK "restrict"
        smallint sort_order
    }
    saved_stones {
        bigint user_id PK, FK "cascade"
        bigint stone_id PK, FK "cascade, individual stone"
        timestamptz created_at
    }
    users {
        bigint id PK
    }

    brands ||--o{ stones : "sells"
    brands ||--o{ furniture : "sells"
    users ||--o{ saved_furniture : "saves"
    furniture ||--o{ saved_furniture : "saved by"
    furniture_types ||--o{ furniture : "types"
    stone_types ||--o{ stones : "types"
    stones ||--o{ stone_images : "has gallery"
    stones ||--o{ stone_variants : "comes in"
    sizes |o--o{ stone_variants : "sized"
    thicknesses ||--o{ stone_variants : "cut""
    stone_types ||--o{ application_stone_type : "suited to"
    applications ||--o{ application_stone_type : "applies to"
    stone_types ||--o{ care_tip_stone_type : "cared for with"
    care_tips ||--o{ care_tip_stone_type : "advised for"
    stone_types ||--o{ finish_stone_type : "available in"
    finishes ||--o{ finish_stone_type : "offered on"
    users ||--o{ saved_stones : "saves"
    stones ||--o{ saved_stones : "saved by"
```

| Table                                                                                         | Indexes and rules                                                                                                                                                                                                                                                                                                                                                           |
| --------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `stone_types`                                                                                 | Partial unique `lower(slug)` and `lower(name)` where `deleted_at IS NULL`, named `idx_stone_types_*`. Index `(is_active, sort_order)`.                                                                                                                                                                                                                                      |
| `stones`                                                                                      | Partial unique `lower(slug)` and `lower(name)` where `deleted_at IS NULL`. Index `(is_active, sort_order)` and `stone_type_id`. Category deletion is restricted while stones refer to it. Its sizes and thicknesses are its `stone_variants`' (`Stone::sizes()`, `Stone::thicknesses()`, each row once: count the rows read, since COUNT(*) counts every slab).             |
| `sizes`, `thicknesses`                                                                        | Unique `(width, length, unit)` and `(value, unit)`. CHECK each number `> 0` and `unit IN` its enum (`SizeUnit`: cm, m, in, ft; `ThicknessUnit`: mm, cm, in). A label writes the numbers without trailing zeros ("160 x 320 cm", "0.75 in"); a filter link names one by its key ("160x320-cm", "0.75-in").                                                                   |
| `stone_variants`                                                                              | **Unique `(stone_id, size_id, thickness_id)` `NULLS NOT DISTINCT`** (`idx_stone_variants_unique`), so (no size, 2 cm) is listed once. Index `size_id` and `thickness_id`. Deleting a size or thickness a variant uses is restricted; deleting the stone takes its variants. The brand collection's size and thickness filters match a stone only when one variant has both. |
| `stone_images`                                                                                | Unique `(stone_id, sort_order)`.                                                                                                                                                                                                                                                                                                                                            |
| Pivots (`application_stone_type`, `care_tip_stone_type`, `finish_stone_type`, `saved_stones`) | Composite primary key as shown, plus a reverse index on the second column (`application_id`, `care_tip_id`, `finish_id`, `stone_id`). Shared facts refer to categories; saved stones refer to individual stones.                                                                                                                                                            |
| `finishes`                                                                                    | Unique `lower(name)`. Seed it from the current list (Leather, Honed, Polished, Advise me). Never hard delete a row an inquiry used: set `is_active = false`. Edge profiles are not tied to stones, so they are defined in the inquiries diagram.                                                                                                                            |

**Furniture types** are Center & Side Tables, Dining Tables, Pedestal and Other Customized Furniture (FurnitureTypeSeeder); a type no longer listed is made inactive, never deleted. They are not linked to services, though four services share their names.
---

## 3. Portfolio and services

`projects` is the **portfolio** of finished work, not a client's inquiry project (those are in diagram 4). Home lists individual stones at `/home`; a stone is at `/home/{stone}`, and its published project highlights link to `/home/{stone}/{project}`. The project must be attached to that active stone. The `home.view` and `home-projects.view` guards remain independent. Project categories and their pivots are unchanged, but no longer filter Home.

Seed project `stone_slugs` remain legacy category references and expand to every individual stone in each category. Saved and inquiry category references resolve to the first individual stone by `sort_order`, then `id`.

```mermaid
erDiagram
    projects {
        bigint id PK
        bigint brand_id FK "null, set null"
        varchar(100) slug UK "partial unique, not deleted"
        varchar(150) name
        smallint completed_year
        varchar(255) location
        text overview
        varchar(255) thumbnail_path
        boolean is_published
        timestamptz published_at "null"
        timestamptz created_at
        timestamptz updated_at
        timestamptz deleted_at "null"
    }
    project_images {
        bigint id PK
        bigint project_id FK "cascade"
        varchar(255) path
        varchar(255) alt_text "null"
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
    }
    project_stone {
        bigint project_id PK, FK "cascade"
        bigint stone_id PK, FK "restrict, individual stone"
    }
    project_categories {
        bigint id PK
        varchar(100) slug UK
        varchar(100) name UK
        varchar(255) image_path
        boolean is_active
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
    }
    category_project {
        bigint project_id PK, FK "cascade"
        bigint project_category_id PK, FK "restrict"
    }
    service_types {
        bigint id PK
        varchar(100) slug UK
        varchar(150) name UK
        varchar(255) thumbnail_path "null, its picture card"
        smallint sort_order
        boolean is_active
        timestamptz created_at
        timestamptz updated_at
    }
    services {
        bigint id PK
        bigint service_type_id FK "restrict"
        varchar(100) slug UK
        varchar(150) name
        text description
        varchar(255) thumbnail_path "null, its picture card"
        boolean requires_stones "default true; false for Installation Only"
        smallint sort_order
        boolean is_active
        timestamptz created_at
        timestamptz updated_at
    }
    service_features {
        bigint service_id PK, FK "cascade"
        smallint sort_order PK
        varchar(255) text
    }
    detail_fields {
        bigint id PK
        varchar(50) slug UK
        varchar(100) name
        varchar(10) scope "stone, project"
        varchar(10) answer_type "text, number, choice, boolean"
        boolean allows_custom "default false"
        smallint sort_order
    }
    detail_field_options {
        bigint id PK
        bigint detail_field_id FK "cascade"
        varchar(100) slug "unique per field"
        varchar(150) name
        smallint sort_order
        boolean is_active
        boolean is_suggestion "a sample value beside a free entry"
        boolean links_to_stone "Same as stone, at most one per field"
    }
    service_detail_fields {
        bigint service_id PK, FK "cascade"
        bigint detail_field_id PK, FK "restrict"
        smallint sort_order
        boolean is_required "default true"
    }
    stones {
        bigint id PK
    }

    projects ||--o{ project_images : "has gallery"
    projects ||--|{ project_stone : "uses"
    stones ||--o{ project_stone : "used in"
    projects ||--|{ category_project : "tagged"
    project_categories ||--o{ category_project : "tags"
    service_types ||--o{ services : "groups"
    services ||--o{ service_features : "lists"
    services ||--o{ service_detail_fields : "asks"
    detail_fields ||--o{ service_detail_fields : "asked by"
    detail_fields ||--o{ detail_field_options : "lists"
```

**What a service asks is data.** `detail_fields` is the catalog of questions a service can ask besides the stones; `service_detail_fields` says which each service asks, in what order, and whether each has to be answered. A `stone` question is answered on each stone row (`inquiry_stones`, section 4), a `project` question once for the inquiry (`inquiry_detail_answers`). Edge profile and finish take their answers from `edge_profiles` and `finishes`; the other listed answers are `detail_field_options`: a closed option the client must pick (`is_suggestion` false), or a suggestion shown beside the free entry of a question that `allows_custom`, which is never checked against. `links_to_stone` marks "Same as stone". A service that `requires_stones` false (Installation Only) asks for no stones and is offered without stone types. Furniture types (section 2) and services stay unrelated.

| Service (in order)           | Stones | Questions, in order                                                                                 |
| ---------------------------- | ------ | --------------------------------------------------------------------------------------------------- |
| Slab Supply Only             | yes    | how many pieces (stone), slab size (stone), thickness (stone), edge profile (stone), finish (stone) |
| Slab Supply and Installation | yes    | how many pieces (stone), slab size (stone), thickness (stone), edge profile (stone), finish (stone) |
| Installation Only            | no     | none                                                                                                |
| Countertop and Backsplash    | yes    | edge profile (stone), finish (stone), fascia                                                        |
| Wall Cladding                | yes    | finish (stone)                                                                                      |
| Flooring                     | yes    | finish (stone)                                                                                      |
| Staircase                    | yes    | finish (stone)                                                                                      |
| Kitchen Islands              | yes    | edge profile (stone), finish (stone), waterfall                                                     |
| Lavatories                   | yes    | edge profile (stone), finish (stone)                                                                |
| Reception Area               | yes    | edge profile (stone), finish (stone), bookmatch (optional)                                          |
| Center Tables                | yes    | furniture size, edge profile (stone), finish (stone)                                                |
| Side Tables                  | yes    | furniture size, edge profile (stone), finish (stone)                                                |
| Dining Tables                | yes    | number of seaters, edge profile (stone), finish (stone), table base                                 |
| Pedestal                     | yes    | furniture size, edge profile (stone), finish (stone)                                                |
| Other Customized Furniture   | yes    | furniture size, finish (stone)                                                                      |

Every listed question is required. A slab size and thickness have no options of their own: a stone row lists the sizes its stone comes in and the thicknesses its chosen size is cut in (`stone_variants`), and Other takes any width x length or thickness with its unit. Fascia and waterfall are yes or no.

| Table                   | Indexes and rules                                                                                                                                                                                                                                  |
| ----------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `projects`              | Partial unique `slug` where `deleted_at IS NULL`. Index `(is_published, completed_year DESC)`. CHECK `completed_year BETWEEN 1900 AND 2100`. Only published, non-deleted projects reach the Home page.                                             |
| `project_images`        | Unique `(project_id, sort_order)`. The thumbnail lives in `projects.thumbnail_path` and is never repeated in the gallery.                                                                                                                          |
| Pivots                  | Composite primary key plus a reverse index on `stone_id` and `project_category_id`.                                                                                                                                                                |
| `project_categories`    | Unique `slug` and `lower(name)`. Seeded with the nine categories.                                                                                                                                                                                  |
| `service_types`         | Unique `slug` and `name`. Index `(is_active, sort_order)`.                                                                                                                                                                                         |
| `services`              | Unique `slug`. Index `(service_type_id, is_active, sort_order)`. One no longer offered is made inactive, because sent inquiries reference it. Offered when it and its type are active and, unless `requires_stones` is false, it has a stone type. |
| `service_features`      | Primary key `(service_id, sort_order)`. Replaced whole by ServiceSeeder.                                                                                                                                                                           |
| `detail_fields`         | Unique `slug`. CHECK `scope IN ('stone','project')`, `answer_type IN ('text','number','choice','boolean')`. Seeded by DetailFieldSeeder.                                                                                                           |
| `detail_field_options`  | Unique `(detail_field_id, slug)`. Partial unique `(detail_field_id) WHERE links_to_stone` (`idx_detail_field_options_links_to_stone`). Never hard delete one an answer holds: set `is_active = false`.                                             |
| `service_detail_fields` | Primary key `(service_id, detail_field_id)`, index `detail_field_id`. `detail_field_id` is `RESTRICT`.                                                                                                                                             |

---

## 4. Inquiries

A client (a user with the `client` role) sends an inquiry. **One inquiry is one project**: its name, location and the rest are columns of `inquiries`, and a client who wants another project opens another inquiry (the Inquire page opens one inquiry per project it sends). The same stone may appear in several rows of one inquiry only when its edge profile or finish differs. "Project" here always means the inquiry's own project; `projects` is the portfolio (section 3).

A **lead** is marketing's record of one client, kept for good: created when a marketing user is given the client's Regray Team thread (a claim or a reassignment), held by whoever holds the thread, and one per client. Every inquiry points to its client's lead (`lead_id`). Marketing decides **each inquiry** `won` or `lost` (`inquiries.marketing_status`, NULL while it waits); the lead has no status of its own and shows the **tally** of its inquiries' decisions ("Won 2 · Lost 1 · Idle 1", or the one status for a lead with a single inquiry). None of it is an inquiry status, and none of it reaches a client.

Each inquiry carries three **role statuses** (sales, accounting's payment, logistics' process) and one **display status** that is calculated from marketing's decision and them and never stored. **A role's status exists only once its stage has started**; until then it is NULL and nothing is shown for it. A new inquiry has no role status. Sales starts when marketing wins the inquiry (`negotiation`), or at once for one sales opens on a lead or one for a direct client. Accounting starts when the client approves the quotation (sales `won`, with the job order), at `awaiting` with the billing statement and the total contract amount; logistics starts at `order_received` with the first payment (partial or fully paid) on an inquiry that has its job order. Every role status change goes through `InquiryStatusService::transition()`, which updates the column and appends a history row on that track in the same transaction; marketing's decision goes through `InquiryStatusService::decide()`, which writes `marketing_status`, a row of the lead's log naming the inquiry, and then starts sales (won) or cancels the inquiry's visits and posts its card (lost).

```mermaid
erDiagram
    inquiries {
        bigint id PK
        varchar(30) reference UK
        bigint client_id FK "null for a direct client, restrict, user with the client role"
        bigint client_record_id FK "restrict, the client in clients, always set by the app"
        bigint lead_id FK "null until the thread is claimed, restrict"
        bigint service_id FK "null, restrict, what was asked for"
        varchar(20) marketing_status "null while waiting for marketing: won, lost"
        timestamptz marketing_status_changed_at "null"
        varchar(100) name
        varchar(20) delivery_method "default delivery: delivery, pickup"
        varchar(255) location "null only for a pickup"
        varchar(1000) notes "null"
        boolean stone_advice_requested "default false"
        varchar(20) sales_status "null until marketing wins it: negotiation, site_visited, on_hold, quoted, revision, won, rejected"
        timestamptz sales_status_changed_at "null"
        varchar(20) payment_status "null until approval: awaiting, partial, fully_paid"
        timestamptz payment_status_changed_at "null"
        varchar(20) process_status "null until the job order: order_received ... completed, on_hold, delayed"
        timestamptz process_status_changed_at "null"
        decimal quoted_total "null, 12,2, above 0"
        smallint quote_revision "null, 1 and up"
        timestamptz created_at
        timestamptz updated_at
    }
    leads {
        bigint id PK
        varchar(30) reference UK "LEAD-0001, from lead_reference_seq"
        bigint client_id FK "unique, restrict, user with the client role"
        bigint marketing_user_id FK "restrict, who holds it: the thread's holder"
        timestamptz created_at
        timestamptz updated_at
    }
    lead_status_history {
        bigint id PK
        bigint lead_id FK "cascade"
        bigint inquiry_id FK "null for the lead being opened, cascade"
        varchar(20) from_status "null"
        varchar(20) to_status "idle, won, lost"
        bigint changed_by FK "null, set null"
        varchar(500) note "null, why it was won or lost"
        timestamptz changed_at
    }
    inquiry_handlers {
        bigint inquiry_id PK, FK "cascade"
        bigint user_id PK, FK "restrict, staff member"
        bigint assigned_by FK "null, set null"
        timestamptz assigned_at
    }
    inquiry_status_history {
        bigint id PK
        bigint inquiry_id FK "cascade"
        varchar(20) track "sales, payment, process"
        varchar(20) from_status "null, empty for a track's first entry"
        varchar(20) to_status "any role value"
        bigint changed_by FK "null, set null"
        varchar(500) note "null"
        timestamptz changed_at
    }
    inquiry_stones {
        bigint id PK
        bigint inquiry_id FK "cascade"
        bigint stone_id FK "restrict, individual stone"
        bigint edge_profile_id FK "null when not asked, restrict"
        bigint finish_id FK "null when not asked, restrict"
        smallint quantity "null when not asked, 1 to 9999"
        decimal(8_2) slab_width "null when not asked"
        decimal(8_2) slab_length "null when not asked"
        varchar(5) slab_unit "null when not asked, cm m in ft"
        decimal(6_2) thickness "null when not asked"
        varchar(5) thickness_unit "null when not asked, mm cm in"
        smallint sort_order
        timestamptz created_at
        timestamptz updated_at
    }
    inquiry_detail_answers {
        bigint inquiry_id PK, FK "cascade"
        bigint detail_field_id PK, FK "restrict"
        varchar(255) text_value "null"
        decimal number_value "null, 12,2"
        bigint option_id FK "null, restrict, a closed option"
        boolean boolean_value "null"
    }
    detail_fields {
        bigint id PK
    }
    detail_field_options {
        bigint id PK
    }
    inquiry_files {
        bigint id PK
        bigint inquiry_id FK "cascade"
        varchar(30) document_type "client_attachment, quotation, job_order, billing_statement, receipt, invoice"
        bigint status_history_id FK "null, restrict, the status update it came with"
        smallint revision "null, 1 and up, a quotation's revision"
        varchar(30) disk
        varchar(255) path
        varchar(255) original_name
        varchar(100) mime_type
        bigint size_bytes
        char(64) sha256 "null"
        bigint uploaded_by FK "null, set null"
        timestamptz created_at
        timestamptz deleted_at "null"
    }
    payment_transactions {
        bigint id PK
        bigint inquiry_id FK "cascade"
        varchar(10) kind "payment, refund"
        decimal amount "12,2, above 0"
        varchar(60) reference "null"
        bigint recorded_by FK "null, set null"
        timestamptz received_at
        timestamptz created_at
    }
    users {
        bigint id PK
    }
    stones {
        bigint id PK
    }
    service_types {
        bigint id PK
    }
    services {
        bigint id PK
        bigint service_type_id FK
    }
    edge_profiles {
        bigint id PK
        varchar(50) name UK
        boolean is_advisory "the Advise me option"
        varchar(255) thumbnail_path "null, its picture card"
        boolean is_active
        smallint sort_order
    }
    finishes {
        bigint id PK
    }
    schedules {
        bigint id PK
        bigint inquiry_id FK "null, partial UK, set null"
    }
    conversations {
        bigint id PK
        bigint inquiry_id FK "null, partial UK where group, restrict"
    }
    clients {
        bigint id PK
    }

    clients ||--o{ inquiries : "is filed under"
    users ||--o{ leads : "is marketed to"
    users ||--o{ leads : "holds as marketing"
    leads ||--|{ lead_status_history : "timeline"
    leads |o--o{ inquiries : "links"
    inquiries |o--o| conversations : "has group chat"
    users ||--o{ inquiries : "sends as client"
    inquiries ||--o{ inquiry_handlers : "assigned to"
    users ||--o{ inquiry_handlers : "handles"
    inquiries ||--|{ inquiry_status_history : "timeline, per track"
    service_types ||--o{ services : "groups"
    services |o--o{ inquiries : "requested in"
    inquiries ||--o{ inquiry_stones : "specifies"
    stones ||--o{ inquiry_stones : "picked in"
    edge_profiles ||--o{ inquiry_stones : "cut with"
    finishes ||--o{ inquiry_stones : "finished as"
    inquiries ||--o{ inquiry_detail_answers : "answers"
    detail_fields ||--o{ inquiry_detail_answers : "answered in"
    detail_field_options |o--o{ inquiry_detail_answers : "picked in"
    inquiries ||--o{ inquiry_files : "carries"
    inquiries |o--o| schedules : "is booked as"
    inquiries ||--o{ payment_transactions : "is paid by"
    users |o--o{ inquiry_files : "uploads"
    users |o--o{ payment_transactions : "records"
```

| Table                    | Indexes and rules                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `inquiries`              | Unique `reference`, from the `inquiry_reference_seq` sequence, never from `max(id)+1`. Index `client_id`, `client_record_id`, `lead_id`, `sales_status`, `payment_status`, `process_status`. CHECK `sales_status IN ('negotiation','site_visited','on_hold','quoted','rejected')`, `payment_status IN ('awaiting','partial','fully_paid')`, `process_status IN ('order_received','measure','sourcing','production','quality_check','ready','dispatched','installation','completed','on_hold','delayed')`, `quoted_total > 0`, `quote_revision >= 1`. `sales_status`, `payment_status` and `process_status` are NULL with no default until their stage starts, as are their `*_changed_at`; each value CHECK applies only when the column is set. `marketing_status` is marketing's decision on this inquiry, CHECK `IN ('won','lost')`, NULL while it waits (the inquiry shows `pending`). `lead_id` is NULL while the client has no lead (nobody has claimed their thread yet); the claim links it. There is **no** CHECK that `payment_status` and `process_status` are NULL together: the app sets them together, and a test checks the seeded data. **No CHECK ties one column to another** (sales only after marketing wins the inquiry, the lead belonging to the same client, sales quoted only with a quotation, payment and process only after approval, and so on): those are the flow's rules, kept in the app. Never deleted: cancel instead. `client_record_id` is the inquiry's client in `clients`, with or without an account; the app always sets it. `client_id` is the client's account, and NULL for a **direct (walk-in) client**, who has none (and so no lead, no Regray Team thread and no Quote page). `client_id` must belong to a user holding the `client` role; a foreign key cannot say that, so the form request validates it. |
| `leads`                  | Unique `reference` (`LEAD-0001`), from the `lead_reference_seq` sequence. **Unique `client_id`**: one lead per client, kept for good. Index `marketing_user_id`. No status column: the lead shows the tally of its inquiries' `marketing_status`. `client_id` and `marketing_user_id` are `RESTRICT`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| `lead_status_history`    | The lead's log. Index `(lead_id, changed_at)`. Append only. CHECK `to_status IN ('idle','won','lost')`, `from_status` NULL or the same. Its first entry is `idle` from NULL with no `inquiry_id`, by whoever was given the thread (NULL when the client's inquiry opened it). Each decision after names its inquiry (`inquiry_id`) and carries the `note` marketing gave (required in the app, 1 to 500 characters), or "Cancelled by the client."                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| `inquiry_handlers`       | Index `user_id`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| `inquiry_status_history` | Index `(inquiry_id, track, changed_at)`. Append only. CHECK `track IN ('sales','payment','process')`; `to_status` is in the union of those three roles' values, and `from_status` is NULL or in the same union. The value is **not** tied to its track by the database. A new inquiry has no entry. Each track begins, from NULL, when its stage starts: sales `negotiation` when marketing wins the inquiry (or when sales opens it), payment `awaiting` when accounting bills the approved quotation, and process `order_received` with the first payment. A track has no entries while its column is NULL, and its last entry is its column's current value. A client's cancel of an inquiry with no lead yet is sales `rejected` from NULL.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                               |
| `inquiry_stones`         | **Unique `(inquiry_id, stone_id, edge_profile_id, finish_id, slab_width, slab_length, slab_unit, thickness, thickness_unit)` `NULLS NOT DISTINCT`** (`idx_inquiry_stones_unique`): the same stone twice is fine only when one of its answers differs. A row holds only the stone-scope answers its service asks (`service_detail_fields`); the others stay NULL. The slab size (`slab_width`, `slab_length`, `slab_unit`) and thickness (`thickness`, `thickness_unit`) are numbers and a unit, parsed from the form's "160 x 320 cm" and "20 mm": CHECK each set all or nothing, numbers `> 0`, units within `SizeUnit` / `ThicknessUnit`. Any well-formed size or thickness is accepted, not only the stone's own slabs; the details page marks whether it is one ("Standard slab"). Index `stone_id`. CHECK `quantity BETWEEN 1 AND 9999`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| `inquiry_files`          | Index `(inquiry_id, document_type)`, index `status_history_id`. CHECK `document_type IN ('client_attachment','quotation','job_order','billing_statement','receipt','invoice')`, `revision >= 1`. **Files are grouped per status update**: `status_history_id` is the history row of the update a file came with (a quote's quotation and job order; payment's billing statement; a payment's receipts and invoice), and NULL for the client's attachments. A quotation file carries the `quote_revision` it was issued as. **Who uploads which** is the app's rule (`App\Policies\InquiryFileUploads`), not the database's: the inquiry's client uploads `client_attachment`; whoever may move sales (`inquiries.status.sales`) uploads `quotation` and `job_order`; whoever may move payment (`inquiries.status.payment`) uploads `billing_statement`, `receipt` and `invoice`. **Who sees which**: the quotation, billing statement, receipts and invoice are shared with the client, grouped by update ("Partial payment · June 22, 2020"); the job order is internal and is never sent, to anyone. Per inquiry limits (count and size) on client attachments are enforced in validation; an edit by the client only ever keeps or drops client attachments, and staff never touch them.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| `payment_transactions`   | Index `(inquiry_id, received_at)`. CHECK `kind IN ('payment','refund')`, `amount > 0`. The ledger behind the payment status, which accounting sets **by hand**: it is not derived from these rows. The `payment` rows never add up to more than `quoted_total`; `awaiting` has none, `partial` has some, `fully_paid` adds up to `quoted_total`. A refund has no payment status of its own.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| `inquiry_detail_answers` | Primary key `(inquiry_id, detail_field_id)`, index `detail_field_id`, `option_id`. The project-scope answers its service asks, one per question; landmark and area are no longer columns of `inquiries` (area is the `area_sqm` answer). CHECK `num_nonnulls(text_value, number_value, option_id, boolean_value) = 1` (`chk_inquiry_detail_answers_one_value`); which column matches the question's `answer_type` is the app's rule.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| `edge_profiles`          | Unique `lower(name)`. Seed it with the 7 profiles plus Advise me. Never hard delete a row an inquiry used: set `is_active = false`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |

When the project is wanted is not a column: sending the inquiry books one schedule for it (`schedules.inquiry_id`, at most one per inquiry), and the target deadline is that schedule's `arrival_at`, read in Asia/Manila.

### The display status

The **inquiry status** is the one status shown for an inquiry everywhere: to the client and to staff, on every list, the details page, the thread card and the filters. It is the stage the inquiry has reached, not a summary. It is calculated, never stored: `App\Services\InquiryStatusCalculator::calculate()` in PHP, from marketing's decision on it and the role statuses, and the same rules as a SQL `CASE` (`InquiryStatusCalculator::SQL`, used by `Inquiry::scopeWithDisplayStatus`, `whereDisplayStatus` and `inStatusGroup`). A test checks the two agree on every combination.

The first rule that matches wins:

1. `cancelled` if marketing lost it (`marketing_status = 'lost'`), or `sales_status` is `rejected`;
2. `closed` if `process_status` is `completed`;
3. the logistics status (`process_status`) if the inquiry has a `job_order` file (`EXISTS (SELECT 1 FROM inquiry_files WHERE inquiry_files.inquiry_id = inquiries.id AND document_type = 'job_order' AND deleted_at IS NULL)`) and `process_status` is set;
4. the sales status (`sales_status`) if it is set;
5. `pending` otherwise (sales has not started).

A quote may come without the job order (step 7 below): until it is in, the inquiry shows `quoted`; once it is, logistics starts at `order_received` and the inquiry shows its logistics status.

NULL means the stage has not started, or that marketing has not decided. It is never a match (a SQL comparison with NULL is never true) and never appears on screen as a status: payment and logistics show nothing until they are set.

The values are used as they are: sales negotiation shows `negotiation`, sales quoted shows `quoted`, logistics production shows `production`. The display values are `pending`, `cancelled`, `closed`, `negotiation`, `site_visited`, `on_hold`, `quoted`, `order_received`, `measure`, `sourcing`, `production`, `quality_check`, `ready`, `dispatched`, `installation` and `delayed`. Accounting's `payment_status` is not part of it: it has a badge of its own beside the inquiry status.

The Quote list filters by group (`InquiryStatus::group()`): **pending** is display `pending`, **closed** is `closed`, **cancelled** is `cancelled`, and **in progress** is everything else.

### The flow

Built. Staff move each track from the Inquiry list's **Update Status** dialog (`POST inquiries/{reference}/status`, `InquiryStatusUpdateService`), which needs the track's permission (`inquiries.status.sales` sales', `inquiries.status.payment` accounting's, `inquiries.status.process` logistics'; the admin holds all three). Every move needs a **note** (1 to 500 characters, kept on the history row), never goes to the current status, and carries the files and amount its target needs; the server checks all of it again, whatever the dialog allowed. The seeded demo data is checked against these rules.

1. **Lead.** When a marketing user is given a client's Regray Team thread (`message.claim`, or a reassignment), the client gets a lead held by them, and the client's inquiries with no lead are linked to it, in the same transaction (`LeadService::assign()`). A client who already has a lead keeps it, moved to the new holder: the lead follows the thread.
2. **New inquiry.** No role status has started, and it waits for marketing's decision. A client's inquiry links to their lead; with none and somebody holding their thread, it opens one for that holder; with nobody holding the thread, it stays unlinked until the claim links it. It is filed under the account's `clients` record, made the first time it is needed.
   **Staff** (marketing and sales) pressing Inquire are asked first whether the client has a Regray account:
    - **Platform** ("The client has a Regray account."): search the client accounts by name or email and pick one (its `clients` record is made with `kind = platform` if it has none), then pick one of that client's leads: marketing its own leads, sales any lead with a won inquiry. The inquiry links to that lead (`POST leads/{reference}/inquiries`); one sales opens is decided won at once, which starts its sales, and one marketing opens waits for its decision. The Leads page's "Create inquiry" lands here with the lead already picked.
    - **Direct (walk-in)** ("The client has no account."): take down the client's full name, company, address and contacts (`POST inquiry/direct-clients`). When one of the contacts (same kind and normalised value) is already another client's, nothing is created and that client is offered instead. The inquiry (`POST inquiry/direct-clients/{client}/inquiries`) has no account (`client_id` NULL) and **no lead**: none is created or linked, and sales starts at `negotiation` straight away. Its visit is booked by the staff member with no account (`schedules.client_id` NULL), and it posts no card unless it has a group chat.

    Staff send no attachments: those are the client's own.

3. **Inquiry won** (marketing marks one waiting inquiry, on the Leads page: `POST leads/{reference}/inquiries/{inquiry}/status`). Its sales starts at `negotiation`, through `InquiryStatusService::transition()`, with its history row and its card. The lead's other inquiries are untouched.
4. **Inquiry lost** (marketing marks it, or the client cancels it before sales has started). It shows `cancelled`, and its open visits are cancelled. No role status moves; it posts a card. The lead's other inquiries are untouched.
5. **Won and lost are final**, per inquiry. A client keeps one lead: a new inquiry after a won or a lost one waits on the same lead for marketing (step 2).
6. **Sales** moves to any value but its current one once it has started: `negotiation`, `site_visited`, `on_hold`, `quoted`, `rejected`. `rejected` is final.
7. **Quoted.** The client's approval is verbal, in the group chat: there is no approval button and no approval step. Sales sets `quoted` from `negotiation`, `site_visited` or `on_hold`, with the **quotation** (shared with the client) and the **quoted total** (above 0), and the **job order** when sales has it. Each `quoted` is a new quotation revision: `quote_revision` goes up by one and `quoted_total` is set. It does not start payment.
    - **Job order.** Sales uploads it with the quote, or later on its own (the Upload job order row action, `POST inquiries/{reference}/job-order`, `inquiries.status.sales`), once. It starts logistics at `order_received`, and the inquiry shows its logistics status from then on.
8. **Payment** starts NULL, and only once the inquiry is quoted. Accounting moves it forward only: `awaiting` first, with the **billing statement**; then `partial` or `fully_paid`, each with the **receipts** (one or more), the **invoice** and the **amount received**, recorded as a `payment_transactions` row. A partial payment has to leave a balance, and `fully_paid` has to bring the payments to exactly `quoted_total`; the server refuses anything else. `fully_paid` is final.
9. **Logistics** moves to any value but its current one once the job order has started it: `order_received`, `measure`, `sourcing`, `production`, `quality_check`, `ready`, `dispatched`, `installation`, `completed`, `on_hold`, `delayed`. The forward order (`order_received` → … → `completed`) is the usual path but is not enforced. No files. `completed` is final and closes the inquiry.
10. **Cancelled.** Sales `rejected`, or marketing's `lost`, shows `cancelled`. The client may cancel only **before the quotation is approved**: Cancel is locked on their Quote card from sales `quoted` on, and the endpoint refuses it. A client's cancel sets `sales_status` to `rejected` if sales has started, and decides that inquiry `lost` if it has not (that inquiry alone); an inquiry with no lead yet has nobody to decide it, so its sales becomes `rejected` from NULL. After approval the way out is a refund (step 11). Either way the inquiry's open schedules are cancelled.
11. **Refund.** Once won, sales' only move is `for_refund`, offered only while a `partial` or `fully_paid` payment is in and logistics has not completed the project, with the client's **refund request form** (required) and the note; it is final, logistics stops, and the inquiry shows `for_refund`. Accounting then moves payment, from any state, to `partially_refunded` or `refunded`, each with the **refund settled** file, the note and the **amount refunded**, recorded as a `refund` `payment_transactions` row: a partial refund has to leave part of what was paid held, and `refunded` has to return all of it. `refunded` is final, and moves sales on its own from `for_refund` to `rejected` (same user, an automatic note), so the inquiry shows `cancelled` with accounting's `refunded` badge beside it. Both refund files are shared with the client.
12. **Edit.** Marketing and sales (`inquiries.edit`) may change an open inquiry's project from the Inquiry list: name, delivery method, location, notes, service, stones, the service's answers and deadline. Never its client, its statuses or the client's files.

Every change to sales, payment or logistics, a new inquiry, and an inquiry marketing lost post an inquiry card with the new snapshot (section 5). The client sees only the inquiry status and the payment status: nothing about the lead, marketing, or who is in a group chat.

---

## 5. Messaging and schedules

A conversation is direct, a group, or a client's Regray Team thread (`support`). A group made from the Message page or the Leads page belongs to one client's inquiry: it is that inquiry's **group chat**, and the inquiry's status cards post into it. Besides text, a message can be a **card** that points to an inquiry or a schedule and records what it announces, so "Booking pending" and "Booking approved" are two messages about one schedule. An **inquiry card** records a snapshot of the inquiry: its display status (`announced_status`) and its three role statuses, NULL for a stage that had not started.

```mermaid
erDiagram
    conversations {
        bigint id PK
        varchar(10) type "direct, group, support"
        varchar(150) name "null, empty for direct"
        varchar(255) avatar_path "null"
        bigint inquiry_id FK "null, partial UK where group, restrict"
        char(64) direct_key UK "null, hash of the two user ids"
        bigint created_by FK "null, set null"
        bigint support_client_id FK "null, UK, cascade"
        bigint assigned_to FK "null, set null"
        timestamptz assigned_at "null"
        bigint pool_notified_message_id FK "null, set null"
        timestamptz created_at
        timestamptz updated_at
    }
    conversation_members {
        bigint conversation_id PK, FK "cascade"
        bigint user_id PK, FK "cascade"
        timestamptz joined_at
        bigint last_read_message_id FK "null, set null"
        timestamptz muted_at "null"
    }
    messages {
        bigint id PK
        bigint conversation_id FK "cascade"
        bigint sender_id FK "null, set null, empty for system cards"
        varchar(20) type "text, inquiry_card, schedule_card, system"
        text body "null, set for text"
        bigint inquiry_id FK "null, set null, set for inquiry_card"
        bigint schedule_id FK "null, set null, set for schedule_card"
        varchar(20) announced_status "null, the display status or the schedule status a card announces"
        varchar(20) announced_sales_status "null, null on an inquiry_card until sales started"
        varchar(20) announced_payment_status "null, null on an inquiry_card until approval"
        varchar(20) announced_process_status "null, null on an inquiry_card until approval"
        timestamptz created_at
        timestamptz edited_at "null"
        timestamptz deleted_at "null"
    }
    message_attachments {
        bigint id PK
        bigint message_id FK "cascade"
        varchar(30) disk
        varchar(255) path
        varchar(255) original_name
        varchar(100) mime_type
        bigint size_bytes
        timestamptz created_at
    }
    schedules {
        bigint id PK
        bigint client_id FK "null for a direct client's inquiry visit, restrict, user the visit is for"
        bigint booked_by FK "null, set null, who made the booking"
        varchar(10) booked_by_type "client, staff"
        bigint inquiry_id FK "null, partial UK, set null"
        varchar(150) title
        timestamptz arrival_at
        varchar(20) status "pending, confirmed, completed, cancelled"
        text notes "null"
        bigint approved_by FK "null, set null, staff user"
        timestamptz approved_at "null"
        timestamptz cancelled_at "null"
        varchar(255) cancel_reason "null"
        timestamptz created_at
        timestamptz updated_at
    }
    users {
        bigint id PK
    }
    inquiries {
        bigint id PK
    }

    inquiries |o--o| conversations : "has group chat"
    conversations ||--|{ conversation_members : "has"
    users ||--o{ conversation_members : "joins"
    conversations ||--o{ messages : "holds"
    users |o--o{ messages : "sends"
    messages ||--o{ message_attachments : "carries"
    inquiries |o--o{ messages : "announced by"
    schedules |o--o{ messages : "announced by"
    users ||--o{ schedules : "is visited"
    users |o--o{ schedules : "books"
    users |o--o{ schedules : "approves"
    inquiries |o--o| schedules : "deadline visit"
```

| Table                  | Indexes and rules                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| ---------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `conversations`        | **Partial unique `(inquiry_id) WHERE type = 'group'`** (`idx_conversations_inquiry_group`): an inquiry has one group chat at most. `inquiry_id` is `RESTRICT`: an inquiry with a group chat cannot be deleted. Unique `direct_key` (nullable), unique `support_client_id` (nullable). CHECK `type IN ('direct','group','support')`, `(type = 'direct') = (direct_key IS NOT NULL)`, `inquiry_id IS NULL OR type = 'group'`, `(type = 'support') = (support_client_id IS NOT NULL)`, and the assignment pair. The unique `direct_key` stops two direct chats between the same two people. **Who is in a group chat** is the app's rule (`GroupConversationService`): marketing picks one client, one of that client's inquiries and staff from sales and technical only; every user with the owner role is always added; the creator is its admin. Later, a sales member of the group may add accounting and logistics users, and nobody else (`POST message/{conversation}/members`, `ConversationPolicy::addMembers`). A creator other than marketing (the super-admin) picks from every staff member who may use Message.                                                                                                                                                                                                               |
| `conversation_members` | Index `user_id`. Unread count = messages with `id` greater than `last_read_message_id`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| `messages`             | Index `(conversation_id, id)`, index `inquiry_id`, index `schedule_id`. CHECK on `type` (`chk_messages_type`): `text` needs `body`; `inquiry_card` needs `inquiry_id` and `announced_status` in the display values (`pending`, `cancelled`, `closed`, `negotiation`, `site_visited`, `on_hold`, `quoted`, `order_received`, `measure`, `sourcing`, `production`, `quality_check`, `ready`, `dispatched`, `installation`, `delayed`); its sales, payment and process snapshot columns are NULL until their stage started; `schedule_card` needs `schedule_id` and `announced_status` (a schedule status); `system` needs `system_event`. Every type but `inquiry_card` leaves the three snapshot columns NULL. CHECK each snapshot column against its role's values when set; `announced_status` has no table-wide CHECK, because its meaning depends on the type. A card is posted once per snapshot, so a retried listener cannot post it twice: partial unique `(conversation_id, inquiry_id, announced_status, COALESCE(announced_sales_status, ''), COALESCE(announced_payment_status, ''), COALESCE(announced_process_status, '')) WHERE type = 'inquiry_card'` (the COALESCE makes a NULL match a NULL, which a plain unique index never does) and `(conversation_id, schedule_id, announced_status) WHERE type = 'schedule_card'`. |
| `message_attachments`  | Index `message_id`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       |
| `schedules`            | `client_id` is the user the visit is for, who holds the `client` role (validated in the form request); NULL only for the visit of a direct (walk-in) client's inquiry, who has no account. Index `(client_id, arrival_at)`, index `(status, arrival_at)`. **Partial unique `(inquiry_id) WHERE inquiry_id IS NOT NULL`** (`idx_schedules_inquiry_once`): an inquiry has one deadline visit, booked by `ScheduleService::createForInquiry()` when it is sent; a booking has no inquiry. CHECK `status IN ('pending','confirmed','completed','cancelled')`, `booked_by_type IN ('client','staff')`, and `approved_by IS NULL OR approved_at IS NOT NULL`. Cancelling an inquiry cancels its pending and confirmed schedule. A schedule starts as `pending` until Marketing or Sales approve it.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |

An inquiry card is posted when an inquiry is sent, on any change to sales, payment or logistics, and when marketing loses it, into the inquiry's group chat when it has one and otherwise into the client's Regray Team thread (`SupportConversationService::cardThreadFor`). A card carries nothing about the lead. The thread card shows the headline of the announced display status, the display status badge, then the payment status badge only when the snapshot has a payment status.

---

## Foreign key actions

| Action     | Used for                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ---------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `CASCADE`  | Rows a parent owns: images, features, all pivots, a client's profile, an inquiry's stones, files, status history and payment transactions, a lead's status history, a client's contacts, message attachments, conversation members and messages.                                                                                                                                                                                                                                                                                                                                          |
| `RESTRICT` | A brand's products (`stones.brand_id`, `furniture.brand_id`). Anything history depends on: `inquiry_stones` to stones, edge profiles and finishes, `inquiries.service_id` to services, `services.service_type_id` to service types, inquiries and schedules to the client's user, `inquiry_handlers` to users, leads to their client and marketing user, `inquiries.lead_id` to leads, `conversations.inquiry_id` to inquiries, `clients.user_id` to users, `inquiries.client_record_id` to clients. Retire a catalog row with `is_active = false` or `deleted_at`, never by deleting it. |
| `SET NULL` | Every "who did it" column (`created_by`, `uploaded_by`, `changed_by`, `approved_by`, `booked_by`, `recorded_by`, `sender_id`, `last_read_message_id`), the link from a schedule to an inquiry, and from a card message to what it announces.                                                                                                                                                                                                                                                                                                                                              |

---

## What changed from the first draft

1. **Real types and sizes** on every column, `timestamptz` everywhere, and the precision for area.
2. **Soft deletes and partial unique indexes** on everything that can be retired, so slugs and names stay unique among live rows only.
3. **Every foreign key has an explicit action**, and "who did it" columns are nullable with `SET NULL`.
4. **Stones:** category → individual stone → gallery. Origin and shared facts belong to `stone_types`; a stone's slabs (size and thickness combinations, each with its unit) are its `stone_variants`. Project, saved and inquiry stone references now identify individual stones. "Advise me" is an `is_advisory` flag on finishes and edge profiles.
5. **Clients.** A client with an account is a user with the `client` role, with contact fields in `user_profiles`, so `users` stays untouched. `clients` records every client, `platform` (with an account) or `direct` (a walk-in with none, whose contacts are `client_contacts`).
6. **Status history is complete**: `track`, `from_status`, `changed_by`, `note`, plus a `*_status_changed_at` for each role status.
7. **Schedules** separate who the visit is for (`client_id`) from who made the booking (`booked_by`, `booked_by_type`), and record cancellation.
8. **Messages**: cards are typed `inquiry_card` and `schedule_card` with an `announced_status`, protected by a CHECK. Added `message_attachments`, `edited_at` and `deleted_at`, and read tracking by `last_read_message_id`.
9. **Direct chats** cannot be duplicated (`direct_key`).
10. **Files** carry disk, MIME type, size and a checksum.
11. **Users, sessions and the Spatie tables are untouched.** New tables only connect to `users` by foreign key: `audit_logs`, and `user_profiles` for clients.
12. **Every list of rules** (indexes, CHECKs, partial uniques) is written down per diagram.

## Decisions to confirm

1. **`stones.origin` is free text.** A stone with several origins is written as "Brazil, India", which is not strictly third normal form. This was your call, and it keeps data entry simple.
2. **Thickness is one number.** The sample stones have ranges such as "50-100 mm" and "20-30 mm", so each needs a single value picked when the data is entered.
3. **Edge profiles are a separate lookup** used only by inquiries, with no link to stones.
4. **Client contact fields are in `user_profiles`** (`phone`, `company`, `address`, `avatar_path`), a one-to-one table used by clients only, because `users` must not change and staff do not need these fields.
5. **Locations stay free text.** `location` on projects and inquiries is a `varchar`. Add a `locations` table only if you need reporting by city.
6. **Staff titles** (Sales Officer, Technical Officer, and so on) are expected to be Spatie roles, not columns.
