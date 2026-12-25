# Emun Authorization Architecture

**Status:** Partially implemented; this document also records future authorization requirements.  
**Scope:** Role-Based Access Control (RBAC)  
**Authentication:** CodeIgniter Shield  
**Application:** Emun Cloud Repository

---

## 1. Overview

Emun menggunakan sistem Role-Based Access Control (RBAC) untuk mengatur hak akses pengguna terhadap fitur dan operasi di dalam aplikasi.

Sistem authorization dirancang untuk memisahkan tiga konsep utama:

1. **Role** — menentukan kelompok pengguna dan kumpulan permission yang dimiliki.
2. **Permission** — menentukan operasi yang boleh dilakukan pengguna.
3. **Ownership and Resource State** — menentukan batasan akses terhadap resource tertentu berdasarkan kepemilikan dan kondisi resource.

Dengan pendekatan ini, authorization tidak hanya bergantung pada pemeriksaan role, tetapi juga mempertimbangkan jenis operasi, kepemilikan item, dan status publikasi.

Emun menggunakan CodeIgniter Shield sebagai fondasi autentikasi dan manajemen Groups serta Permissions.

Implementasi yang sudah ada pada baseline `refactor/v0.7.0` menggunakan `app/Config/AuthGroups.php` sebagai registry permission dan matrix group. Aturan item dashboard dipusatkan di `App\Libraries\Items\ItemPolicy`, sedangkan keputusan akses file publik dan privat ditangani oleh `App\Libraries\Files\FileAccessService`. Karena itu, bagian yang menggunakan kata *proposed*, *may introduce*, atau *future* harus dibaca sebagai target pengembangan, bukan fitur yang otomatis sudah tersedia.


### 1.1 Design Principles

Prinsip utama authorization Emun:

- Menggunakan CodeIgniter Shield sebagai fondasi autentikasi dan authorization.
- Role menentukan kumpulan permission, bukan menjadi satu-satunya dasar pemeriksaan akses.
- Permission harus spesifik terhadap operasi yang dilakukan.
- Ownership digunakan untuk membatasi akses terhadap resource milik pengguna.
- Resource state digunakan untuk membatasi operasi berdasarkan status item.
- Semua pemeriksaan authorization harus dilakukan di server.
- Menu yang disembunyikan tidak boleh dianggap sebagai mekanisme keamanan.
- Menghindari duplikasi pemeriksaan authorization di banyak tempat.
- Mempertahankan kompatibilitas dengan fitur MVP yang sudah berjalan.

---

## 2. Roles

Emun memiliki lima role utama:

| Role | Description |
|---|---|
| `superadmin` | Mengelola seluruh aplikasi dan konfigurasi sistem. |
| `admin` | Mengelola operasional repository, pengguna, dan pengaturan umum. |
| `editor` | Mengelola konten repository dan proses publikasi. |
| `author` | Membuat dan mengelola item miliknya sendiri dengan batasan tertentu. |
| `user` | Pengguna biasa yang dapat mengakses konten publik. |

### 2.1 Role Hierarchy

Secara konseptual, hierarki permission:

```text
superadmin
    |
    +-- admin
          |
          +-- editor
                |
                +-- author
                      |
                      +-- user
```

Hierarki tersebut menggambarkan cakupan kemampuan secara umum, bukan kewajiban untuk memberikan seluruh permission role sebelumnya secara otomatis.

Setiap role harus memiliki permission yang ditentukan secara eksplisit melalui konfigurasi Shield.

Prinsip penting:

- Superadmin memiliki seluruh permission.
- Admin memiliki permission operasional, tetapi tidak memiliki permission khusus sistem.
- Editor memiliki permission pengelolaan konten.
- Author memiliki permission pengelolaan konten miliknya sendiri.
- User hanya memiliki permission dasar.

Role tidak boleh mendapatkan permission tambahan hanya karena urutan hierarki tanpa definisi yang jelas.

### 2.2 Role Assignment Rules

Aturan pengelolaan role:

| Operation | Superadmin | Admin |
|---|---|---|
| Create user | All roles | Maximum Editor |
| Change user role | All roles | Maximum Editor |
| Edit Superadmin | Yes | No |
| Delete Superadmin | Yes, protected | No |
| Delete Admin | Yes, protected | No |
| Delete Editor, Author, User | Yes | No |
| Deactivate user | All users, protected | Non-Superadmin users |

