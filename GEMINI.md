# AGENTS.md

Guidance for AI coding agents working in this repository. Read this fully before making changes.

## 1. Project Overview

A customer support **ticketing system** built with **Laravel (PHP) + Blade templates + Vite**.

- **Customers** create tickets and chat with the project leader through the ticket.
- **Project Leaders** receive and resolve tickets, and reply to customers through the ticket.
- **System Admins** manage projects and user assignments.

Messaging inside a ticket is **two-way** (customer ↔ project leader). Keep this working.

## 2. Tech Stack and Conventions

- Backend: Laravel, Eloquent ORM, Form Requests for validation, Policies for authorization.
- Frontend: Blade views/components, Vite for asset bundling (`resources/js`, `resources/css`).
- Do **not** introduce a new frontend framework (React/Vue/etc.) unless explicitly asked.
- Follow existing code style, naming, and folder structure. Look at neighboring files first.
- Use the package manager already in the repo (check for `package-lock.json`, `yarn.lock`, or `pnpm-lock.yaml`).

### Common commands

```bash
composer install
npm install
php artisan migrate
php artisan serve
npm run dev        # Vite dev server
npm run build      # production assets
php artisan test   # run tests
```

(Adjust if the repo uses different scripts. Check `composer.json` and `package.json`.)

## 3. Roles

| Role | Capabilities |
|------|--------------|
| `admin` | Create/edit/delete projects. Assign the project leader and customers to projects. (This role already exists. Reuse it, do not create a duplicate.) |
| `project_leader` | See and handle tickets of the projects they lead. Reply to customers. Update ticket status. |
| `customer` | Create tickets for projects they belong to. View their own tickets. Reply in their tickets. |

Reuse the existing role mechanism (column, enum, package such as Spatie, or middleware). Inspect how `admin` is currently implemented and follow the same approach.

## 4. NEW FEATURE: Projects (current task)

The system currently works without projects: tickets are open to **every** project leader and any of them can pick one up. This must change to a **project-based model**.

### 4.1 Business rules

1. **Only a admin can create projects.**
2. Every project **must** have:
   - exactly **one project leader** (required), and
   - **at least one customer** (required).
   A project cannot be saved without both. Enforce this in validation (Form Request) and in the UI.
3. After creation, a system admin can edit the project and change the leader or add/remove customers, but the rules above must still hold (a project can never end up with no leader or no customers).
4. A **customer can belong to multiple projects**. A **project leader can lead multiple projects**.
5. Every ticket **belongs to a project**.
6. A ticket created in a project is **routed directly to that project's leader**. It is **no longer visible to all project leaders**.
7. Only the project's leader (and the ticket's customer, and system admins) may view or reply to the ticket.

### 4.2 Ticket creation flow (customer)

- If the customer belongs to **only one project**: skip project selection and attach the ticket to that project automatically.
- If the customer belongs to **multiple projects**: show a **project selector** (required) on the ticket form.
- If the customer belongs to **no projects**: block ticket creation and show a clear message to contact an admin.
- Never trust a `project_id` from the request without verifying the customer belongs to that project (server-side check in the Form Request or Policy).
- On creation, set the ticket's assigned leader from `project->leader`. Do not leave it unassigned.

### 4.3 Suggested data model

Adapt to the existing schema. Inspect current migrations and models first.

- `projects`: `id`, `name`, `description` (nullable), `project_leader_id` (FK to users, **not null**), timestamps.
- `project_customer` pivot: `project_id`, `customer_id` (FK to users), unique(`project_id`, `customer_id`).
- `tickets`: add `project_id` (FK to projects). Keep or reuse the existing assignee column, setting it to the project's leader on creation.

Eloquent relationships (examples):

- `Project::leader()` belongsTo User
- `Project::customers()` belongsToMany User
- `Project::tickets()` hasMany Ticket
- `Ticket::project()` belongsTo Project
- `User::ledProjects()` hasMany Project (via `project_leader_id`)
- `User::projects()` belongsToMany Project (customers)

### 4.4 Existing data migration

Existing tickets have no project. The migration must **not** fail or lose data:

- Make the new column nullable first, backfill (for example, create a "Legacy" project with a default leader and attach existing customers/tickets), then enforce NOT NULL if appropriate.
- Ask the developer how legacy tickets should be assigned before choosing a strategy. Do not guess.

### 4.5 Authorization

Use Laravel **Policies** (and `authorize()` / middleware), not ad hoc checks in views.

- `ProjectPolicy`: only `system_admin` may create/update/delete.
- `TicketPolicy`:
  - view/reply: the ticket's customer, the ticket's project leader, or a system admin.
  - create: customer who belongs to the selected project.
- Ticket list queries must be **scoped**:
  - Project leader: `tickets whereIn project_id (projects they lead)`.
  - Customer: only their own tickets.
  - System admin: all.
- Remove or replace any existing "all leaders can see/pick every ticket" logic, including any "claim/pick ticket" action that no longer makes sense.

### 4.6 UI work (Blade)

- Admin: project list, create form, edit form. Form fields: name, description, project leader (select, required), customers (multi-select, at least one required).
- Customer ticket form: conditional project selector (see 4.2).
- Show the project name on ticket lists and ticket detail pages.
- Reuse existing Blade layouts/components and show validation errors the same way as the rest of the app.
- Keep JS small and in `resources/js`, bundled by Vite. Do not inline large scripts in Blade.

## 5. Rules for the Agent

- **Plan before coding.** For this feature, outline the migration, model, policy, controller, request, route, and view changes first, then implement.
- Make **small, reviewable changes**. Don't refactor unrelated code.
- Don't break the existing two-way ticket messaging.
- Write migrations that are reversible (`down()` implemented).
- Add or update **tests** (feature tests) for:
  - admin-only project creation,
  - project validation (leader and customer required),
  - auto-assigning the only project,
  - requiring a selection with multiple projects,
  - blocking a customer from using a project they don't belong to,
  - leaders seeing only their own projects' tickets.
- Validate all input with Form Requests. Use mass-assignment protection (`$fillable`).
- Avoid N+1 queries; use eager loading (`with()`).
- Never commit secrets or edit `.env`. Don't run destructive commands (`migrate:fresh`, dropping tables) without asking.
- If requirements are unclear (for example, can a project have multiple leaders, or what happens to legacy tickets), **ask** instead of assuming. Current assumption: **one leader per project**.

## 6. Definition of Done

- [ ] System admin can create/edit projects with a required leader and at least one customer.
- [ ] Customers with one project get auto-routing; customers with several choose a project.
- [ ] New tickets go straight to the project's leader and are invisible to other leaders.
- [ ] Policies and scoped queries enforce access everywhere (lists, detail, replies).
- [ ] Existing data migrated safely; migrations reversible.
- [ ] Two-way messaging still works.
- [ ] Tests pass (`php artisan test`) and `npm run build` succeeds.


sk-956634ff88394c0598b825f5d59633c2