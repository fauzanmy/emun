# User Management and Account Activation

Emun uses CodeIgniter Shield for user authentication and group/permission authorization. User accounts can be managed from the dashboard by accounts that have the relevant permissions.

## User Groups

The configured groups are:

| Group | Purpose |
|---|---|
| `superadmin` | Complete control of the site |
| `admin` | Day-to-day administration |
| `editor` | Repository librarian and reviewer |
| `author` | Content contributor |
| `user` | General user with basic dashboard/profile access |

Group permissions are defined in `app/Config/AuthGroups.php`. Access is permission-based: controllers and routes check specific permissions instead of assuming that every member of a group can access every module.

Examples of permissions include:

- `dashboard.access`
- `profile.view`, `profile.edit`, `profile.password`
- `collections.view`, `collections.create`, `collections.edit`, `collections.delete`
- `items.view.all`, `items.view.own`, `items.create`, `items.edit.all`, `items.edit.own`, `items.publish`
- `tags.view`, `tags.create`, `tags.edit`, `tags.delete`, `tags.assign`
- `files.manage.all`, `files.manage.own`
- `users.view`, `users.create`, `users.manage_roles`, `users.activate`
- `settings.general`, `settings.registration`, `settings.analytics`, `themes.manage`

The complete permission catalogue and group matrix are maintained in `app/Config/AuthGroups.php`.

### Tag permissions

Tag management is available to the `superadmin`, `admin`, and `editor` groups. The `author` group receives only `tags.assign`, which allows Authors to select existing Tags on their own Item forms without managing the shared Tag catalogue. The `user` group has no Tag permissions.

| Permission | Superadmin | Admin | Editor | Author | User |
|---|---|---|---|---|---|
| `tags.view` | ✓ | ✓ | ✓ | — | — |
| `tags.create` | ✓ | ✓ | ✓ | — | — |
| `tags.edit` | ✓ | ✓ | ✓ | — | — |
| `tags.delete` | ✓ | ✓ | ✓ | — | — |
| `tags.assign` | ✓ | ✓ | ✓ | ✓ | — |

See [Tags](tags.md) for the Tag workflow and data model.

## Managing Users

Open **Dashboard → Users**.

The current user needs `users.view` to access the user list and `users.create` to create an account.

The user creation form:

1. Validates username, email, and password using Shield's registration validation rules.
2. Accepts only the fields intended for account creation.
3. Assigns a role according to the current user's permissions.
4. Creates the new account as inactive.
5. Commits the user record and group membership before attempting email delivery.
6. Sends an account activation email.

Role assignment is restricted by privilege:

- A user with `users.manage_roles` can assign roles from the roles permitted to that account.
- A non-superadmin cannot assign the `superadmin` or `admin` groups through this form.
- Without `users.manage_roles`, the new account receives the default `user` group.

## Public Registration

Public self-registration can be switched on or off in **Dashboard → Settings → Users & Registration**. The user needs the `settings.registration` permission.

When registration is off:

- Opening the registration page (GET) or submitting the form (POST) redirects to the login page with the message "Registration is currently closed."
- The "Register" link is hidden on the login page.
- Login keeps working for existing accounts.
- **Dashboard → Users → Create User** keeps working. It does not use the public registration routes.

New users always join the `user` group by default (`AuthGroups::$defaultGroup`). Registration is enabled by default, so existing installations keep their current behavior.

See [Site Settings](site-settings.md#public-registration) for how the toggle is implemented.

## Account Activation Flow

New accounts created from Dashboard → Users are inactive until their email address is verified.

```text
Create User
    ↓
Save Inactive Account and Group
    ↓
Generate Activation Token
    ↓
Send Activation Email
    ↓
User Opens Confirmation Page
    ↓
User Confirms Activation
    ↓
Activate Account and Consume Token
    ↓
Sign In
```

### Token handling

- Tokens are generated using PHP's cryptographically secure `random_bytes()`.
- The raw token is sent by email; only its SHA-256 hash is stored in Shield's `auth_identities` table under the custom identity type `email_activation`.
- Tokens expire after 24 hours.
- Successful activation consumes the activation token.
- A new resend replaces the previous activation token, so an older email link is no longer valid.
- Opening the activation link with GET displays a confirmation page only. The account is activated only after the user submits the confirmation form with POST. This avoids activating accounts when email security scanners or link previews automatically open URLs.
- Activation does not automatically sign the user in. The user is redirected to the login page.

No additional activation table or migration is required; the implementation reuses Shield's identity table.

## Resending an Activation Email

On the Users page, an authorized administrator can use **Resend Email** for an account with pending activation.

The action requires the `users.activate` permission. It is rejected for accounts that are already active or do not exist.

Resending creates a replacement token and invalidates the previous token.

## Email Delivery and SMTP

Email delivery must be configured for the target environment. Configure CodeIgniter's Email service through the environment-specific configuration before relying on account activation in production.

If the SMTP server is unavailable or delivery fails:

- The user account remains saved but inactive.
- The dashboard displays a warning.
- An authorized administrator can retry using **Resend Email** after correcting the mail configuration.

Do not manually activate accounts by changing identity records. Use the application flow or Shield's supported user-management APIs.

## Initial Super Administrator

The first `superadmin` account is created by the Installation Wizard, not through Dashboard → Users. This initial account is created active and does not require an activation email.

## Security Notes

- Keep `.env` private and do not commit SMTP credentials.
- Use HTTPS for production activation links.
- Configure a valid sender address and a reliable SMTP service.
- Ensure the database tables used by Shield use a transactional storage engine such as InnoDB so the activation flow's transactions and row locks are effective.