Additional rules:

- Admin tidak boleh memberikan role `superadmin`.
- Admin tidak boleh mengubah atau menonaktifkan akun Superadmin.
- Admin tidak boleh menghapus akun pengguna.
- Superadmin tidak boleh menghapus atau menonaktifkan akun Superadmin terakhir.
- Pengguna tidak boleh mengubah role miliknya sendiri.
- Operasi perubahan role harus dicatat dalam activity log.

Perlindungan akun sendiri dan Superadmin terakhir wajib diterapkan pada operasi penghapusan maupun penonaktifan.

---

## 3. Permission Architecture

Permission adalah dasar utama untuk menentukan apakah pengguna boleh menjalankan suatu operasi.

Nama permission menggunakan format:

```text
module.resource.action
```

Contoh:

```text
items.view.all
items.edit.own
items.publish
users.manage
themes.manage
```

Permission harus memiliki nama yang konsisten, spesifik, dan tidak bergantung pada nama menu atau URL.

### 3.1 Permission Registry

Berikut rancangan permission Emun.

#### Dashboard and Profile

| Permission | Description |
|---|---|
| `dashboard.access` | Access dashboard. |
| `profile.view` | View own profile. |
| `profile.edit` | Edit own profile. |
| `profile.password` | Change own password. |

Logout tetap menggunakan mekanisme autentikasi Shield dan tersedia bagi seluruh pengguna yang login.

#### Items

| Permission | Description |
|---|---|
| `items.view.all` | View all manageable items. |
| `items.view.own` | View own items. |
| `items.create` | Create items. |
| `items.edit.all` | Edit all items. |
| `items.edit.own` | Edit own items. |
| `items.publish` | Publish items. |
| `items.unpublish` | Unpublish items. |
| `items.delete` | Soft delete items. |
| `items.restore` | Restore soft-deleted items. |
| `items.forceDelete` | Permanently delete items. |
| `items.bulk` | Execute bulk item operations. |

#### Files

| Permission | Description |
|---|---|
| `files.manage.all` | Manage files belonging to all manageable items. |
| `files.manage.own` | Manage files belonging to own items. |
| `files.upload.batch` | Upload multiple files in a batch. |

File access must also respect the authorization rules of the associated item.

#### Media Gallery

Thumbnails are assets with their own visibility, independent of the items that use them.

| Permission | Description |
|---|---|
| `media.view` | Open the Media Gallery and see the thumbnails the user may read. |
| `media.use` | Pick a Gallery thumbnail for an item (the picker). |
| `media.manage.all` | See, change and delete every thumbnail, whoever owns it. |

A thumbnail is readable by everyone when `public`, by any signed-in user when `authenticated`, and only by its owner or a user with `media.manage.all` when `private`. The Gallery and the picker list only thumbnails the user may read. The owner of a thumbnail (or `media.manage.all`) can change its visibility and delete it. While a locked item uses the thumbnail, including an item in the trash, only `media.manage.all` can do so, because the change would affect that item. Every other request answers 404, like for a thumbnail that does not exist. Item titles are never shown in the Gallery.

#### Collections

| Permission | Description |
|---|---|
| `collections.view` | View collection management list. |
| `collections.create` | Create collections. |
| `collections.edit` | Edit collections. |
| `collections.delete` | Delete collections. |

#### Users

| Permission | Description |
|---|---|
| `users.view` | View user list. |
| `users.create` | Create users. |
| `users.manage_roles` | Assign roles when creating users. |
| `users.activate` | Resend account activation emails. |

User management operations must additionally enforce role hierarchy and protected-account rules.

#### Settings

| Permission | Description |
|---|---|
| `settings.general` | Manage site identity, footer, social media, homepage, and SEO settings. |
| `settings.registration` | Manage public registration. |
| `settings.upload` | Manage allowed file types and upload limits. |
| `settings.analytics` | Manage the analytics and tracking code. |

Email delivery is configured in the `.env` file, not in the Dashboard, so there is no SMTP permission.

Site Settings checks one permission per settings group:

| Settings group | Permission |
|---|---|
| General, Footer, Social Media, Homepage, SEO | `settings.general` |
| Users & Registration | `settings.registration` |
| Analytics & Tracking | `settings.analytics` |

See [Site Settings](../site-settings.md).

#### Themes

| Permission | Description |
|---|---|
| `themes.manage` | Install, activate, and delete themes. |

#### System

| Permission | Description |
|---|---|
| `system.backup` | Create and manage backups. |
| `system.restore` | Restore application backups. |

Permission registry ini menjadi referensi utama untuk konfigurasi Groups dan Permissions di Emun.

Permission tambahan dapat ditambahkan ketika fitur baru membutuhkan kontrol akses yang berbeda.

### 3.2 Implemented Tag Permissions

The Tag module is implemented and uses the following permissions in `app/Config/AuthGroups.php`:

| Permission | Purpose |
|---|---|
| `tags.view` | View the dashboard Tag list. |
| `tags.create` | Create Tags. |
| `tags.edit` | Rename Tags. |
| `tags.delete` | Delete Tags. |
| `tags.assign` | Assign existing Tags to Items. |

The current group assignment is:

| Group | View / Create / Edit / Delete | Assign to Items |
|---|---|---|
| `superadmin` | Yes | Yes |
| `admin` | Yes | Yes |
| `editor` | Yes | Yes |
| `author` | No | Yes |
| `user` | No | No |

Dashboard Tag routes enforce the corresponding permission individually. The Tag menu is a visibility convenience based on `tags.view`; direct requests remain protected by route filters. Authors can assign existing Tags without gaining access to Tag CRUD.

---

## 4. Role Permission Matrix

Matriks berikut merupakan target authorization Emun.

Legend:

- ✓ = Allowed
- — = Not allowed
- Own = Own resources only
- All = All resources within the user's authorized scope

### 4.1 General

| Feature | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| Dashboard | ✓ | ✓ | ✓ | ✓ | ✓ |
| View profile | ✓ | ✓ | ✓ | ✓ | ✓ |
| Edit profile | ✓ | ✓ | ✓ | ✓ | ✓ |
| Change password | ✓ | ✓ | ✓ | ✓ | ✓ |
| Logout | ✓ | ✓ | ✓ | ✓ | ✓ |

### 4.2 Items

| Feature | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| View item list | All | All | All | Own | — |
| Create item | ✓ | ✓ | ✓ | ✓ | — |
| Batch upload | ✓ | ✓ | ✓ | — | — |
| Edit item | All | All | All | Own, before publish | — |
| Publish / Unpublish | ✓ | ✓ | ✓ | — | — |
| Soft delete | ✓ | ✓ | ✓ | — | — |
| Restore | ✓ | ✓ | ✓ | — | — |
| Permanent delete | ✓ | ✓ | — | — | — |
| Bulk action | ✓ | ✓ | ✓ | — | — |
| Manage item files | All | All | All | Own | — |

### 4.3 Collections

| Feature | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| View collection list | ✓ | ✓ | ✓ | — | — |
| Create collection | ✓ | ✓ | ✓ | — | — |
| Edit collection | ✓ | ✓ | ✓ | — | — |
| Delete collection | ✓ | ✓ | — | — | — |

### 4.4 Users

| Feature | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| View user list | ✓ | ✓ | — | — | — |
| Create user | All roles | Maximum Editor | — | — | — |
| Edit user | ✓ | Limited | — | — | — |
| Change user role | All roles | Maximum Editor | — | — | — |
| Activate / Deactivate | ✓ | Limited | — | — | — |
| Delete user | ✓ | — | — | — | — |

Admin cannot manage Superadmin accounts.

Admin cannot delete users, regardless of their role.

### 4.5 Settings

| Feature | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| General settings (identity, footer, social media, homepage, SEO) | ✓ | ✓ | — | — | — |
| Registration | ✓ | ✓ | — | — | — |
| Upload settings | ✓ | ✓ | — | — | — |
| Analytics and tracking code | ✓ | — | — | — | — |

### 4.6 Tags (Implemented)

| Feature | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| Manage Tag catalogue | ✓ | ✓ | ✓ | — | — |
| Assign existing Tags to Items | ✓ | ✓ | ✓ | ✓ | — |

This is the current Tag permission matrix, not a proposed future rule. See [Tags](../tags.md) for the full feature behavior.

### 4.7 System

| Feature | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| Theme management | ✓ | — | — | — | — |
| Backup | ✓ | — | — | — | — |
| Restore | ✓ | — | — | — | — |

### 4.8 Public Access

Public repository content is not restricted to authenticated users.

| Feature | Guest | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|---|
| Homepage | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| Search public items | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| View public collections | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| View public item details | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| View internal collections and their published items | – | ✓ | ✓ | ✓ | ✓ | ✓ |
| Download public files | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |

Guest is an anonymous access context, not an authenticated Shield group.

Public endpoints must only expose published resources in Collections the visitor may read. `ItemModel::scopeVisible()` and `CollectionModel::whereReadable()` are the shared rules:

- `public`: everyone.
- `internal`: any signed-in user, whatever their group. When public registration is open, anyone who registers can read internal Collections. Guests get a 404, and the sitemap never lists them.
- `private`: dashboard only.

---

## 5. Item Ownership and Authorization

Item ownership is an important part of Emun authorization, particularly for the Author role.

### 5.1 Ownership Definition

Each item must have an identifiable owner.

Recommended ownership field:

```text
created_by
```

The field represents the user who created and owns the item.

Existing fields such as `uploaded_by` should retain their original meaning if they represent the user who uploaded a file.

Do not automatically treat file uploader identity as item ownership.

If the current database does not have a suitable ownership field, evaluate whether `created_by` needs to be added through a migration.

### 5.2 Ownership Rules

| Operation | Author |
|---|---|
| View own item | Allowed |
| View another author's private item | Denied |
| Edit own draft | Allowed |
| Edit own pending item | Allowed |
| Edit own published item | Denied |
| Edit another author's item | Denied |
| Publish own item | Denied |
| Unpublish own item | Denied |
| Soft delete own item | Denied |
| Restore own item | Denied |
| Permanently delete own item | Denied |

Editor, Admin, and Superadmin may manage items across authors according to their permissions.

### 5.3 Ownership Validation

Checking permission alone is insufficient.

For example:

```php
if (auth()->user()->can('items.edit.own')) {
    // This does not prove that the requested item belongs to the user.
}
```

The application must validate:

1. The user has the required permission.
2. The requested item exists.
3. The item belongs to the authenticated user.
4. The item is in a state that allows the requested operation.

Ownership validation must happen server-side before performing the operation.

### 5.4 Resource Visibility

Ownership and public visibility are separate concepts.

An Author may manage their own unpublished items, but that does not make those items publicly accessible.

Public repository queries must continue filtering by publication status and collection visibility according to the existing repository rules.

---

## 6. Item Publishing Workflow

Emun uses a controlled publishing workflow.

Recommended statuses:

| Status | Description |
|---|---|
| `draft` | Item is being prepared. |
| `pending` | Item is submitted for review. |
| `published` | Item is publicly available when visibility permits. |
| `unpublished` | Item is no longer publicly available. |

Soft deletion must remain a separate deletion state, not a regular publishing status.

### 6.1 Workflow Rules

| Transition | Author | Editor | Admin | Superadmin |
|---|---|---|---|---|
| Create Draft | ✓ | ✓ | ✓ | ✓ |
| Draft → Pending | ✓ | ✓ | ✓ | ✓ |
| Pending → Draft | Own | ✓ | ✓ | ✓ |
| Pending → Published | — | ✓ | ✓ | ✓ |
| Published → Unpublished | — | ✓ | ✓ | ✓ |
| Unpublished → Published | — | ✓ | ✓ | ✓ |

Author may edit their own Draft and Pending items.

Author cannot edit published items.

Only users with publishing permission may publish or unpublish items.

Actual status transitions must be enforced by the application, not merely by hiding buttons in the interface.

---

## 7. Collection Rules

Collection management is available to Superadmin, Admin, and Editor.

Deletion requires additional validation.

Recommended rule:

A collection cannot be deleted while it contains active items unless the application explicitly provides a safe operation to move or handle those items.

Collection deletion must not unintentionally orphan repository items.

The application should also consider child collections when hierarchical collections are used.

---

## 8. User Management Security

User management requires additional authorization beyond ordinary permission checks.

### 8.1 Role Hierarchy Enforcement

Admin may only create or assign roles up to Editor.

Admin cannot:

- Create a Superadmin.
- Assign Superadmin role.
- Edit a Superadmin account.
- Change a Superadmin role.
- Deactivate a Superadmin.
- Delete any user.

Superadmin has broader management rights, subject to protected-account rules.

### 8.2 Protected Accounts

The following protections are required:

- Users cannot deactivate or delete their own account through ordinary user management.
- The last active Superadmin cannot be deleted or deactivated.
- Admin cannot modify Superadmin accounts.
- Role changes must not allow privilege escalation.
- Sensitive user-management actions must be logged.

### 8.3 Account Deactivation

Deactivation is preferred over deletion for ordinary user lifecycle management.

A deactivated user should not be able to authenticate or access protected application resources.

The implementation must use an appropriate Shield-compatible mechanism and ensure existing sessions are handled safely.

Deactivation must not delete user-owned repository content.

---

## 9. Authorization Layers

Authorization must be enforced at multiple layers.

### 9.1 Menu and UI

Menus and action buttons should only be displayed when the authenticated user has the corresponding permission.

Example:

```php
<?php if (auth()->user()?->can('themes.manage')) : ?>
    <a href="<?= url_to('themes.index') ?>">
        Themes
    </a>
<?php endif ?>
```

UI checks improve usability but are not security controls by themselves.

### 9.2 Routes and Filters

Protected routes must require authentication and the appropriate permission.

Example:

```php
$routes->group('dash', [
    'filter' => ['auth', 'permission:themes.manage'],
], static function ($routes) {
    $routes->get('themes', 'Dashboard\ThemeController::index', [
        'as' => 'themes.index',
    ]);
});
```

The exact filter syntax and registration must follow the installed CodeIgniter Shield version.

Routes should be grouped according to their authorization requirements.

### 9.3 Controllers and Services

Controllers and services must validate permissions before executing sensitive operations.

This is especially important for:

- Item ownership.
- Publishing and unpublishing.
- Soft delete and restore.
- Permanent delete.
- Bulk operations.
- File management.
- User role assignment.
- User deactivation.
- Theme installation and activation.
- Backup and restore.

### 9.4 Data Access

Queries must enforce the user's resource scope.

For example, Author item listings must be restricted to items owned by the authenticated user.

Do not retrieve all records and rely exclusively on view-level filtering.

Authorization-aware query constraints should be applied as early as practical.

---

## 10. CodeIgniter Shield Integration

Shield remains the authentication and authorization foundation.

Emun should use:

- Shield Groups for application roles.
- Shield Permissions for operation-level authorization.
- Shield user APIs for group and permission checks.
- CI4 Filters for route protection.
- Application services for resource ownership and complex authorization rules.

### 10.1 Permission Configuration

Permission definitions and group assignments should be maintained centrally in the application's Shield configuration.

Avoid scattering permission names and role checks across unrelated controllers and views.

### 10.2 Existing Authorization Components

The current implementation already has focused authorization components:

| Component | Responsibility |
|---|---|
| `Config\AuthGroups` | Defines available groups, permissions, and the group permission matrix. |
| `App\Libraries\Items\ItemPolicy` | Checks dashboard item view/edit/file-management permissions, ownership, and item locks. |
| `App\Libraries\Files\FileAccessService` | Decides public file access and dashboard access for individual file records. |

Do not introduce a second generic `AuthorizationService` that duplicates these responsibilities. Extend the focused component that owns the relevant policy. Add another service only when a concrete authorization responsibility cannot reasonably belong to the existing components.


### 10.3 Per-File Access

The `item_files.access` policy applies to `original` and `attachment` records:

- `public`: allowed only when the parent Item is published and its Collection is readable by the visitor (`public`, or `internal` when signed in).
- `authenticated`: applies the same publication and Collection gates, and additionally requires a logged-in user.
- `private`: requires `files.access.private` and permission to view the parent Item, including ownership when using `items.view.own`.

In the dashboard, a user who may manage the Item's files can open, edit, and delete its `public` and `authenticated` files. A `private` file additionally needs `files.access.private` to open or edit it. Deleting a `private` file needs `files.access.private` too, unless the user owns the parent Item: an owner may always delete their own files, while a manager without `files.access.private` cannot delete another owner's private file.

Missing or unknown access values fail closed as private. The `thumbnail` kind follows the Media Gallery rules above instead. Restricting an original also restricts the thumbnail generated from it.

See [Storage and File Management](../storage.md) for the complete file-access contract.

### 10.4 Avoid Direct Role Checks

Avoid using role checks as the primary authorization mechanism:

```php
if (auth()->user()->inGroup('admin')) {
    // ...
}
```

Prefer permission checks:

```php
if (auth()->user()->can('items.publish')) {
    // ...
}
```

Direct role checks remain acceptable for exceptional role-specific policies, such as protected Superadmin account management, provided they are centralized and documented.

---

## 11. Audit Logging

Sensitive authorization-related operations should be recorded in the existing activity logging mechanism.

Recommended events:

- User role changed.
- User activated or deactivated.
- User deleted.
- Item published or unpublished.
- Item permanently deleted.
- Item restored.
- Collection deleted.
- Theme installed, activated, or deleted.
- Backup created.
- Backup restored.
- Sensitive settings changed.

Audit records should capture relevant information:

- Actor user ID.
- Action.
- Target resource.
- Timestamp.
- Relevant context or metadata.

Audit logs should not expose passwords, SMTP credentials, or other secrets.

Until an activity log exists, a change to the tracking code is written to the application log at notice level together with the acting user's ID.

---

## 12. Implementation Strategy

RBAC implementation must be incremental to protect the existing MVP.

### Phase 1 — RBAC Foundation

- Define the permission registry.
- Configure Shield Groups and Permissions.
- Map permissions to the five roles.
- Introduce centralized authorization helpers or services where needed.
- Preserve existing authentication behavior.

### Phase 2 — Menu and Route Authorization

- Update dashboard menus to use permissions.
- Group routes according to permission requirements.
- Protect direct URL access.
- Keep existing route names and URL structure where possible.

### Phase 3 — Item Authorization

- Implement all-item and own-item access.
- Enforce ownership validation.
- Implement Author editing restrictions.
- Enforce publishing workflow.
- Protect file operations, bulk actions, soft delete, restore, and permanent delete.

### Phase 4 — Collections and Users

- Implement collection permission rules.
- Implement user-management permissions.
- Enforce role hierarchy.
- Protect Superadmin accounts.
- Add account activation and deactivation controls.

### Phase 5 — Settings and System

- Separate analytics settings (`settings.analytics`) from general settings.
- Restrict Theme Manager to Superadmin.
- Design secure Backup and Restore functionality.

### Phase 6 — Authorization Testing

- Test all roles.
- Test resource ownership.
- Test publishing transitions.
- Test direct URL access.
- Test role escalation attempts.
- Test protected accounts.
- Test public resource visibility.

---

## 13. MVP Compatibility and Migration Strategy

The RBAC implementation is an evolution of the existing MVP, not a replacement of the application architecture.

Existing modules should continue working while authorization is introduced incrementally.

### 13.1 Existing Features to Preserve

The following features remain part of Emun:

- Authentication using CodeIgniter Shield.
- Dashboard and profile.
- Collections.
- Items.
- File management and uploads.
- Public repository.
- Search.
- Settings.
- Theme Manager.
- Existing theme architecture.

Existing controllers, models, routes, views, and services should be reused where practical.

### 13.2 Expected Code Changes

Some existing code will need to change:

| Area | Expected Change |
|---|---|
| Shield configuration | Define permission registry and group assignments. |
| Routes | Add permission-based route filters. |
| Dashboard menus | Replace role-based visibility with permission checks. |
| Controllers | Add authorization checks before protected operations. |
| Models / Queries | Enforce ownership and resource scope where required. |
| Services | Centralize complex authorization rules. |
| Database | Add ownership or account-state fields only if required. |
| Tests | Add role and resource authorization tests. |

These changes should be made incrementally.

### 13.3 Database Migration Policy

Do not redesign the existing database solely to introduce RBAC.

Shield already provides the foundation for Groups and Permissions.

Additional application-specific migrations may be needed for:

- Item ownership, if no suitable ownership field exists.
- User activation state, if no compatible mechanism is already available.
- Other workflow or audit requirements discovered during implementation.

Every database change must be justified by a concrete requirement.

### 13.4 Backward Compatibility

During implementation:

- Preserve existing route names where possible.
- Preserve existing public URLs.
- Preserve existing item and collection data.
- Preserve the current theme system.
- Preserve existing authentication and session behavior.
- Avoid breaking existing administrator workflows.
- Ensure existing users retain an appropriate role after permission migration.

### 13.5 Existing User Role Migration

Before deploying the new permission configuration, inspect existing Shield groups and user assignments.

Do not assume that all existing users can safely be assigned a new role automatically.

A migration plan must explicitly define how existing users map to:

- `superadmin`
- `admin`
- `editor`
- `author`
- `user`

The installer-created first administrator must remain a `superadmin`.

Permission changes must not accidentally remove the ability to access the application from existing administrator accounts.

---

## 14. Testing Requirements

Authorization must be tested independently of UI visibility.

Minimum test coverage:

### General

- All authenticated roles can access their dashboard.
- All authenticated roles can manage their own profile.
- All authenticated roles can change their own password.
- Guest cannot access protected dashboard routes.

### Items

- Editor can view and edit all items.
- Author can only view and edit own eligible items.
- Author cannot edit published items.
- Author cannot edit another author's items.
- Author cannot publish items.
- User cannot access item management routes.
- Permanent deletion is restricted to Superadmin and Admin.
- Restore and soft delete are restricted according to the permission matrix.

### Collections

- Editor can create and edit collections.
- Editor cannot delete collections.
- Author and User cannot access collection management.

### Users

- Admin cannot assign Superadmin role.
- Admin cannot edit or deactivate Superadmin.
- Admin cannot delete users.
- Superadmin cannot accidentally remove the last active Superadmin.
- Users cannot modify their own role.

### Settings and System

- Admin cannot see or save Analytics and Tracking settings, and saving another settings group never changes the tracking code.
- Admin cannot access Theme Manager.
- Only Superadmin can manage themes.
- Only Superadmin can execute backup and restore operations.

### Tags

- Superadmin, Admin, and Editor can manage the Tag catalogue.
- Author can assign existing Tags when creating or editing an Item.
- Author cannot create, rename, or delete Tags.
- User cannot manage or assign Tags.
- Direct Tag management routes reject users without their corresponding permissions.

### Public Repository

- Guest can view published public content and public Tag pages.
- Guest cannot view draft or pending items.
- Private collections stay hidden on the frontend; internal collections require a signed-in user.
- Public file downloads cannot bypass item visibility rules.

---

## 15. Security Considerations

The following requirements are mandatory:

1. Never rely on menu visibility as authorization.
2. Never trust user-submitted user IDs, owner IDs, or role values.
3. Validate ownership on the server.
4. Validate item state before editing or publishing.
5. Validate role hierarchy before changing user groups.
6. Protect the last active Superadmin.
7. Apply authorization to bulk operations, not only individual operations.
8. Protect file download endpoints against unauthorized access.
9. Apply CSRF protection to state-changing requests.
10. Record sensitive administrative operations.
11. Do not expose private content through search results, metadata endpoints, or file URLs.
12. Treat backup and restore as privileged operations with additional safeguards.

---

## 16. Future Extensibility

The authorization architecture should allow Emun to introduce additional roles without restructuring the entire application.

Potential future roles:

- `reviewer` — reviews submitted items before publication.
- `curator` — manages collection organization and metadata quality.
- `librarian` — manages repository records and files.

New roles should be introduced by assigning an appropriate set of existing permissions or defining additional permissions when necessary.

The system should avoid hardcoding business behavior around the five initial role names.

---

## 17. Final Architecture Principles

The authorization architecture of Emun is based on three complementary mechanisms:

| Mechanism | Responsibility |
|---|---|
| Role | Defines the user's permission group. |
| Permission | Defines which operation the user may perform. |
| Ownership and Resource State | Defines which resources and states the operation applies to. |

The implementation must remain compatible with the existing Emun MVP and CodeIgniter Shield.

The goal is to evolve Emun from simple role-based menu restrictions into a consistent, maintainable, and secure authorization system without unnecessarily rebuilding existing modules.